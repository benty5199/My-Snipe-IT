<?php

namespace App\Models;

use App\Enums\ConsumablePurchaseOrderState;
use App\Exceptions\InvalidAssetFormTransition;
use App\Support\SignatureValidator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * 耗材采购申请单（采购进货，增加库存）。
 *
 * 耗材管理员填写明细并提交 → 主管领导审批签字 → 可分批到货入库
 * （每行独立入库，收货人签名主单只存一处、每批审批通过后覆盖）。
 * 与现有「耗材申请（领用出库）」为两条独立流程。
 */
class ConsumablePurchaseOrder extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $table = 'consumable_purchase_orders';

    protected $fillable = [
        'form_no',
        'company_id',
        'created_by',
        'status',
        'applicant_note',
        'leader_signature_data',
        'leader_signed_at',
        'leader_signed_by',
        'receiver_signature_data',
        'receiver_signed_at',
        'receiver_signed_by',
        'pending_stockin',
        'pending_receiver_signature_data',
        'pending_receiver_signed_at',
        'pending_receiver_signed_by',
        'leader_review_note',
        'stockin_return_note',
        'stockin_returned_by',
        'stockin_returned_at',
        'submitted_at',
        'approved_at',
        'stockin_completed_at',
    ];

    protected $casts = [
        'status' => ConsumablePurchaseOrderState::class,
        'company_id' => 'int',
        'created_by' => 'int',
        'leader_signed_by' => 'int',
        'receiver_signed_by' => 'int',
        'pending_receiver_signed_by' => 'int',
        'stockin_returned_by' => 'int',
        'pending_stockin' => 'array',
        'leader_signed_at' => 'datetime',
        'receiver_signed_at' => 'datetime',
        'pending_receiver_signed_at' => 'datetime',
        'stockin_returned_at' => 'datetime',
        'submitted_at' => 'datetime',
        'approved_at' => 'datetime',
        'stockin_completed_at' => 'datetime',
    ];

    protected $attributes = [
        'status' => 'submitted',
    ];

    /**
     * 明细行。
     *
     * @return HasMany<ConsumablePurchaseOrderItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(ConsumablePurchaseOrderItem::class, 'purchase_order_id', 'id');
    }

    /**
     * 申请人（耗材管理员）。
     *
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by', 'id');
    }

    /**
     * 主管领导签字人。
     *
     * @return BelongsTo<User, $this>
     */
    public function leaderSigner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'leader_signed_by', 'id');
    }

    /**
     * 收货人（最新一批签字人）。
     *
     * @return BelongsTo<User, $this>
     */
    public function receiverSigner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'receiver_signed_by', 'id');
    }

    /**
     * 收货人（在途 / 待审批批次的签字人）。
     *
     * @return BelongsTo<User, $this>
     */
    public function receiverPendingSigner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pending_receiver_signed_by', 'id');
    }

    /**
     * 入库审批退回操作人（主管领导）。
     *
     * @return BelongsTo<User, $this>
     */
    public function stockinReturner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'stockin_returned_by', 'id');
    }

    public function scopeUnfinished(Builder $query): Builder
    {
        return $query->whereIn('status', [
            ConsumablePurchaseOrderState::Submitted->value,
            ConsumablePurchaseOrderState::LeaderApproved->value,
            ConsumablePurchaseOrderState::StockInSubmitted->value,
            ConsumablePurchaseOrderState::Discrepancy->value,
        ]);
    }

    public function scopeAwaitingLeader(Builder $query): Builder
    {
        return $query->whereIn('status', [
            ConsumablePurchaseOrderState::Submitted->value,
            ConsumablePurchaseOrderState::StockInSubmitted->value,
            ConsumablePurchaseOrderState::Discrepancy->value,
        ]);
    }

    public function scopeForCompany(Builder $query, ?int $companyId): Builder
    {
        return $query->when(! is_null($companyId), fn (Builder $q): Builder => $q->where('company_id', $companyId));
    }

    /**
     * 要货总量。
     */
    public function totalRequestedQty(): int
    {
        return (int) $this->items->sum('requested_qty');
    }

    /**
     * 累计已入库总量。
     */
    public function totalStockedQty(): int
    {
        return (int) $this->items->sum('stocked_qty');
    }

    /**
     * 所有明细行是否都已完结。
     */
    public function areAllItemsCompleted(): bool
    {
        return $this->items->isNotEmpty()
            && $this->items->every(fn (ConsumablePurchaseOrderItem $item): bool => $item->isCompleted());
    }

    /**
     * 解析在途入库快照。
     *
     * @return array<int, array{item_id:int, name:string, qty:int}>
     */
    public function pendingStockin(): array
    {
        return is_array($this->pending_stockin) ? $this->pending_stockin : [];
    }

    /**
     * 在途入库快照附带每行的原始要货量（requested_qty），供页面展示「要货量」列。
     *
     * @return array<int, array{item_id:int, name:string, qty:int, requested_qty:int}>
     */
    public function pendingStockinWithRequestedQty(): array
    {
        return array_map(function (array $line): array {
            $item = $this->items->firstWhere('id', (int) $line['item_id']);
            $line['requested_qty'] = $item ? (int) $item->requested_qty : 0;

            return $line;
        }, $this->pendingStockin());
    }

    /**
     * 在途入库是否存在「需要主管签字确认」的差异：
     * 业务上按耗材型号一次性入库，因此以原始要货量 requested_qty 为基准，
     * 任一行本次入库量 != 要货量即视为差异（需主管扫码签字确认按实际量入库、需求完结）。
     */
    public function pendingStockinHasDiscrepancy(): bool
    {
        foreach ($this->pendingStockin() as $line) {
            $item = $this->items->firstWhere('id', (int) $line['item_id']);
            if ($item !== null && (int) $line['qty'] !== (int) $item->requested_qty) {
                return true;
            }
        }

        return false;
    }

    /**
     * 主管是否已就「当前在途入库批次」完成签字（签字时间晚于收货人提交本批的时间）。
     * 用于区分「本批入库的新鲜签字」与采购审批阶段遗留的旧签字，避免跨动作复用。
     * 用严格大于（gt）而非 gte：DB datetime 为秒级精度，同秒视为尚未为本批签字，
     * 正常扫码流程（相隔分钟级）不受影响。
     */
    public function hasFreshStockinLeaderSignature(): bool
    {
        if (! SignatureValidator::isValid($this->leader_signature_data)
            || $this->leader_signed_at === null
            || $this->pending_receiver_signed_at === null) {
            return false;
        }

        return $this->leader_signed_at->gt($this->pending_receiver_signed_at);
    }

    /**
     * 生成下一个单号：HCCG + yyyyMMdd + 3 位序号。
     *
     * 使用 lockForUpdate 防并发重号，必须在数据库事务内调用。
     */
    public static function nextFormNumber(): string
    {
        $prefix = 'HCCG'.now()->format('Ymd');

        $latest = self::withTrashed()
            ->where('form_no', 'like', $prefix.'%')
            ->lockForUpdate()
            ->orderByDesc('form_no')
            ->value('form_no');

        $sequence = $latest ? ((int) substr((string) $latest, -3)) + 1 : 1;

        return $prefix.str_pad((string) $sequence, 3, '0', STR_PAD_LEFT);
    }

    /**
     * 断言当前状态允许流转到目标状态，否则抛 409 异常。
     *
     * 合法流转：
     *   submitted         → leader_approved | rejected | returned（主管退回）
     *   returned          → submitted（耗材管理员修改后重新提交）
     *   leader_approved   → stockin_submitted
     *   stockin_submitted → stockin_submitted（覆盖在途）| leader_approved（分批完成）| completed（全单完成）| discrepancy
     *   discrepancy       → stockin_submitted（重提覆盖）| leader_approved（按实际分批完成）| completed（全单完成）
     *   completed / rejected 为终态。
     *
     * @throws InvalidAssetFormTransition
     */
    public function assertCanTransitionTo(ConsumablePurchaseOrderState $target): void
    {
        $current = $this->status;

        // 在途入库申请允许重复提交覆盖（幂等自流转）。
        if ($current === $target && $target === ConsumablePurchaseOrderState::StockInSubmitted) {
            return;
        }

        $allowed = match ($current) {
            ConsumablePurchaseOrderState::Submitted => [
                ConsumablePurchaseOrderState::LeaderApproved,
                ConsumablePurchaseOrderState::Rejected,
                ConsumablePurchaseOrderState::Returned,
            ],
            ConsumablePurchaseOrderState::Returned => [
                ConsumablePurchaseOrderState::Submitted,
            ],
            ConsumablePurchaseOrderState::LeaderApproved => [
                ConsumablePurchaseOrderState::StockInSubmitted,
            ],
            ConsumablePurchaseOrderState::StockInSubmitted => [
                ConsumablePurchaseOrderState::StockInSubmitted,
                ConsumablePurchaseOrderState::LeaderApproved,
                ConsumablePurchaseOrderState::Completed,
                ConsumablePurchaseOrderState::Discrepancy,
            ],
            ConsumablePurchaseOrderState::Discrepancy => [
                ConsumablePurchaseOrderState::StockInSubmitted,
                ConsumablePurchaseOrderState::LeaderApproved,
                ConsumablePurchaseOrderState::Completed,
            ],
            default => [],
        };

        if (! in_array($target, $allowed, true)) {
            throw new InvalidAssetFormTransition(
                formType: 'ConsumablePurchaseOrder',
                formId: (int) $this->id,
                from: $current->value,
                to: $target->value,
            );
        }
    }
}
