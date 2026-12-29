<?php

namespace App\Http\Controllers\Consumables;

use App\Enums\ConsumablePurchaseOrderState;
use App\Http\Controllers\Controller;
use App\Models\Consumable;
use App\Models\ConsumablePurchaseOrder;
use App\Models\User;
use App\Support\SignatureNormalizer;
use App\Support\SignatureValidator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\View\View;

/**
 * 耗材采购主管领导「手机扫码签字」（免登录）。
 *
 * 入口是 web 详情页生成的临时签名 URL（24h 有效，携带 approver 参数防篡改），
 * 手机扫码后打开横版签字页，签完把签名写回采购单；状态保持待审批，
 * 真正的审批通过仍由主管在 web 端确认（复用已存签名）。
 *
 * 路由均位于公共区，仅靠 signed 中间件校验链接合法性，不要求登录。
 */
class PurchaseMobileSignatureController extends Controller
{
    /** 临时签名 URL（二维码 / 提交 / 状态查询共用）的有效期。 */
    public const EXPIRY_HOURS = 24;

    /**
     * 横版签字页：展示单据摘要 + 签字触发区，注入已签名的临时提交/状态 URL。
     */
    public function show(Request $request, ConsumablePurchaseOrder $consumablePurchaseOrder): View
    {
        $order = $consumablePurchaseOrder;
        $order->load(['creator:id,first_name,last_name,username', 'items:id,purchase_order_id,consumable_name,requested_qty']);
        // approver 由签名 URL 携带，不可篡改；用于落库记录签字人。
        $approverId = (int) $request->query('approver', 0);

        $params = ['consumablePurchaseOrder' => $order, 'approver' => $approverId];
        $expiry = now()->addHours(self::EXPIRY_HOURS);

        return view('consumables.purchase.mobile-sign', [
            'order' => $order,
            'approverId' => $approverId,
            'signUrl' => URL::temporarySignedRoute('consumables.purchase.mobile-sign.sign', $expiry, $params),
            'statusUrl' => URL::temporarySignedRoute('consumables.purchase.mobile-sign.status', $expiry, $params),
            'canSign' => $order->status->isAwaitingLeader(),
            'hasSignature' => (bool) $order->leader_signature_data,
        ]);
    }

    /**
     * 保存手机签字：主管可处理的状态（待采购审批 / 待入库审批 / 差异待确认）均可签，
     * 签字人审批权限二次校验，签名经规范化 + 合法性校验。
     */
    public function sign(Request $request, ConsumablePurchaseOrder $consumablePurchaseOrder): JsonResponse
    {
        $order = $consumablePurchaseOrder;

        if (! $order->status->isAwaitingLeader()) {
            return response()->json(['status' => 'error', 'message' => '该采购单当前状态不允许签字。'], 422);
        }

        $approverId = (int) $request->query('approver', 0);
        $approver = $approverId ? User::find($approverId) : null;
        if (! $approver || ! $approver->can('consumables.purchase.approve')) {
            return response()->json(['status' => 'error', 'message' => '签字链接无效或审批权限已变更，请刷新页面重新获取二维码。'], 403);
        }

        $raw = $request->input('signature_data');
        $signature = SignatureNormalizer::normalize(is_string($raw) ? $raw : null);
        if (! SignatureValidator::isValid($signature)) {
            return response()->json(['status' => 'error', 'message' => '电子签名无效，请重新签名。'], 422);
        }

        $order->leader_signature_data = $signature;
        $order->leader_signed_by = $approverId;
        $order->leader_signed_at = now();
        $order->save();

        $hint = $order->status === ConsumablePurchaseOrderState::Submitted
            ? '签字成功，请回到电脑端点击「审批通过」完成审批。'
            : '签字成功，请回到电脑端点击「确认入库」完成入库审批。';

        return response()->json([
            'status' => 'ok',
            'message' => $hint,
            'signature_data' => 'data:image/png;base64,'.$signature,
            'signed_at' => $order->leader_signed_at?->toDateTimeString(),
        ]);
    }

    /**
     * 签字状态查询（手机端轮询用）。
     */
    public function status(Request $request, ConsumablePurchaseOrder $consumablePurchaseOrder): JsonResponse
    {
        $order = $consumablePurchaseOrder;

        return response()->json([
            'status' => $order->status->value,
            'can_sign' => $order->status->isAwaitingLeader(),
            'has_signature' => (bool) $order->leader_signature_data,
            'signature_data' => $order->leader_signature_data
                ? 'data:image/png;base64,'.$order->leader_signature_data
                : null,
            'signed_at' => $order->leader_signed_at?->toDateTimeString(),
        ]);
    }

