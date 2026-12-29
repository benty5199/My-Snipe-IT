<?php

namespace App\Actions\ConsumablePurchase;

use App\Enums\ConsumablePurchaseOrderState;
use App\Exceptions\ConsumablePurchaseException;
use App\Models\ConsumablePurchaseOrder;
use Illuminate\Support\Facades\DB;

/**
 * 主管领导退回在途入库申请：
 *
 *   stockin_submitted / discrepancy → leader_approved，
 *
 * 用于入库申请填写有误（如型号选错、登记量错误）等场景：清空本批在途数据
 * （pending_stockin + pending_receiver_*），耗材管理员回到「登记到货」页重新提交。
 *
 * 与「差异转 discrepancy」的区别：discrepancy 保留在途批次仅清收货人签字、要求改量重签；
 * 本动作整批作废，管理员从零重新登记。
 *
 * 退回理由必填（trim 后不能为空），记录操作人 / 时间留痕。
 * 主管采购审批签字保留，不覆盖。
 */
class ReturnStockInAction
{
    public static function run(ConsumablePurchaseOrder $order, int $leaderUserId, string $reviewNote): ConsumablePurchaseOrder
    {
        $note = trim($reviewNote);
        if ($note === '') {
            throw new ConsumablePurchaseException('退回理由不能为空。');
        }

        if ($order->pendingStockin() === []) {
            throw new ConsumablePurchaseException('没有待审批的入库申请，无法退回。');
        }

        $order->assertCanTransitionTo(ConsumablePurchaseOrderState::LeaderApproved);

        return DB::transaction(function () use ($order, $leaderUserId, $note): ConsumablePurchaseOrder {
            $order->status = ConsumablePurchaseOrderState::LeaderApproved;
            // 整批作废：清空在途登记量与收货人签字，管理员重新登记。
            $order->pending_stockin = null;
            $order->pending_receiver_signature_data = null;
            $order->pending_receiver_signed_at = null;
            $order->pending_receiver_signed_by = null;
            // 退回留痕：理由 + 操作人 + 时间（不覆盖采购审批签字 leader_*）。
            $order->stockin_return_note = $note;
            $order->stockin_returned_by = $leaderUserId;
            $order->stockin_returned_at = now();
            $order->save();

            return $order;
        });
    }
}
