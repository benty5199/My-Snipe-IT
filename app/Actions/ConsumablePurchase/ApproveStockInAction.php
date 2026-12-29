<?php

namespace App\Actions\ConsumablePurchase;

use App\Enums\ConsumablePurchaseOrderState;
use App\Exceptions\ConsumablePurchaseException;
use App\Models\Consumable;
use App\Models\ConsumablePurchaseOrder;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;

/**
 * 主管领导审批入库申请：
 *
 *   - 本次各行入库量 == 该行原始要货量 requested_qty → 无差异，免主管签字直接入库；
 *   - 存在差异且未确认按实际 → 转 discrepancy（不动库存、不签字）；
 *   - 存在差异且 $acceptActual=true → 按实际入库量完结该行，不再补差额（需主管签字）。
 *
 * 业务上按耗材型号一次性入库，因此差异基准取原始要货量 requested_qty，而非剩余待入量。
 * 入库完成时按本次量 adjustQuantity 累加库存，并把在途收货人签名覆盖写入主单。
 * 所有明细行完结 → completed，否则回到 leader_approved 继续下一批。
 *
 * $leaderSignature 已由控制器校验为合法纯 base64；无差异时可为 null（不覆盖采购审批阶段的签字）。
 *
 * @param  DateTimeInterface|null  $leaderSignedAt  复用时传入手机签字时间，保留原值
 */
class ApproveStockInAction
{
    public static function run(ConsumablePurchaseOrder $order, int $leaderUserId, ?string $leaderSignature, bool $acceptActual, ?DateTimeInterface $leaderSignedAt = null): ConsumablePurchaseOrder
    {
        $pending = $order->pendingStockin();

        if ($pending === []) {
            throw new ConsumablePurchaseException('没有待审批的入库申请。');
        }

        // 差异判定：以原始要货量 requested_qty 为基准（按型号一次性入库）
        $hasDiscrepancy = $order->pendingStockinHasDiscrepancy();

        if ($hasDiscrepancy && ! $acceptActual) {
            $order->assertCanTransitionTo(ConsumablePurchaseOrderState::Discrepancy);

            return DB::transaction(function () use ($order): ConsumablePurchaseOrder {
                $order->status = ConsumablePurchaseOrderState::Discrepancy;
                // 退回登记页要求修改入库量后重新签字提交：清空在途收货人签名，
                // 避免沿用差异批次的旧签字（pending_stockin 保留，便于覆盖重提）。
                $order->pending_receiver_signature_data = null;
                $order->pending_receiver_signed_at = null;
                $order->pending_receiver_signed_by = null;
                $order->save();

                return $order;
            });
        }

        return DB::transaction(function () use ($order, $leaderUserId, $leaderSignature, $leaderSignedAt): ConsumablePurchaseOrder {
            foreach ($order->pendingStockin() as $line) {
                $item = $order->items->firstWhere('id', (int) $line['item_id']);
                if ($item === null) {
                    continue;
                }

                $actual = (int) $line['qty'];

                $consumable = Consumable::findOrFail($item->consumable_id);
                $consumable->adjustQuantity($actual, "耗材采购入库：{$order->form_no}");

                $item->stocked_qty += $actual;
                $item->stocked_at = now();
                $item->markCompleted();
                $item->save();
            }

            // 收货人签名覆盖更新（取本批在途签名与签字时间）
            $order->receiver_signature_data = $order->pending_receiver_signature_data;
            $order->receiver_signed_at = $order->pending_receiver_signed_at;
            $order->receiver_signed_by = $order->pending_receiver_signed_by;

            // 清空在途
            $order->pending_stockin = null;
            $order->pending_receiver_signature_data = null;
            $order->pending_receiver_signed_at = null;
            $order->pending_receiver_signed_by = null;

            // 主管领导签字：仅当本次提供了有效签字（差异确认场景）才覆盖写入；
            // 无差异免签时保留采购审批阶段的签字，避免清空。
            if ($leaderSignature !== null && $leaderSignature !== '') {
                $order->leader_signature_data = $leaderSignature;
                $order->leader_signed_at = $leaderSignedAt ?? now();
                $order->leader_signed_by = $leaderUserId;
            }

            $order->load('items');
            $target = $order->areAllItemsCompleted()
                ? ConsumablePurchaseOrderState::Completed
                : ConsumablePurchaseOrderState::LeaderApproved;

            $order->assertCanTransitionTo($target);
            $order->status = $target;
            if ($target === ConsumablePurchaseOrderState::Completed) {
                $order->stockin_completed_at = now();
            }
            $order->save();

            return $order->load('items');
        });
    }
}