    /* =========================================================================
     * 收货人「手机扫码签字」（登记到货页扫码，横版签字）：
     * 与主管领导签字同构，签名落在在途字段 pending_receiver_*，状态不变，
     * 到货登记提交时复用已存签名。
     * ========================================================================= */

    /** 横版签字页（收货人）：展示单据摘要 + 签字触发区。 */
    public function receiverShow(Request $request, ConsumablePurchaseOrder $consumablePurchaseOrder): View
    {
        $order = $consumablePurchaseOrder;
        $order->load(['creator:id,first_name,last_name,username', 'items:id,purchase_order_id,consumable_name,requested_qty']);
        $receiverId = (int) $request->query('receiver', 0);

        $params = ['consumablePurchaseOrder' => $order, 'receiver' => $receiverId];
        $expiry = now()->addHours(self::EXPIRY_HOURS);

        return view('consumables.purchase.mobile-sign', [
            'order' => $order,
            'signUrl' => URL::temporarySignedRoute('consumables.purchase.mobile-receiver-sign.sign', $expiry, $params),
            'statusUrl' => URL::temporarySignedRoute('consumables.purchase.mobile-receiver-sign.status', $expiry, $params),
            'canSign' => $order->status->isReceiverSignable(),
            'hasSignature' => (bool) $order->pending_receiver_signature_data,
            'pageTitle' => '耗材采购入库 · 收货人签字',
            'signLabel' => '收货人电子签字',
            'signSubHint' => '签完保存后，回到电脑端点击「确认入库」完成到货登记',
            'storedSignature' => $order->pending_receiver_signature_data
                ? 'data:image/png;base64,'.$order->pending_receiver_signature_data
                : null,
            'storedSignedAt' => $order->pending_receiver_signed_at?->toDateTimeString(),
        ]);
    }

    /** 保存收货人手机签字：仅可签字状态可签，收货人入库登记权限二次校验。 */
    public function receiverSign(Request $request, ConsumablePurchaseOrder $consumablePurchaseOrder): JsonResponse
    {
        $order = $consumablePurchaseOrder;

        if (! $order->status->isReceiverSignable()) {
            return response()->json(['status' => 'error', 'message' => '该采购单当前状态不允许签字。'], 422);
        }

        $receiverId = (int) $request->query('receiver', 0);
        $receiver = $receiverId ? User::find($receiverId) : null;
        if (! $receiver || ! $receiver->can('create', Consumable::class)) {
            return response()->json(['status' => 'error', 'message' => '签字链接无效或入库登记权限已变更，请刷新页面重新获取二维码。'], 403);
        }

        $raw = $request->input('signature_data');
        $signature = SignatureNormalizer::normalize(is_string($raw) ? $raw : null);
        if (! SignatureValidator::isValid($signature)) {
            return response()->json(['status' => 'error', 'message' => '电子签名无效，请重新签名。'], 422);
        }

        // 落在在途字段：到货登记提交时复用，主管审批通过后由 ApproveStockInAction 转存到最终字段。
        $order->pending_receiver_signature_data = $signature;
        $order->pending_receiver_signed_by = $receiverId;
        $order->pending_receiver_signed_at = now();
        $order->save();

        return response()->json([
            'status' => 'ok',
            'message' => '签字成功，请回到电脑端点击「确认入库」完成到货登记。',
            'signature_data' => 'data:image/png;base64,'.$signature,
            'signed_at' => $order->pending_receiver_signed_at?->toDateTimeString(),
        ]);
    }

    /** 收货人签字状态查询（手机端 / 登记页轮询用）。 */
    public function receiverStatus(Request $request, ConsumablePurchaseOrder $consumablePurchaseOrder): JsonResponse
    {
        $order = $consumablePurchaseOrder;

        return response()->json([
            'status' => $order->status->value,
            'can_sign' => $order->status->isReceiverSignable(),
            'has_signature' => (bool) $order->pending_receiver_signature_data,
            'signature_data' => $order->pending_receiver_signature_data
                ? 'data:image/png;base64,'.$order->pending_receiver_signature_data
                : null,
            'signed_at' => $order->pending_receiver_signed_at?->toDateTimeString(),
        ]);
    }
}
