<?php

namespace App\Http\Controllers\Api;

use App\Actions\ConsumablePurchase\ApproveStockInAction;
use App\Actions\ConsumablePurchase\LeaderApprovePurchaseOrderAction;
use App\Actions\ConsumablePurchase\LeaderRejectPurchaseOrderAction;
use App\Actions\ConsumablePurchase\LeaderReturnPurchaseOrderAction;
use App\Actions\ConsumablePurchase\ReturnStockInAction;
use App\Actions\ConsumablePurchase\SubmitStockInAction;
use App\Enums\ConsumablePurchaseOrderState;
use App\Exceptions\ConsumablePurchaseException;
use App\Exceptions\InvalidAssetFormTransition;
use App\Helpers\Helper;
use App\Http\Controllers\Controller;
use App\Models\Consumable;
use App\Models\ConsumablePurchaseOrder;
use App\Models\ConsumablePurchaseOrderItem;
use App\Support\SignatureNormalizer;
use App\Support\SignatureValidator;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * 耗材采购入库（App / API）。
 *
 * 复用 Web 端已验证的 Action 层（状态机、差异判定、签字新鲜度、库存回写、退回留痕），
 * 本控制器只负责：鉴权 → 取参 → 调 Action → 异常转 4xx JSON → 成功返回订单摘要。
 * 不重新实现任何业务规则，保证 App 与 Web 行为一致。
 */
class ConsumablePurchaseController extends Controller
{
    /**
     * 耗材管理员（可登记到货 / 提交采购申请）。
     */
    private function canManage(): bool
    {
        return auth()->user()->can('create', Consumable::class);
    }

    /**
     * 主管领导（可审批采购单 / 审批入库）。
     */
    private function canApprove(): bool
    {
        return auth()->user()->can('consumables.purchase.approve');
    }

    /**
     * 可见范围：申请人本人、耗材管理员、主管领导。
     *
     * @throws AuthorizationException
     */
    private function authorizeViewOrder(ConsumablePurchaseOrder $order): void
    {
        if ((int) $order->created_by === (int) auth()->id() || $this->canManage() || $this->canApprove()) {
            return;
        }

        throw new AuthorizationException;
    }

    private function forbidden(): JsonResponse
    {
        return response()->json(
            Helper::formatStandardApiResponse('error', null, trans('general.insufficient_permissions')),
            403,
        );
    }

    private function conflict(string $message): JsonResponse
    {
        return response()->json(Helper::formatStandardApiResponse('error', null, $message), 409);
    }

    /**
     * 耗材采购审批待办总数（App 角标用）：submitted + stockin_submitted + discrepancy。
     */
    public function pendingCount(): JsonResponse
    {
        if (! $this->canApprove()) {
            return $this->forbidden();
        }

        $count = ConsumablePurchaseOrder::query()->awaitingLeader()->count();

        return response()->json(
            Helper::formatStandardApiResponse('success', ['total' => $count], null),
        );
    }

    /**
     * 可登记到货的在途采购单总数（App「耗材入库」入口角标用）。
     *
     * 与列表 scope=stockin 同源：未完结单（submitted / leader_approved /
     * stockin_submitted / discrepancy），可见范围为耗材管理员或主管领导。
     */
    public function stockinCount(): JsonResponse
    {
        if (! $this->canManage() && ! $this->canApprove()) {
            return $this->forbidden();
        }

        $count = ConsumablePurchaseOrder::query()->unfinished()->count();

        return response()->json(
            Helper::formatStandardApiResponse('success', ['total' => $count], null),
        );
    }

