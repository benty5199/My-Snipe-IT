<?php

namespace App\Http\Controllers\Consumables;

use App\Actions\ConsumablePurchase\SubmitStockInAction;
use App\Enums\ConsumablePurchaseOrderState;
use App\Exceptions\ConsumablePurchaseException;
use App\Exceptions\InvalidAssetFormTransition;
use App\Http\Controllers\Controller;
use App\Models\Consumable;
use App\Models\ConsumablePurchaseOrder;
use App\Models\ConsumablePurchaseOrderItem;
use App\Support\QrCode;
use App\Support\SignatureNormalizer;
use App\Support\SignatureValidator;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\URL;
use Throwable;

/**
 * 耗材入库（Web）：耗材管理员分批到货登记 + 主管领导审批入库。
 *
 * 入库列表展示所有未完成的采购单；登记页按行填写本次到货量 + 收货人电子签名。
 */
class StockInController extends Controller
{
    use PurchaseShowRedirect;

    private function canManage(): bool
    {
        return Auth::user()->can('create', Consumable::class);
    }

    private function canApprove(): bool
    {
        return Auth::user()->can('consumables.purchase.approve');
    }

    private function authorizeViewOrder(ConsumablePurchaseOrder $order): void
    {
        if ((int) $order->created_by === (int) Auth::id() || $this->canManage() || $this->canApprove()) {
            return;
        }

        throw new AuthorizationException;
    }

    /**
     * 构造收货人「手机扫码签字」所需的视图数据：
     * 仅当当前用户有入库登记权限且采购单处于可签字状态时生成二维码（24h 有效，携带 receiver 参数防篡改）。
     *
     * @return array{canReceiverSign: bool, mobileReceiverSignQr: ?string, receiverHasMobileSignature: bool}
     */
    private function buildMobileReceiverSignData(ConsumablePurchaseOrder $order): array
    {
        if (! $this->canManage() || ! $order->status->isReceiverSignable()) {
            return ['canReceiverSign' => false, 'mobileReceiverSignQr' => null, 'receiverHasMobileSignature' => false];
        }

        $signUrl = URL::temporarySignedRoute('consumables.purchase.mobile-receiver-sign.show', now()->addHours(24), [
            'consumablePurchaseOrder' => $order,
            'receiver' => (int) Auth::id(),
        ]);

        return [
            'canReceiverSign' => true,
            'mobileReceiverSignQr' => QrCode::svg($signUrl),
            'receiverHasMobileSignature' => (bool) $order->pending_receiver_signature_data,
        ];
    }

    /**
     * 未完成入库记录列表。
     *
     * @throws AuthorizationException
     */
    public function index(): View
    {
        if (! $this->canManage() && ! $this->canApprove()) {
            throw new AuthorizationException;
        }

        $orders = ConsumablePurchaseOrder::query()
            ->withCount(['items as pending_items_count' => function ($q): void {
                $q->where('row_status', ConsumablePurchaseOrderItem::ROW_PENDING);
            }])
            ->unfinished()
            ->with('creator:id,first_name,last_name,username')
            ->with('items')
            ->orderByDesc('updated_at')
            ->paginate(30);

        return view('consumables.stockin.index', [
            'orders' => $orders,
            'canManage' => $this->canManage(),
            'canApprove' => $this->canApprove(),
        ]);
    }

    /**
     * 分批到货登记表单。
     *
     * @throws AuthorizationException
     */
    public function receive(ConsumablePurchaseOrder $consumablePurchaseOrder): View
    {
        $order = $consumablePurchaseOrder;
        $this->authorizeViewOrder($order);
        $order->load(['items', 'receiverPendingSigner']);
        $signData = $this->buildMobileReceiverSignData($order);

        if ($order->status === ConsumablePurchaseOrderState::Submitted) {
            return view('consumables.stockin.receive', array_merge([
                'order' => $order,
                'canManage' => $this->canManage(),
                'canApprove' => $this->canApprove(),
                'blockedReason' => '采购单尚未通过主管领导审批，暂不能登记入库。',
            ], $signData));
        }

        if ($order->status === ConsumablePurchaseOrderState::Returned) {
            return view('consumables.stockin.receive', array_merge([
                'order' => $order,
                'canManage' => $this->canManage(),
                'canApprove' => $this->canApprove(),
                'blockedReason' => '该采购单已被退回，请修改明细后重新提交审批，暂不能登记入库。',
            ], $signData));
        }

        if ($order->status->isTerminal()) {
            return view('consumables.stockin.receive', array_merge([
                'order' => $order,
                'canManage' => $this->canManage(),
                'canApprove' => $this->canApprove(),
                'blockedReason' => $order->status === ConsumablePurchaseOrderState::Completed ? '该采购单已全部入库完成。' : '该采购单已被驳回，不能登记入库。',
            ], $signData));
        }

        return view('consumables.stockin.receive', array_merge([
            'order' => $order,
            'canManage' => $this->canManage(),
            'canApprove' => $this->canApprove(),
            'blockedReason' => null,
        ], $signData));
    }

    /**
     * 提交本次到货登记（耗材管理员，含收货人电子签名）。
     */
    public function submitReceive(Request $request, ConsumablePurchaseOrder $consumablePurchaseOrder): RedirectResponse
    {
        $order = $consumablePurchaseOrder;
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
            return redirect()->back()->withInput()->with('error', '请至少勾选一行并填写本次入库量。');
        }

        // 优先使用本次 web 端签名；未签时若手机扫码已存有效在途签名，则复用（保留手机签字人 / 时间）。
        $signature = SignatureNormalizer::normalize($data['receiver_signature_data'] ?? null);
        $receiverId = (int) Auth::id();
        $signedAt = null;
        if (! SignatureValidator::isValid($signature)) {
            if (SignatureValidator::isValid($order->pending_receiver_signature_data)) {
                $signature = $order->pending_receiver_signature_data;
                $receiverId = (int) ($order->pending_receiver_signed_by ?? Auth::id());
                $signedAt = $order->pending_receiver_signed_at;
            } else {
                return redirect()->back()->withInput()
                    ->with('error', '请先完成收货人电子签名（可在本页签名板签字，或用手机扫码签字）后再提交。');
            }
        }

        try {
            SubmitStockInAction::run($order, $receiverId, $lines, $signature, $signedAt);
        } catch (InvalidAssetFormTransition|ConsumablePurchaseException $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        } catch (Throwable $e) {
            return redirect()->back()->withInput()->with('error', '登记失败：'.$e->getMessage());
        }

        return $this->redirectToPurchaseShow($order, $request)
            ->with('success', '到货登记已提交，请等待主管领导审批入库。');
    }

    /**
     * 收货人扫码签字状态查询：登记页轮询，手机签完后据此自动刷新。
     *
     * @throws AuthorizationException
     */
    public function signatureStatus(ConsumablePurchaseOrder $consumablePurchaseOrder): JsonResponse
    {
        if (! $this->canManage()) {
            throw new AuthorizationException;
        }
        $order = $consumablePurchaseOrder;
        $this->authorizeViewOrder($order);

        return response()->json([
            'status' => $order->status->value,
            'has_signature' => (bool) $order->pending_receiver_signature_data,
            'signed_at' => $order->pending_receiver_signed_at?->toDateTimeString(),
        ]);
    }
}
