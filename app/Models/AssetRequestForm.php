<?php

namespace App\Models;

use App\Enums\AssetRequestFormState;
use App\Exceptions\InvalidAssetFormTransition;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * 资产领用申请单（表单式），与 checkout_requests 快速申请并存。
 *
 * 申请人填写完整表单（个人信息 + 申请设备类型）+ 电子签名并提交；
 * 管理员按 {@see AssetRequestFormState} 流转：查看 → 分配设备 → 终审，
 * 并可退回或拒绝。个人信息与分配结果均存快照，避免历史失真。
 *
 * 该模型不使用 Presenter：通过 API Transformer 输出，Web 历史页直接读取属性。
 */
class AssetRequestForm extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $table = 'asset_request_forms';

    protected $fillable = [
        'form_no',
        'user_id',
        'company_id',
        'department',
        'applicant_name',
        'employee_number',
        'phone',
        'office_location',
        'requested_category_id',
        'requested_category_name',
        'requested_model_id',
        'requested_model_name',
        'status',
        'source',
        'token_batch',
        'client_ip',
        'form_token',
        'created_by',
        'match_status',
        'assigned_asset_id',
        'assigned_model_id',
        'assigned_asset_tag',
        'assigned_serial',
        'signature_data',
        'signed_at',
        'extra_note',
        'review_note',
        'reviewed_by',
        'reviewed_at',
        // 管理员审批电子签字（镜像耗材申请单 reviewer_signature_*）
        'reviewer_signature_data',
        'reviewer_signed_by',
        'reviewer_signed_at',
    ];

    protected $casts = [
        'status' => AssetRequestFormState::class,
        'user_id' => 'int',
        'company_id' => 'int',
        'requested_category_id' => 'int',
        'requested_model_id' => 'int',
        'assigned_asset_id' => 'int',
        'assigned_model_id' => 'int',
        'reviewed_by' => 'int',
        'signed_at' => 'datetime',
        'reviewed_at' => 'datetime',
        'reviewer_signed_at' => 'datetime',
    ];

    protected $attributes = [
        'status' => 'draft',
    ];

    /**
     * 申请人。
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    /**
     * 申请的设备类型（下拉来源，资产分类）。
     *
     * @return BelongsTo<Category, $this>
     */
    public function requestedCategory(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'requested_category_id', 'id');
    }

    /**
     * 申请的设备型号（历史记录保留，新申请不再填写）。
     *
     * @return BelongsTo<AssetModel, $this>
     */
    public function requestedModel(): BelongsTo
    {
        return $this->belongsTo(AssetModel::class, 'requested_model_id', 'id');
    }

    /**
     * 管理员分配的具体资产；未分配时为 null。
     *
     * @return BelongsTo<Asset, $this>
     */
    public function assignedAsset(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'assigned_asset_id', 'id');
    }

    /**
     * 最近一次处理的管理员。
     *
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by', 'id');
    }

    /**
     * 管理员签字人（reviewer_signed_by）。
     *
     * @return BelongsTo<User, $this>
     */
    public function reviewerSigner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_signed_by', 'id');
    }

    /** 是否已完成管理员电子签字。 */
    public function hasReviewerSignature(): bool
    {
        return ! empty($this->reviewer_signature_data);
    }

    public function scopeForUser(Builder $query, int $userId): Builder
    {
        return $query->where('user_id', $userId);
    }

    /**
     * 等待管理员处理（待办列表/角标）。
     */
    public function scopeAwaitingAdmin(Builder $query): Builder
    {
        return $query->whereIn('status', [
            AssetRequestFormState::Submitted->value,
            AssetRequestFormState::Viewed->value,
            AssetRequestFormState::Signed->value,
        ]);
    }

    /**
     * 按公司过滤（FMCS）。companyId 为 null 时不过滤。
     */
    public function scopeForCompany(Builder $query, ?int $companyId): Builder
    {
        return $query->when(! is_null($companyId), fn (Builder $q): Builder => $q->where('company_id', $companyId));
    }

    /**
     * 已发放的申请单（用于资产领用留痕）。
     */
    public function scopeApprovedForAsset(Builder $query, int $assetId): Builder
    {
        return $query->where('assigned_asset_id', $assetId)
            ->where('status', AssetRequestFormState::Approved->value);
    }

    /**
     * 断言当前状态允许流转到目标状态，否则抛出 {@see InvalidAssetFormTransition}。
     *
     * 合法流转：
     *   draft     → submitted
     *   submitted → viewed | returned | rejected
     *   viewed    → assigned | returned | rejected
     *   assigned  → signed | returned | rejected
     *   signed    → approved | assigned（退回签字）| rejected
     *   returned  → submitted | rejected
     *   approved / rejected 为终态
     *
     * @throws InvalidAssetFormTransition
     */
    public function assertCanTransitionTo(AssetRequestFormState $target): void
    {
        $current = $this->status;

        // 仅提交/查看允许同状态幂等重试；签字、分配、终审、退回、拒绝不得重复执行，
        // 尤其要防止 approved → approved 造成重复签出。
        if ($current === $target && in_array($target, [
            AssetRequestFormState::Submitted,
            AssetRequestFormState::Viewed,
        ], true)) {
            return;
        }

        $allowed = match ($current) {
            AssetRequestFormState::Draft => [AssetRequestFormState::Submitted],
            AssetRequestFormState::Submitted => [
                AssetRequestFormState::Viewed,
                AssetRequestFormState::Returned,
                AssetRequestFormState::Rejected,
            ],
            AssetRequestFormState::Viewed => [
                AssetRequestFormState::Assigned,
                AssetRequestFormState::Returned,
                AssetRequestFormState::Rejected,
            ],
            AssetRequestFormState::Assigned => [
                AssetRequestFormState::Signed,
                AssetRequestFormState::Returned,
                AssetRequestFormState::Rejected,
            ],
            AssetRequestFormState::Signed => [
                AssetRequestFormState::Approved,
                // 已签字后被退回：回到待签字环节重新签字
                AssetRequestFormState::Assigned,
                AssetRequestFormState::Rejected,
            ],
            AssetRequestFormState::Returned => [
                AssetRequestFormState::Submitted,
                AssetRequestFormState::Rejected,
            ],
            default => [],
        };

        if (! in_array($target, $allowed, true)) {
            throw new InvalidAssetFormTransition(
                formType: 'AssetRequestForm',
                formId: (int) $this->id,
                from: $current->value,
                to: $target->value,
            );
        }
    }
}