    /**
     * 采购单列表。
     *
     * scope=stockin（默认）：未完结、可登记到货的在途单（耗材管理员 / 主管可见）。
     * scope=pending：待主管审批的单（submitted / stockin_submitted / discrepancy），仅主管可见。
     * scope=mine：本人创建的单。
     */
    public function index(Request $request): JsonResponse
    {
        $scope = (string) $request->query('scope', 'stockin');

        $query = ConsumablePurchaseOrder::query()
            ->with('creator:id,first_name,last_name,username')
            ->with('items');

        switch ($scope) {
            case 'pending':
                if (! $this->canApprove()) {
                    return $this->forbidden();
                }
                $query->awaitingLeader();
                break;

            case 'mine':
                $query->where('created_by', (int) auth()->id());
                break;

            case 'stockin':
            default:
                if (! $this->canManage() && ! $this->canApprove()) {
                    return $this->forbidden();
                }
                $query->unfinished();
                break;
        }

        $total = (clone $query)->count();
        $rows = $query->orderByDesc('updated_at')->limit(200)->get()
            ->map(fn (ConsumablePurchaseOrder $order): array => $this->transformOrderSummary($order))
            ->all();

        return response()->json(
            Helper::formatStandardApiResponse('success', ['total' => $total, 'rows' => $rows], null),
        );
    }

    /**
     * 采购单详情：含明细、在途批次（带要货量）、签字状态、退回留痕。
     *
     * @throws AuthorizationException
     */
    public function show(ConsumablePurchaseOrder $consumable_purchase): JsonResponse
    {
        $order = $consumable_purchase;
        $this->authorizeViewOrder($order);
        $order->load(['items', 'creator:id,first_name,last_name,username', 'leaderSigner', 'receiverSigner', 'stockinReturner']);

        return response()->json(
            Helper::formatStandardApiResponse('success', $this->transformOrderDetail($order), null),
        );
    }

    /**
     * 耗材管理员提交本次到货登记（含收货人电子签名）。
     *
     * @throws AuthorizationException
     */
    public function submitStockIn(Request $request, ConsumablePurchaseOrder $consumable_purchase): JsonResponse
    {
        $order = $consumable_purchase;
        if (! $this->canManage()) {
            throw new AuthorizationException;
        }
        $this->authorizeViewOrder($order);

        $data = $request->validate([
            'lines' => ['required', 'array', 'min:1'],
            'lines.*' => ['integer', 'exists:consumable_purchase_order_items,id'],
            'qty' => ['required', 'array'],
            'qty.*' => ['integer', 'min:1', 'max:65535'],
            'receiver_signature_data' => ['nullable', 'string'],
        ]);

        $lines = [];
        foreach ($data['lines'] as $itemId) {
            $itemId = (int) $itemId;
            if (! isset($data['qty'][$itemId])) {
                continue;
            }
            $lines[] = ['item_id' => $itemId, 'qty' => (int) $data['qty'][$itemId]];
        }
        if ($lines === []) {
            return response()->json(
                Helper::formatStandardApiResponse('error', null, '请至少勾选一行并填写本次入库量。'),
                422,
            );
        }

        // 优先使用本次签名；未签时若手机扫码已存有效在途签名，则复用（保留签字人/时间）。
        $signature = SignatureNormalizer::normalize($data['receiver_signature_data'] ?? null);
        $receiverId = (int) auth()->id();
        $signedAt = null;
        if (! SignatureValidator::isValid($signature)) {
            if (SignatureValidator::isValid($order->pending_receiver_signature_data)) {
                $signature = $order->pending_receiver_signature_data;
                $receiverId = (int) ($order->pending_receiver_signed_by ?? auth()->id());
                $signedAt = $order->pending_receiver_signed_at;
            } else {
                return response()->json(
                    Helper::formatStandardApiResponse('error', null, '请先完成收货人电子签名后再提交。'),
                    422,
                );
            }
        }

        try {
            $order->load('items');
            SubmitStockInAction::run($order, $receiverId, $lines, $signature, $signedAt);
        } catch (InvalidAssetFormTransition|ConsumablePurchaseException $e) {
            return $this->conflict($e->getMessage());
        } catch (Throwable $e) {
            return response()->json(Helper::formatStandardApiResponse('error', null, '登记失败：'.$e->getMessage()), 500);
        }

        $order->refresh()->load(['items', 'creator:id,first_name,last_name,username']);

        return response()->json(
            Helper::formatStandardApiResponse('success', $this->transformOrderDetail($order), null),
        );
    }

