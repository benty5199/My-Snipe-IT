<?php

namespace App\Models;

use App\Enums\ConsumableRequestFormState;
use App\Exceptions\InvalidAssetFormTransition;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * 耗材申请单（表单式）。
 *
 * 申请人填写个人信息 + 耗材类型/数量 + 电子签名并提交；
 * 耗材管理员按 {@see ConsumableRequestFormState} 流转：查看 → 分配 → 终审，
 * 并可退回或拒绝。回收数量仅记录，不回补库存。
 */
class ConsumableRequestForm extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $table = 'consumable_request_forms';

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
        'requested_quantity',
        'recycle_quantity',
        'status',
        'assigned_consumable_id',
        'assigned_consumable_name',
        'assigned_quantity',
        'extra_note',
        'signature_data',
        'signed_at',
        'review_note',
        'reviewed_by',
        'reviewed_at',
        // 管理员审批电子签字（镜像采购单 leader_signature_*）
        'reviewer_signature_data',
        'reviewer_signed_by',
        'reviewer_signed_at',
        // 访客扫码来源字段
        'source',
        'token_batch',
        'client_ip',
        'form_token',
        'created_by',
        'match_status',
    ];

    protected $casts = [
        'status' => ConsumableRequestFormState::class,
        'user_id' => 'int',
        'company_id' => 'int',
        'requested_category_id' => 'int',
        'requested_quantity' => 'int',
        'recycle_quantity' => 'int',
        'assigned_consumable_id' => 'int',
        'assigned_quantity' => 'int',
        'reviewed_by' => 'int',
        'token_batch' => 'int',
        'created_by' => 'int',
        'signed_at' => 'datetime',
        'reviewed_at' => 'datetime',
        'reviewer_signed_at' => 'datetime',
    ];

    protected $attributes = [
        'status' => 'draft',
        'recycle_quantity' => 0,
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
     * 申请的耗材类型（consumables.category_id 对应分类）。
     *
     * @return BelongsTo<Category, $this>
     */
    public function requestedCategory(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'requested_category_id', 'id');
    }

    /**
     * 管理员分配的耗材（consumables.name）。
     *
     * @return BelongsTo<Consumable, $this>
     */
    public function assignedConsumable(): BelongsTo
    {
        return $this->belongsTo(Consumable::class, 'assigned_consumable_id', 'id');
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
            ConsumableRequestFormState::Submitted->value,
            ConsumableRequestFormState::Viewed->value,
            ConsumableRequestFormState::Signed->value,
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
     * 断言当前状态允许流转到目标状态，否则抛出异常（控制器映射为 409）。
     *
     * 合法流转与资产申请单完全一致：
     *   draft     → submitted
     *   submitted → viewed | returned | rejected
     *   viewed    → assigned | returned | rejected
     *   assigned  → signed | returned | rejected
     *   signed    → approved | assigned（退回签字）| rejected
     *   returned  → submitted | rejected
     *   approved / rejected 为终态，不允许再操作。
     *
     * @throws InvalidAssetFormTransition
     */
    public function assertCanTransitionTo(ConsumableRequestFormState $target): void
    {
        $current = $this->status;

        // 仅提交/查看允许同状态幂等重试；签字、分配、终审、退回、拒绝不得重复执行，
        // 尤其要防止 approved → approved 造成重复扣库存或重复签出。
        if ($current === $target && in_array($target, [
            ConsumableRequestFormState::Submitted,
            ConsumableRequestFormState::Viewed,
        ], true)) {
            return;
        }

        $allowed = match ($current) {
            ConsumableRequestFormState::Draft => [ConsumableRequestFormState::Submitted],
            ConsumableRequestFormState::Submitted => [
                ConsumableRequestFormState::Viewed,
                ConsumableRequestFormState::Returned,
                ConsumableRequestFormState::Rejected,
            ],
            ConsumableRequestFormState::Viewed => [
                ConsumableRequestFormState::Assigned,
                ConsumableRequestFormState::Returned,
                ConsumableRequestFormState::Rejected,
            ],
            ConsumableRequestFormState::Assigned => [
                ConsumableRequestFormState::Signed,
                ConsumableRequestFormState::Returned,
                ConsumableRequestFormState::Rejected,
            ],
            ConsumableRequestFormState::Signed => [
                ConsumableRequestFormState::Approved,
                // 已签字后被退回：回到待签字环节重新签字
                ConsumableRequestFormState::Assigned,
                ConsumableRequestFormState::Rejected,
            ],
            ConsumableRequestFormState::Returned => [
                ConsumableRequestFormState::Submitted,
                ConsumableRequestFormState::Rejected,
            ],
            default => [],
        };

        if (! in_array($target, $allowed, true)) {
            throw new InvalidAssetFormTransition(
                formType: 'ConsumableRequestForm',
                formId: (int) $this->id,
                from: $current->value,
                to: $target->value,
            );
        }
    }
}
