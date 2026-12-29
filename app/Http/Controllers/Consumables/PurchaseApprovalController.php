<?php

namespace App\Http\Controllers\Consumables;

use App\Actions\ConsumablePurchase\ApproveStockInAction;
use App\Actions\ConsumablePurchase\LeaderApprovePurchaseOrderAction;
use App\Actions\ConsumablePurchase\LeaderRejectPurchaseOrderAction;
use App\Actions\ConsumablePurchase\LeaderReturnPurchaseOrderAction;
use App\Actions\ConsumablePurchase\ReturnStockInAction;
use App\Enums\ConsumablePurchaseOrderState;
use App\Exceptions\ConsumablePurchaseException;
use App\Exceptions\InvalidAssetFormTransition;
use App\Http\Controllers\Controller;
use App\Models\ConsumablePurchaseOrder;
use App\Support\SignatureNormalizer;
use App\Support\SignatureValidator;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Throwable;

/**
 * 主管领导审批（Web）：采购单通过/驳回 + 入库申请通过（含电子签字）。
 *
 * 仅拥有 consumables.purchase.approve 权限的账号可操作；超管经 Gate::before 全通。
 */
class PurchaseApprovalController extends Controller
{
    use PurchaseShowRedirect;

    private function authorizeApprove(): void
    {
        if (! Auth::user()->can('consumables.purchase.approve')) {
            throw new AuthorizationException;
        }
    }

    /**
     * 主管领导审批通过采购单（submitted → leader_approved）。
     */
    public function leaderApprove(Request $request, ConsumablePurchaseOrder $consumablePurchaseOrder): RedirectResponse
    {
        $this->authorizeApprove();
        $order = $consumablePurchaseOrder;

        $data = $request->validate([
            'leader_signature_data' => ['nullable', 'string'],
            'leader_review_note' => ['nullable', 'string', 'max:1000'],
        ]);

        // 优先使用本次 web 端签名；未签时若手机扫码已存有效签名，则复用（保留原签字人/时间）。
        $signature = SignatureNormalizer::normalize($data['leader_signature_data'] ?? null);
        $signerId = (int) Auth::id();
        $signedAt = null;
        if (! SignatureValidator::isValid($signature)) {
            if ($order->status === ConsumablePurchaseOrderState::Submitted
                && SignatureValidator::isValid($order->leader_signature_data)) {
                $signature = $order->leader_signature_data;
                $signerId = (int) ($order->leader_signed_by ?? Auth::id());
                $signedAt = $order->leader_signed_at;
            } else {
                return redirect()->back()->withInput()
                    ->with('error', '请先完成电子签名（可在本页签名板签字，或用手机扫码签字）后再审批。');
            }
        }

        try {
            LeaderApprovePurchaseOrderAction::run(
                $order,
                $signerId,
                $signature,
                array_key_exists('leader_review_note', $data) ? $data['leader_review_note'] : null,
                $signedAt
            );
        } catch (InvalidAssetFormTransition|ConsumablePurchaseException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        } catch (Throwable $e) {
            return redirect()->back()->with('error', '审批失败：'.$e->getMessage());
        }

        return $this->redirectToPurchaseShow($order, $request)
            ->with('success', '采购单已审批通过，可以打印采购单并安排到货入库。');
    }

    /**
     * 主管扫码签字状态查询：web 详情页轮询，手机签完后据此自动刷新。
     *
     * 入库审批场景传 since=<本批收货人提交时间>：仅当主管签字时间不早于该时间
     * 才算「本批新鲜已签」，避免误把采购审批阶段的旧签字当成已签而死循环刷新。
     */
    public function signatureStatus(Request $request, ConsumablePurchaseOrder $consumablePurchaseOrder): JsonResponse
    {
        $this->authorizeApprove();
        $order = $consumablePurchaseOrder;

        $hasSignature = (bool) $order->leader_signature_data;
        $sinceRaw = $request->query('since');
        if (is_string($sinceRaw) && $sinceRaw !== '') {
            try {
                $since = Carbon::parse($sinceRaw);
                $hasSignature = SignatureValidator::isValid($order->leader_signature_data)
                    && $order->leader_signed_at !== null
                    && $order->leader_signed_at->gt($since);
            } catch (Throwable) {
                // since 解析失败时回退到普通判定
            }
        }

        return response()->json([
            'status' => $order->status->value,
            'has_signature' => $hasSignature,
            'signed_at' => $order->leader_signed_at?->toDateTimeString(),
        ]);
    }

