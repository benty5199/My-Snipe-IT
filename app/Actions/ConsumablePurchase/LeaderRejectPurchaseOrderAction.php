<?php

namespace App\Actions\ConsumablePurchase;

use App\Enums\ConsumablePurchaseOrderState;
use App\Models\ConsumablePurchaseOrder;
use Illuminate\Support\Facades\DB;

/**
 * 主管领导驳回采购单：submitted → rejected（终态）。
 */
class LeaderRejectPurchaseOrderAction
{
    public static function run(ConsumablePurchaseOrder $order, int $leaderUserId, ?string $reviewNote): ConsumablePurchaseOrder
    {
        $order->assertCanTransitionTo(ConsumablePurchaseOrderState::Rejected);

        return DB::transaction(function () use ($order, $reviewNote): ConsumablePurchaseOrder {
            $order->status = ConsumablePurchaseOrderState::Rejected;
            $order->leader_review_note = $reviewNote;
            // 驳回即终止本轮审批：清空已存（含手机扫码）签名，避免后续流转复用
            $order->leader_signature_data = null;
            $order->save();

            return $order;
        });
    }
}
