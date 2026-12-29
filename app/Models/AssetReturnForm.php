<?php

namespace App\Models;

use App\Enums\AssetReturnFormState;
use App\Exceptions\InvalidAssetFormTransition;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * 资产退还单（表单式）。
 *
 * 申请人填写完整表单（个人信息 + 退还设备信息）+ 电子签名并提交；
 * 管理员按 {@see AssetReturnFormState} 流转：查看 → 核准回收，并可退回或拒绝。
 * 退还资产限本人已领用资产（应用层校验）。信息均存快照。
 *
 * 该模型不使用 Presenter：通过 API Transformer 输出，Web 历史页直接读取属性。
 */
class AssetReturnForm extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $table = 'asset_return_forms';

    protected $fillable = [
        'form_no',
        'user_id',
        'created_by',
        'company_id',
        'department',
        'applicant_name',
        'employee_number',
        'phone',
        'office_location',
        'asset_id',
        'device_model',
        'asset_tag',
        'serial',
        'signature_data',
        'signed_at',
        'extra_note',
        'review_note',
        'reviewed_by',
        'reviewed_at',
        'returned_at',
        'status',
        'source',
        'token_batch',
        'client_ip',
        'form_token',
        // 管理员审批电子签字（镜像耗材申请单 reviewer_signature_*）
        'reviewer_signature_data',
        'reviewer_signed_by',
        'reviewer_signed_at',
    ];

    protected $casts = [
        'status' => AssetReturnFormState::class,
        'user_id' => 'int',
        'created_by' => 'int',
        'company_id' => 'int',
        'asset_id' => 'int',
        'reviewed_by' => 'int',
        'signed_at' => 'datetime',
        'reviewed_at' => 'datetime',
        'returned_at' => 'datetime',
        'reviewer_signed_at' => 'datetime',
    ];

    protected $attributes = [
        'status' => 'draft',
    ];

    /**
     * 实际提交账号（代填人；本人提报时等于 user_id）。
     *
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by', 'id');
    }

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
     * 退还的资产。
     *
     * @return BelongsTo<Asset, $this>
     */
    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'asset_id', 'id');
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
            AssetReturnFormState::Submitted->value,
            AssetReturnFormState::Viewed->value,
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
     * 已回收的退还单（用于资产退还留痕）。
     */
    public function scopeApprovedForAsset(Builder $query, int $assetId): Builder
    {
        return $query->where('asset_id', $assetId)
            ->where('status', AssetReturnFormState::Approved->value);
    }

    /**
     * 断言当前状态允许流转到目标状态，否则抛出 {@see InvalidAssetFormTransition}。
     *
     * 合法流转：
     *   draft     → submitted
     *   submitted → viewed | returned | rejected
     *   viewed    → approved | returned | rejected
     *   returned  → submitted
     *   approved / rejected 为终态
     *
     * @throws InvalidAssetFormTransition
     */
    public function assertCanTransitionTo(AssetReturnFormState $target): void
    {
        $current = $this->status;

        if ($current === $target) {
            return;
        }

        $allowed = match ($current) {
            AssetReturnFormState::Draft => [AssetReturnFormState::Submitted],
            AssetReturnFormState::Submitted => [
                AssetReturnFormState::Viewed,
                AssetReturnFormState::Returned,
                AssetReturnFormState::Rejected,
            ],
            AssetReturnFormState::Viewed => [
                AssetReturnFormState::Approved,
                AssetReturnFormState::Returned,
                AssetReturnFormState::Rejected,
            ],
            AssetReturnFormState::Returned => [AssetReturnFormState::Submitted],
            default => [],
        };

        if (! in_array($target, $allowed, true)) {
            throw new InvalidAssetFormTransition(
                formType: 'AssetReturnForm',
                formId: (int) $this->id,
                from: $current->value,
                to: $target->value,
            );
        }
    }
}