    /**
     * 主管领导驳回采购单（submitted → rejected）。
     */
    public function leaderReject(Request $request, ConsumablePurchaseOrder $consumablePurchaseOrder): RedirectResponse
    {
        $this->authorizeApprove();
        $order = $consumablePurchaseOrder;

        $data = $request->validate([
            'leader_review_note' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            LeaderRejectPurchaseOrderAction::run(
                $order,
                (int) Auth::id(),
                array_key_exists('leader_review_note', $data) ? $data['leader_review_note'] : null
            );
        } catch (InvalidAssetFormTransition|ConsumablePurchaseException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        } catch (Throwable $e) {
            return redirect()->back()->with('error', '驳回失败：'.$e->getMessage());
        }

        return $this->redirectToPurchaseShow($order, $request)
            ->with('success', '采购单已驳回。');
    }

    /**
     * 主管领导退回采购单（submitted → returned），退回耗材管理员修改后重提。
     */
    public function leaderReturn(Request $request, ConsumablePurchaseOrder $consumablePurchaseOrder): RedirectResponse
    {
        $this->authorizeApprove();
        $order = $consumablePurchaseOrder;

        $data = $request->validate([
            'leader_review_note' => ['required', 'string', 'max:1000'],
        ]);

        try {
            LeaderReturnPurchaseOrderAction::run(
                $order,
                (int) Auth::id(),
                $data['leader_review_note']
            );
        } catch (InvalidAssetFormTransition|ConsumablePurchaseException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        } catch (Throwable $e) {
            return redirect()->back()->with('error', '退回失败：'.$e->getMessage());
        }

        return $this->redirectToPurchaseShow($order, $request)
            ->with('success', '采购单已退回，等待耗材管理员修改后重新提交。');
    }

    /**
     * 主管领导审批入库申请。
     *
     * accept_actual=1 时，存在差异的行按实际到货量完结（不再补差额）；
     * accept_actual=0 且存在差异时，转「差异待确认」由耗材管理员改量重签。
     */
    public function approveStockIn(Request $request, ConsumablePurchaseOrder $consumablePurchaseOrder): RedirectResponse
    {
        $this->authorizeApprove();
        $order = $consumablePurchaseOrder;

        $data = $request->validate([
            'leader_signature_data' => ['nullable', 'string'],
            'accept_actual' => ['nullable', 'boolean'],
        ]);

        // 是否需要主管签字：本次入库量与原始要货量不一致（差异确认按实际入库）。
        $needsSignature = $order->pendingStockinHasDiscrepancy();

        // 优先使用本次 web 端签名；未签时差异场景可复用手机扫码已存的「本批新鲜签字」（保留签字人/时间）。
        $signature = SignatureNormalizer::normalize($data['leader_signature_data'] ?? null);
        $signerId = (int) Auth::id();
        $signedAt = null;
        if (! SignatureValidator::isValid($signature)) {
            if ($needsSignature && $order->hasFreshStockinLeaderSignature()) {
                $signature = $order->leader_signature_data;
                $signerId = (int) ($order->leader_signed_by ?? Auth::id());
                $signedAt = $order->leader_signed_at;
            } elseif ($needsSignature) {
                return redirect()->back()->withInput()
                    ->with('error', '本次入库量与要货量不一致，请先完成主管领导电子签名（手机扫码或本页签名板）后再确认入库。');
            } else {
                // 无差异：免主管签字，签名留空（action 不覆盖采购审批阶段的签字）
                $signature = null;
            }
        }

        try {
            $updated = ApproveStockInAction::run(
                $order,
                $signerId,
                $signature,
                (bool) ($data['accept_actual'] ?? false),
                $signedAt
            );
        } catch (InvalidAssetFormTransition|ConsumablePurchaseException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        } catch (Throwable $e) {
            return redirect()->back()->with('error', '审批失败：'.$e->getMessage());
        }

        if ($updated->status === ConsumablePurchaseOrderState::Discrepancy) {
            return $this->redirectToPurchaseShow($order, $request)
                ->with('error', '本次到货量与要货量存在差异，已退回耗材管理员确认。');
        }

        $msg = $updated->status === ConsumablePurchaseOrderState::Completed
            ? '入库审批通过，本单所有耗材已全部入库完成。'
            : '入库审批通过，库存已更新；本单仍有未到货明细，可继续登记下一批。';

        return $this->redirectToPurchaseShow($order, $request)->with('success', $msg);
    }

    /**
     * 主管领导退回在途入库申请（stockin_submitted / discrepancy → leader_approved），
     * 清空本批在途数据，耗材管理员回到「登记到货」重新提交。
     */
    public function returnStockIn(Request $request, ConsumablePurchaseOrder $consumablePurchaseOrder): RedirectResponse
    {
        $this->authorizeApprove();
        $order = $consumablePurchaseOrder;

        $data = $request->validate([
            'return_note' => ['required', 'string', 'max:1000'],
        ]);

        try {
            ReturnStockInAction::run($order, (int) Auth::id(), $data['return_note']);
        } catch (InvalidAssetFormTransition|ConsumablePurchaseException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        } catch (Throwable $e) {
            return redirect()->back()->with('error', '退回失败：'.$e->getMessage());
        }

        return $this->redirectToPurchaseShow($order, $request)
            ->with('success', '入库申请已退回，耗材管理员可修改后重新提交。');
    }
}