    /**
     * 收货人在途签字状态查询（到货登记页轮询用）。
     *
     * @throws AuthorizationException
     */
    public function receiverSignatureStatus(ConsumablePurchaseOrder $consumable_purchase): JsonResponse
    {
        $order = $consumable_purchase;
        if (! $this->canManage()) {
            throw new AuthorizationException;
        }
        $this->authorizeViewOrder($order);

        return response()->json([
            'status' => $order->status->value,
            'has_signature' => (bool) $order->pending_receiver_signature_data,
            'signed_at' => $order->pending_receiver_signed_at?->toDateTimeString(),
        ]);
    }

    /**
     * 主管领导审批通过采购单（submitted → leader_approved）。
     *
     * @throws AuthorizationException
     */
    public function leaderApprove(Request $request, ConsumablePurchaseOrder $consumable_purchase): JsonResponse
    {
        $order = $consumable_purchase;
        if (! $this->canApprove()) {
            throw new AuthorizationException;
        }

        $data = $request->validate([
            'leader_signature_data' => ['nullable', 'string'],
            'leader_review_note' => ['nullable', 'string', 'max:1000'],
        ]);

        // 优先使用本次签名；未签时若已存有效采购审批签字，则复用（保留签字人/时间）。
        $signature = SignatureNormalizer::normalize($data['leader_signature_data'] ?? null);
        $signerId = (int) auth()->id();
        $signedAt = null;
        if (! SignatureValidator::isValid($signature)) {
            if ($order->status === ConsumablePurchaseOrderState::Submitted
                && SignatureValidator::isValid($order->leader_signature_data)) {
                $signature = $order->leader_signature_data;
                $signerId = (int) ($order->leader_signed_by ?? auth()->id());
                $signedAt = $order->leader_signed_at;
            } else {
                return response()->json(
                    Helper::formatStandardApiResponse('error', null, '请先完成主管领导电子签名后再审批。'),
                    422,
                );
            }
        }

        try {
            LeaderApprovePurchaseOrderAction::run(
                $order,
                $signerId,
                $signature,
                array_key_exists('leader_review_note', $data) ? $data['leader_review_note'] : null,
                $signedAt,
            );
        } catch (InvalidAssetFormTransition|ConsumablePurchaseException $e) {
            return $this->conflict($e->getMessage());
        } catch (Throwable $e) {
            return response()->json(Helper::formatStandardApiResponse('error', null, '审批失败：'.$e->getMessage()), 500);
        }

        $order->refresh()->load(['items', 'creator:id,first_name,last_name,username']);

        return response()->json(
            Helper::formatStandardApiResponse('success', $this->transformOrderDetail($order), null),
        );
    }

    /**
     * 主管领导退回采购单（submitted → returned），需填退回理由。
     *
     * @throws AuthorizationException
     */
    public function leaderReturn(Request $request, ConsumablePurchaseOrder $consumable_purchase): JsonResponse
    {
        $order = $consumable_purchase;
        if (! $this->canApprove()) {
            throw new AuthorizationException;
        }

        $data = $request->validate([
            'leader_review_note' => ['required', 'string', 'max:1000'],
        ]);

        try {
            LeaderReturnPurchaseOrderAction::run($order, (int) auth()->id(), $data['leader_review_note']);
        } catch (InvalidAssetFormTransition|ConsumablePurchaseException $e) {
            return $this->conflict($e->getMessage());
        } catch (Throwable $e) {
            return response()->json(Helper::formatStandardApiResponse('error', null, '退回失败：'.$e->getMessage()), 500);
        }

        $order->refresh()->load(['items', 'creator:id,first_name,last_name,username']);

        return response()->json(
            Helper::formatStandardApiResponse('success', $this->transformOrderDetail($order), null),
        );
    }

