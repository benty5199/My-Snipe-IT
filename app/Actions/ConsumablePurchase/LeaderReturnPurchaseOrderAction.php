<?php

namespace App\Actions\ConsumablePurchase;

use App\Enums\ConsumablePurchaseOrderState;
use App\Exceptions\ConsumablePurchaseException;
use App\Models\ConsumablePurchaseOrder;
use Illuminate\Support\Facades\DB;

/**
 * 主管领导退回采购单：submitted → returned，退回耗材管理员修改后重新提交。
 *
 * 退回理由必填（trim 后不能为空）。
 * 退回不需要电子签字，但记录操作人 / 时间留痕。
 */
class LeaderReturnPurchaseOrderAction
{
    public static function run(ConsumablePurchaseOrder $order, int $leaderUserId, string $reviewNote): ConsumablePurchaseOrder
    {
        $note = trim($reviewNote);
        if ($note === '') {
            throw new ConsumablePurchaseException('退回理由不能为空。');
        }

        $order->assertCanTransitionTo(ConsumablePurchaseOrderState::Returned);

        return DB::transaction(function () use ($order, $leaderUserId, $note): ConsumablePurchaseOrder {
            $order->status = ConsumablePurchaseOrderState::Returned;
            $order->leader_review_note = $note;
            // leader_signed_by / leader_signed_at 作为「退回操作人」留痕，供详情页退回横幅展示，予以保留；
            // 但清空签名图片，避免退回后修改重提时复用本轮旧签名。
            $order->leader_signed_by = $leaderUserId;
            $order->leader_signed_at = now();
            $order->leader_signature_data = null;
            $order->save();

            return $order;
        });
    }
}
