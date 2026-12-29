<?php

namespace App\Actions\ConsumablePurchase;

use App\Enums\ConsumablePurchaseOrderState;
use App\Models\ConsumablePurchaseOrder;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;

/**
 * 主管领导审批通过采购单：submitted → leader_approved，写入主管领导签名。
 *
 * $leaderSignature 已由控制器用 SignatureNormalizer + SignatureValidator 校验为合法纯 base64。
 * $signedAt 仅在复用时传入（手机扫码已存签名，保留原签字时间）；为空则取当前时间。
 */
class LeaderApprovePurchaseOrderAction
{
    public static function run(ConsumablePurchaseOrder $order, int $leaderUserId, string $leaderSignature, ?string $reviewNote, ?DateTimeInterface $signedAt = null): ConsumablePurchaseOrder
    {
        $order->assertCanTransitionTo(ConsumablePurchaseOrderState::LeaderApproved);

        return DB::transaction(function () use ($order, $leaderUserId, $leaderSignature, $reviewNote, $signedAt): ConsumablePurchaseOrder {
            $order->status = ConsumablePurchaseOrderState::LeaderApproved;
            $order->leader_signature_data = $leaderSignature;
            $order->leader_signed_at = $signedAt ?? now();
            $order->leader_signed_by = $leaderUserId;
            $order->leader_review_note = $reviewNote;
            $order->approved_at = now();
            $order->save();

            return $order;
        });
    }
}