    /**
     * 主管领导驳回采购单（submitted → rejected，终态）。
     *
     * @throws AuthorizationException
     */
    public function leaderReject(Request $request, ConsumablePurchaseOrder $consumable_purchase): JsonResponse
    {
        $order = $consumable_purchase;
        if (! $this->canApprove()) {
            throw new AuthorizationException;
        }

        $data = $request->validate([
            'leader_review_note' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            LeaderRejectPurchaseOrderAction::run(
                $order,
                (int) auth()->id(),
                array_key_exists('leader_review_note', $data) ? $data['leader_review_note'] : null,
            );
        } catch (InvalidAssetFormTransition|ConsumablePurchaseException $e) {
            return $this->conflict($e->getMessage());
        } catch (Throwable $e) {
            return response()->json(Helper::formatStandardApiResponse('error', null, '驳回失败：'.$e->getMessage()), 500);
        }

        $order->refresh()->load(['items', 'creator:id,first_name,last_name,username']);

        return response()->json(
            Helper::formatStandardApiResponse('success', $this->transformOrderDetail($order), null),
        );
    }

    /**
     * 主管签字状态查询（审批页轮询用）。
     *
     * 入库审批场景传 since=<本批收货人提交时间>：仅当主管签字时间严格晚于该时间
     * 才算「本批新鲜已签」，避免误把采购审批阶段的旧签字当成已签。
     *
     * @throws AuthorizationException
     */
    public function leaderSignatureStatus(Request $request, ConsumablePurchaseOrder $consumable_purchase): JsonResponse
    {
        $order = $consumable_purchase;
        if (! $this->canApprove()) {
            throw new AuthorizationException;
        }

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
     * 主管领导审批入库申请。
     *
     * accept_actual=1 时，差异行按实际到货量完结；accept_actual=0 且存在差异时，
     * 转「差异待确认」由耗材管理员改量重签。差异需主管签字确认，无差异则免签。
     *
     * @throws AuthorizationException
     */
    public function approveStockIn(Request $request, ConsumablePurchaseOrder $consumable_purchase): JsonResponse
    {
        $order = $consumable_purchase;
        if (! $this->canApprove()) {
            throw new AuthorizationException;
        }

        $data = $request->validate([
            'leader_signature_data' => ['nullable', 'string'],
            'accept_actual' => ['nullable', 'boolean'],
        ]);

        $order->load('items');
        $needsSignature = $order->pendingStockinHasDiscrepancy();

        $signature = SignatureNormalizer::normalize($data['leader_signature_data'] ?? null);
        $signerId = (int) auth()->id();
        $signedAt = null;
        if (! SignatureValidator::isValid($signature)) {
            if ($needsSignature && $order->hasFreshStockinLeaderSignature()) {
                // 差异场景复用手机扫码已存的「本批新鲜签字」（保留签字人/时间）。
                $signature = $order->leader_signature_data;
                $signerId = (int) ($order->leader_signed_by ?? auth()->id());
                $signedAt = $order->leader_signed_at;
            } elseif ($needsSignature) {
                return response()->json(
                    Helper::formatStandardApiResponse('error', null, '本次入库量与要货量不一致，请先完成主管领导电子签名后再确认入库。'),
                    422,
                );
            } else {
                // 无差异：免主管签字，签名留空（action 不覆盖采购审批阶段的签字）。
                $signature = null;
            }
        }

        try {
            $updated = ApproveStockInAction::run(
                $order,
                $signerId,
                $signature,
                (bool) ($data['accept_actual'] ?? false),
                $signedAt,
            );
        } catch (InvalidAssetFormTransition|ConsumablePurchaseException $e) {
            return $this->conflict($e->getMessage());
        } catch (Throwable $e) {
            return response()->json(Helper::formatStandardApiResponse('error', null, '审批失败：'.$e->getMessage()), 500);
        }

        $updated->load(['items', 'creator:id,first_name,last_name,username']);

        return response()->json(
            Helper::formatStandardApiResponse('success', $this->transformOrderDetail($updated), null),
        );
    }

    /**
     * 主管领导退回在途入库申请（stockin_submitted / discrepancy → leader_approved），
     * 清空本批在途数据，耗材管理员回到「登记到货」重新提交。
     *
     * @throws AuthorizationException
     */
    public function returnStockIn(Request $request, ConsumablePurchaseOrder $consumable_purchase): JsonResponse
    {
        $order = $consumable_purchase;
        if (! $this->canApprove()) {
            throw new AuthorizationException;
        }

        $data = $request->validate([
            'return_note' => ['required', 'string', 'max:1000'],
        ]);

        try {
            ReturnStockInAction::run($order, (int) auth()->id(), $data['return_note']);
        } catch (InvalidAssetFormTransition|ConsumablePurchaseException $e) {
            return $this->conflict($e->getMessage());
        } catch (Throwable $e) {
            return response()->json(Helper::formatStandardApiResponse('error', null, '退回失败：'.$e->getMessage()), 500);
        }

        $order->refresh()->load(['items', 'creator:id,first_name,last_name,username']);

        return response()->json(
            Helper::formatStandardApiResponse('success', $this->transformOrderDetail($order), null),
        );
    }

    /**
     * 列表摘要：卡片展示用，不含大字段（签名数据）。
     *
     * @return array<string, mixed>
     */
    private function transformOrderSummary(ConsumablePurchaseOrder $order): array
    {
        return [
            'id' => (int) $order->id,
            'form_no' => $order->form_no,
            'status' => $order->status->value,
            'status_label' => $this->statusLabel($order->status),
            'creator_id' => (int) $order->created_by,
            'creator_name' => optional($order->creator)->last_name.optional($order->creator)->first_name,
            'applicant_note' => $order->applicant_note,
            'total_requested_qty' => $order->totalRequestedQty(),
            'total_stocked_qty' => $order->totalStockedQty(),
            'pending_items_count' => $order->items->where('row_status', ConsumablePurchaseOrderItem::ROW_PENDING)->count(),
            'has_pending_stockin' => $order->pendingStockin() !== [],
            'has_stockin_return' => (bool) $order->stockin_returned_at,
            'stockin_return_note' => $order->stockin_return_note,
            'submitted_at' => $order->submitted_at?->toDateTimeString(),
            'updated_at' => $order->updated_at?->toDateTimeString(),
        ];
    }

    /**
     * 详情：含明细行、在途批次（带要货量）、签字状态、退回留痕。
     *
     * @return array<string, mixed>
     */
    private function transformOrderDetail(ConsumablePurchaseOrder $order): array
    {
        $summary = $this->transformOrderSummary($order);

        return array_merge($summary, [
            'items' => $order->items->map(fn (ConsumablePurchaseOrderItem $item): array => [
                'id' => (int) $item->id,
                'consumable_id' => (int) $item->consumable_id,
                // 名称取建单时的快照字段 consumable_name（模型无 name 属性，$item->name 恒为 null）。
                'name' => $item->consumable_name,
                'requested_qty' => (int) $item->requested_qty,
                'stocked_qty' => (int) $item->stocked_qty,
                'remaining_qty' => $item->remainingQty(),
                'row_status' => $item->row_status,
                'is_completed' => $item->isCompleted(),
            ])->all(),
            'pending_stockin' => $order->pendingStockinWithRequestedQty(),
            'pending_stockin_has_discrepancy' => $order->pendingStockinHasDiscrepancy(),
            'has_fresh_stockin_leader_signature' => $order->hasFreshStockinLeaderSignature(),
            // 签字展示数据（仅返回图片 data，供 App 回显已签卡片）。
            'leader_signature_data' => $order->leader_signature_data,
            'leader_signed_at' => $order->leader_signed_at?->toDateTimeString(),
            'leader_signed_by' => $order->leader_signed_by,
            'pending_receiver_signature_data' => $order->pending_receiver_signature_data,
            'pending_receiver_signed_at' => $order->pending_receiver_signed_at?->toDateTimeString(),
            'pending_receiver_signed_by' => $order->pending_receiver_signed_by,
            // 退回留痕。
            'stockin_return_note' => $order->stockin_return_note,
            'stockin_returned_at' => $order->stockin_returned_at?->toDateTimeString(),
            'stockin_returned_by' => $order->stockin_returned_by,
            'leader_review_note' => $order->leader_review_note,
        ]);
    }

    private function statusLabel(ConsumablePurchaseOrderState $status): string
    {
        return match ($status) {
            ConsumablePurchaseOrderState::Submitted => '待审批',
            ConsumablePurchaseOrderState::LeaderApproved => '已审批（待入库）',
            ConsumablePurchaseOrderState::StockInSubmitted => '入库待审批',
            ConsumablePurchaseOrderState::Discrepancy => '差异待确认',
            ConsumablePurchaseOrderState::Completed => '已完成',
            ConsumablePurchaseOrderState::Rejected => '已驳回',
            ConsumablePurchaseOrderState::Returned => '已退回（待修改）',
        };
    }
}
