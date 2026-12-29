<?php

namespace App\Http\Controllers\Assets;

use App\Enums\AssetReturnFormState;
use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\AssetReturnForm;
use App\Models\User;
use App\Support\SignatureNormalizer;
use App\Support\SignatureValidator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\View\View;

/**
 * 资产退还单「管理员审批签字」手机扫码签字（免登录）。
 *
 * 退还单没有独立的「已签字」状态，终审环节即「已查看（待核准）」，
 * 因此可签状态为 {@see AssetReturnFormState::Viewed}；签字只回写管理员签名三字段，状态不变。
 * 真正的「通过并回收」仍由管理员在 web 端 / App 端确认（approve 时强制校验已签字）。
 *
 * 镜像 {@see \App\Http\Controllers\Assets\AssetRequestFormMobileSignatureController}，
 * 路由位于公共区，仅靠 signed 中间件校验链接合法性，不要求登录。
 */
class AssetReturnFormMobileSignatureController extends Controller
{
    /** 临时签名 URL（二维码 / 提交 / 状态查询共用）的有效期。 */
    public const EXPIRY_HOURS = 24;

    /**
     * 横版签字页：展示单据摘要 + 签字触发区，注入已签名的临时提交 / 状态 URL。
     */
    public function show(Request $request, AssetReturnForm $asset_return_form): View
    {
        $form = $asset_return_form;
        $form->load(['user:id,first_name,last_name,username', 'reviewerSigner:id,first_name,last_name,username']);
        // approver 由签名 URL 携带，不可篡改；用于落库记录签字人。
        $approverId = (int) $request->query('approver', 0);

        $params = ['asset_return_form' => $form, 'approver' => $approverId];
        $expiry = now()->addHours(self::EXPIRY_HOURS);

        return view('asset-return-forms.mobile-sign', [
            'form' => $form,
            'approverId' => $approverId,
            'signUrl' => URL::temporarySignedRoute('assets.return.mobile-sign.sign', $expiry, $params),
            'statusUrl' => URL::temporarySignedRoute('assets.return.mobile-sign.status', $expiry, $params),
            'canSign' => $form->status === AssetReturnFormState::Viewed,
            'hasSignature' => $form->hasReviewerSignature(),
            'pageTitle' => '资产退还申请 · 管理员审批签字',
            'signLabel' => '管理员电子签字',
            'signSubHint' => '签完保存后，回到电脑端或 App 点击「通过并回收」完成审批',
            'storedSignature' => $form->reviewer_signature_data
                ? 'data:image/png;base64,'.$form->reviewer_signature_data
                : null,
            'storedSignedAt' => $form->reviewer_signed_at?->toDateTimeString(),
        ]);
    }

    /**
     * 保存手机签字：仅「已查看（待核准）」状态可签，签字人审批权限二次校验，
     * 签名经规范化 + 合法性校验后写回。状态不变，approve 时复用已存签名。
     */
    public function sign(Request $request, AssetReturnForm $asset_return_form): JsonResponse
    {
        $form = $asset_return_form;

        if ($form->status !== AssetReturnFormState::Viewed) {
            return response()->json(['status' => 'error', 'message' => '该退还单当前状态不允许签字。'], 422);
        }

        $approverId = (int) $request->query('approver', 0);
        $approver = $approverId ? User::find($approverId) : null;
        if (! $approver || ! $approver->can('create', Asset::class)) {
            return response()->json(['status' => 'error', 'message' => '签字链接无效或审批权限已变更，请刷新页面重新获取二维码。'], 403);
        }

        $raw = $request->input('signature_data');
        $signature = SignatureNormalizer::normalize(is_string($raw) ? $raw : null);
        if (! SignatureValidator::isValid($signature)) {
            return response()->json(['status' => 'error', 'message' => '电子签名无效，请重新签名。'], 422);
        }

        $form->reviewer_signature_data = $signature;
        $form->reviewer_signed_by = $approverId;
        $form->reviewer_signed_at = now();
        $form->save();

        return response()->json([
            'status' => 'ok',
            'message' => '签字成功，请回到电脑端或 App 点击「通过并回收」完成审批。',
            'signature_data' => 'data:image/png;base64,'.$signature,
            'signed_at' => $form->reviewer_signed_at?->toDateTimeString(),
        ]);
    }

    /** 签字状态查询（Web 审批详情页轮询用）。 */
    public function status(Request $request, AssetReturnForm $asset_return_form): JsonResponse
    {
        $form = $asset_return_form;

        return response()->json([
            'status' => $form->status->value,
            'can_sign' => $form->status === AssetReturnFormState::Viewed,
            'has_signature' => $form->hasReviewerSignature(),
            'signature_data' => $form->reviewer_signature_data
                ? 'data:image/png;base64,'.$form->reviewer_signature_data
                : null,
            'signed_at' => $form->reviewer_signed_at?->toDateTimeString(),
            'signer_name' => trim(($form->reviewerSigner->first_name ?? '').' '.($form->reviewerSigner->last_name ?? '')) ?: null,
        ]);
    }
}
