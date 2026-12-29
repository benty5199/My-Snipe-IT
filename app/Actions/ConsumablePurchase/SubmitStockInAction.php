<?php

namespace App\Actions\ConsumablePurchase;

use App\Enums\ConsumablePurchaseOrderState;
use App\Exceptions\ConsumablePurchaseException;
use App\Models\ConsumablePurchaseOrder;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;

/**
 * 提交入库申请（耗材管理员登记到货）：
 *   leader_approved / stockin_submitted / discrepancy → stockin_submitted
 *
 * 新提交会覆盖未审批的在途申请（pending_*）。明细行归属与未完结校验在控制器完成。
 *
 * @param  array<int, array{item_id:int, qty:int}>  $lines  勾选的本次到货行
 */
class SubmitStockInAction
{
    /**
     * @param  array<int, array{item_id:int, qty:int}>  $lines
     * @param  DateTimeInterface|null  $receiverSignedAt  复用时传入手机签字时间，保留原值；为空取当前时间
     */
    public static function run(ConsumablePurchaseOrder $order, int $adminUserId, array $lines, string $receiverSignature, ?DateTimeInterface $receiverSignedAt = null): ConsumablePurchaseOrder
    {
        $order->assertCanTransitionTo(ConsumablePurchaseOrderState::StockInSubmitted);

        return DB::transaction(function () use ($order, $adminUserId, $lines, $receiverSignature, $receiverSignedAt): ConsumablePurchaseOrder {
            $snapshot = [];

            foreach ($lines as $line) {
                $item = $order->items->firstWhere('id', (int) $line['item_id']);

                if ($item === null) {
                    throw new ConsumablePurchaseException('入库明细行不存在或不属于该采购单。');
                }

                if ($item->isCompleted()) {
                    throw new ConsumablePurchaseException("耗材「{$item->consumable_name}」已完结入库，不能重复登记。");
                }

                $qty = (int) $line['qty'];
                if ($qty < 1) {
                    throw new ConsumablePurchaseException("耗材「{$item->consumable_name}」的本次入库量必须大于 0。");
                }

                $snapshot[] = [
                    'item_id' => $item->id,
                    'name' => $item->consumable_name,
                    'qty' => $qty,
                ];
            }

            $order->status = ConsumablePurchaseOrderState::StockInSubmitted;
            $order->pending_stockin = $snapshot;
            $order->pending_receiver_signature_data = $receiverSignature;
            $order->pending_receiver_signed_at = $receiverSignedAt ?? now();
            $order->pending_receiver_signed_by = $adminUserId;
            // 重新提交即视为已处理退回：清空上一轮入库退回留痕，避免横幅持续展示。
            $order->stockin_return_note = null;
            $order->stockin_returned_by = null;
            $order->stockin_returned_at = null;
            $order->save();

            return $order;
        });
    }
}
