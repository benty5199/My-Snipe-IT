<?php

namespace App\Actions\ConsumablePurchase;

use App\Enums\ConsumablePurchaseOrderState;
use App\Models\Consumable;
use App\Models\ConsumablePurchaseOrder;
use Illuminate\Support\Facades\DB;

/**
 * 提交耗材采购申请单：创建主单 + 明细行，生成单号，状态置为 submitted。
 *
 * 入参 $items 已在控制器校验：[['consumable_id' => int, 'requested_qty' => int], ...]。
 */
class SubmitPurchaseOrderAction
{
    /**
     * @param  array<int, array{consumable_id:int, requested_qty:int}>  $items
     */
    public static function run(array $items, ?string $applicantNote, int $userId, ?int $companyId): ConsumablePurchaseOrder
    {
        return DB::transaction(function () use ($items, $applicantNote, $userId, $companyId): ConsumablePurchaseOrder {
            $order = new ConsumablePurchaseOrder;
            $order->form_no = ConsumablePurchaseOrder::nextFormNumber();
            $order->company_id = $companyId;
            $order->created_by = $userId;
            $order->status = ConsumablePurchaseOrderState::Submitted;
            $order->applicant_note = $applicantNote;
            $order->submitted_at = now();
            $order->save();

            foreach ($items as $row) {
                $consumable = Consumable::findOrFail($row['consumable_id']);

                $order->items()->create([
                    'consumable_id' => $consumable->id,
                    'consumable_name' => $consumable->name,
                    'category_name' => $consumable->category?->name,
                    'requested_qty' => (int) $row['requested_qty'],
                ]);
            }

            return $order->load('items');
        });
    }
}
