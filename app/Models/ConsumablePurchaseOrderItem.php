<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 耗材采购申请明细行。
 *
 * requested_qty  要货量（申请时确定，不再变更）
 * stocked_qty    累计已入库量（每批审批通过后累加）
 * row_status     pending 未完结 / completed 已完结（含按实际完结的差异行）
 */
class ConsumablePurchaseOrderItem extends Model
{
    use HasFactory;

    protected $table = 'consumable_purchase_order_items';

    protected $fillable = [
        'purchase_order_id',
        'consumable_id',
        'consumable_name',
        'category_name',
        'requested_qty',
        'stocked_qty',
        'stocked_at',
        'row_status',
    ];

    protected $casts = [
        'purchase_order_id' => 'int',
        'consumable_id' => 'int',
        'requested_qty' => 'int',
        'stocked_qty' => 'int',
        'stocked_at' => 'datetime',
    ];

    protected $attributes = [
        'stocked_qty' => 0,
        'row_status' => 'pending',
    ];

    public const ROW_PENDING = 'pending';

    public const ROW_COMPLETED = 'completed';

    /**
     * 所属主单。
     *
     * @return BelongsTo<ConsumablePurchaseOrder, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(ConsumablePurchaseOrder::class, 'purchase_order_id', 'id');
    }

    /**
     * 耗材（实时关联，名称以快照字段为准）。
     *
     * @return BelongsTo<Consumable, $this>
     */
    public function consumable(): BelongsTo
    {
        return $this->belongsTo(Consumable::class, 'consumable_id', 'id');
    }

    /**
     * 该行是否已完结。
     */
    public function isCompleted(): bool
    {
        return $this->row_status === self::ROW_COMPLETED;
    }

    /**
     * 剩余待入库量 = 要货量 − 累计已入库量。
     */
    public function remainingQty(): int
    {
        return max(0, $this->requested_qty - $this->stocked_qty);
    }

    /**
     * 标记该行完结。
     */
    public function markCompleted(): void
    {
        $this->row_status = self::ROW_COMPLETED;
    }
}
