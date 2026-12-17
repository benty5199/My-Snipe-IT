<?php

namespace App\Models;

use App\Enums\AssetStockInFormState;
use App\Exceptions\InvalidAssetFormTransition;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * 资产入库申请单。
 *
 * 所有资产新增（单个录入 / CSV 批量导入）都先落为该单据，审批通过后
 * 才在 {@see \App\Actions\AssetStockInForm\ApproveAssetStockInFormAction}
 * 中逐条生成资产，并在明细上回写生成的资产 ID。
 */
class AssetStockInForm extends Model
{
    use HasFactory;
    use SoftDeletes;

    /** 单个资产入库。 */
    public const TYPE_SINGLE = 'single';

    /** CSV 批量导入。 */
    public const TYPE_IMPORT = 'import';

    protected $table = 'asset_stock_in_forms';

    protected $fillable = [
        'form_no',
        'type',
        'status',
        'company_id',
        'created_by',
        'submitted_at',
        'reviewed_by',
        'reviewed_at',
        'review_note',
        'note',
        'source_file_name',
        'item_count',
        'created_asset_count',
    ];

    protected $casts = [
        'status' => AssetStockInFormState::class,
        'company_id' => 'int',
        'created_by' => 'int',
        'reviewed_by' => 'int',
        'item_count' => 'int',
        'created_asset_count' => 'int',
        'submitted_at' => 'datetime',
        'reviewed_at' => 'datetime',
    ];

    protected $attributes = [
        'status' => 'submitted',
        'type' => 'single',
    ];

    /**
     * 入库明细。
     *
     * @return HasMany<AssetStockInFormItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(AssetStockInFormItem::class, 'asset_stock_in_form_id')->orderBy('row_number')->orderBy('id');
    }

    /**
     * 提交人。
     *
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by', 'id');
    }

    /**
     * 审批人。
     *
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by', 'id');
    }

    /**
     * 是否由指定用户提交（用于「不得审批自己的单据」校验）。
     */
    public function isCreatedBy(User $user): bool
    {
        return (int) $this->created_by === (int) $user->id;
    }

    public function scopeAwaitingAdmin(Builder $query): Builder
    {
        return $query->whereIn('status', [
            AssetStockInFormState::Submitted->value,
            AssetStockInFormState::Viewed->value,
        ]);
    }

    /**
     * 按公司过滤（FMCS）。companyId 为 null 时不过滤。
     */
    public function scopeForCompany(Builder $query, ?int $companyId): Builder
    {
        return $query->when(! is_null($companyId), fn (Builder $q): Builder => $q->where('company_id', $companyId));
    }

    public function isImport(): bool
    {
        return $this->type === self::TYPE_IMPORT;
    }

    /**
     * 断言当前状态允许流转到目标状态，否则抛出 {@see InvalidAssetFormTransition}。
     *
     * 合法流转：
     *   submitted → viewed | approved | returned | rejected
     *   viewed    → approved | returned | rejected
     *   returned  → submitted
     *   approved / rejected 为终态
     *
     * @throws InvalidAssetFormTransition
     */
    public function assertCanTransitionTo(AssetStockInFormState $target): void
    {
        $current = $this->status;

        // 仅「查看」允许同状态幂等重试；通过与重提不得重复执行。
        if ($current === $target && $target === AssetStockInFormState::Viewed) {
            return;
        }

        $allowed = match ($current) {
            AssetStockInFormState::Submitted => [
                AssetStockInFormState::Viewed,
                AssetStockInFormState::Approved,
                AssetStockInFormState::Returned,
                AssetStockInFormState::Rejected,
            ],
            AssetStockInFormState::Viewed => [
                AssetStockInFormState::Approved,
                AssetStockInFormState::Returned,
                AssetStockInFormState::Rejected,
            ],
            AssetStockInFormState::Returned => [
                AssetStockInFormState::Submitted,
            ],
            default => [],
        };

        if (! in_array($target, $allowed, true)) {
            throw new InvalidAssetFormTransition(
                formType: 'AssetStockInForm',
                formId: (int) $this->id,
                from: $current->value,
                to: $target->value,
            );
        }
    }
}
