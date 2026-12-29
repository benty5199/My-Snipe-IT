<?php

namespace App\Http\Controllers\Consumables;

use App\Actions\ConsumablePurchase\SubmitPurchaseOrderAction;
use App\Enums\ActionType;
use App\Enums\ConsumablePurchaseOrderState;
use App\Exceptions\ConsumablePurchaseException;
use App\Exceptions\InvalidAssetFormTransition;
use App\Http\Controllers\Controller;
use App\Models\Actionlog;
use App\Models\Consumable;
use App\Models\ConsumablePurchaseOrder;
use App\Support\QrCode;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Throwable;

/**
 * 耗材采购申请单（Web）。
 *
 * 耗材管理员（consumables.create）可填写并提交采购申请；
 * 主管领导（consumables.purchase.approve）可审批。两类账号均可查看详情。
 */
class PurchaseController extends Controller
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

    /**
     * 可见范围：申请人本人、耗材管理员、主管领导（超管经 Gate::before 全通）。
     *
     * @throws AuthorizationException
     */
    private function authorizeViewOrder(ConsumablePurchaseOrder $order): void
    {
        if ((int) $order->created_by === (int) Auth::id() || $this->canManage() || $this->canApprove()) {
            return;
        }

        throw new AuthorizationException;
    }

    /**
     * 采购申请页：上半申请表单 + 下半库存预警列表。
     *
     * @throws AuthorizationException
     */
    public function index(): View
    {
        if (! $this->canManage()) {
            throw new AuthorizationException;
        }

        // 库存预警：min_amt > 0 且 剩余库存（qty − 已领用数）< 预警阀值。
        // 先 select 再 withCount，避免 get($columns) 覆盖掉 withCount 注入的 consumables_users_count 列。
        $lowStock = Consumable::query()
            ->select(['consumables.id', 'consumables.name', 'consumables.qty', 'consumables.min_amt', 'consumables.category_id'])
            ->withCount('users as consumables_users_count')
            ->whereNotNull('min_amt')
            ->where('min_amt', '>', 0)
            ->havingRaw('(consumables.qty - consumables_users_count) < consumables.min_amt')
            ->orderBy('consumables.name')
            ->get();
        $lowStock->load('category:id,name');

        // 「最近的采购申请」只展示未完结单据：排除已完成 / 已拒绝终态；
        // 已退回（returned）仍在处理中，需要耗材管理员修改后重提，故仍展示。
        $recentOrders = ConsumablePurchaseOrder::query()
            ->whereNotIn('status', [
                ConsumablePurchaseOrderState::Completed->value,
                ConsumablePurchaseOrderState::Rejected->value,
            ])
            ->with('creator:id,first_name,last_name,username')
            ->orderByDesc('id')
            ->limit(10)
            ->get();

        return view('consumables.purchase.index', [
            'lowStock' => $lowStock,
            'recentOrders' => $recentOrders,
            'canApprove' => $this->canApprove(),
        ]);
    }

    /**
     * 提交采购申请单。
     */
    public function store(Request $request): RedirectResponse
    {
        if (! $this->canManage()) {
            throw new AuthorizationException;
        }

        $data = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.consumable_id' => ['required', 'integer', 'exists:consumables,id'],
            'items.*.requested_qty' => ['required', 'integer', 'min:1', 'max:65535'],
            'applicant_note' => ['nullable', 'string', 'max:1000'],
        ]);

        // 同一耗材合并到一行（防用户重复选取），累加要货量
        $merged = [];
        foreach ($data['items'] as $row) {
            $cid = (int) $row['consumable_id'];
            $merged[$cid] = ($merged[$cid] ?? 0) + (int) $row['requested_qty'];
        }
        $items = [];
        foreach ($merged as $cid => $qty) {
            $items[] = ['consumable_id' => $cid, 'requested_qty' => max(1, $qty)];
        }

        try {
            $order = SubmitPurchaseOrderAction::run(
                $items,
                array_key_exists('applicant_note', $data) ? $data['applicant_note'] : null,
                (int) Auth::id(),
                Auth::user()->company_id ? (int) Auth::user()->company_id : null
            );
        } catch (InvalidAssetFormTransition|ConsumablePurchaseException $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        } catch (Throwable $e) {
            return redirect()->back()->withInput()->with('error', '提交失败：'.$e->getMessage());
        }

        return $this->redirectToPurchaseShow($order, $request)
            ->with('success', '耗材采购申请已提交，单号 '.$order->form_no.'，请等待主管领导审批。');
    }

    /**
     * 采购单详情：基本信息 + 明细 + 入库历史时间线。
     *
     * @throws AuthorizationException
     */
    public function show(ConsumablePurchaseOrder $consumablePurchaseOrder): View
    {
        $order = $consumablePurchaseOrder;
        $this->authorizeViewOrder($order);

        $order->load(['items', 'creator:id,first_name,last_name,username,employee_num', 'leaderSigner:id,first_name,last_name,username', 'receiverSigner:id,first_name,last_name,username']);

        // 入库历史：action_logs 中按单号聚合，每批 = 同一 created_at + created_by
        $logs = Actionlog::query()
            ->with('item')
            ->where('action_type', ActionType::QuantityAdjust->value)
            ->where('item_type', Consumable::class)
            ->where('note', 'like', '%'.$order->form_no.'%')
            ->orderByDesc('created_at')
            ->get();

        $batches = $logs->groupBy(static function (Actionlog $log): string {
            return ($log->created_at?->timestamp ?? 0).'_'.($log->created_by ?? 0);
        })->map(static function ($group): array {
            $first = $group->first();

            return [
                'time' => $first->created_at,
                'approver' => $first->adminuser,
                'rows' => $group,
            ];
        })->values();

        // 主管领导扫码签字：仅当当前用户有审批权、且单据处于待审批时，生成二维码。
        // 用临时签名 URL（24h 有效，携带 approver 参数防篡改），手机扫码免登录打开横版签字页。
        $canLeaderApprove = $this->canApprove() && $order->status === ConsumablePurchaseOrderState::Submitted;
        $mobileSignQr = null;
        if ($canLeaderApprove) {
            $mobileSignUrl = URL::temporarySignedRoute(
                'consumables.purchase.mobile-sign.show',
                now()->addHours(PurchaseMobileSignatureController::EXPIRY_HOURS),
                ['consumablePurchaseOrder' => $order, 'approver' => (int) auth()->id()]
            );
            $mobileSignQr = QrCode::svg($mobileSignUrl);
        }

        // 入库审批扫码签字：仅当主管有审批权、单据处于入库待审批/差异、且在途入库存在差异
        // （本次入库量 != 原始要货量，需签字确认按实际入库）时生成二维码。
        $stockinApprovableStatuses = [ConsumablePurchaseOrderState::StockInSubmitted, ConsumablePurchaseOrderState::Discrepancy];
        $canApproveStockIn = $this->canApprove()
            && in_array($order->status, $stockinApprovableStatuses, true)
            && $order->pendingStockin() !== [];
        $stockinNeedsLeaderSignature = $canApproveStockIn && $order->pendingStockinHasDiscrepancy();
        $stockinLeaderHasFreshSignature = $order->hasFreshStockinLeaderSignature();
        $mobileStockInSignQr = null;
        if ($stockinNeedsLeaderSignature && ! $stockinLeaderHasFreshSignature) {
            $mobileStockInSignUrl = URL::temporarySignedRoute(
                'consumables.purchase.mobile-sign.show',
                now()->addHours(PurchaseMobileSignatureController::EXPIRY_HOURS),
                ['consumablePurchaseOrder' => $order, 'approver' => (int) auth()->id()]
            );
            $mobileStockInSignQr = QrCode::svg($mobileStockInSignUrl);
        }

        // 轮询触发：采购待审批未签，或入库审批差异且尚未新鲜签字。
        // 入库审批场景传 since=本批收货人提交时间，避免误把采购审批旧签字当作已签而死循环刷新。
        $pollLeaderSignature = ($canLeaderApprove && ! $order->leader_signature_data)
            || ($stockinNeedsLeaderSignature && ! $stockinLeaderHasFreshSignature);
        $leaderPollSince = ($stockinNeedsLeaderSignature && $order->pending_receiver_signed_at !== null)
            ? $order->pending_receiver_signed_at->toIso8601String()
            : null;

        return view('consumables.purchase.show', [
            'order' => $order,
            'batches' => $batches,
            'canManage' => $this->canManage(),
            'canApprove' => $this->canApprove(),
            'canLeaderApprove' => $canLeaderApprove,
            'mobileSignQr' => $mobileSignQr,
            'leaderHasMobileSignature' => (bool) $order->leader_signature_data,
            'canApproveStockIn' => $canApproveStockIn,
            'stockinNeedsLeaderSignature' => $stockinNeedsLeaderSignature,
            'stockinLeaderHasFreshSignature' => $stockinLeaderHasFreshSignature,
            'mobileStockInSignQr' => $mobileStockInSignQr,
            'pollLeaderSignature' => $pollLeaderSignature,
            'leaderPollSince' => $leaderPollSince,
        ]);
    }

    /**
     * 退回后的修改表单：只有「已退回」状态的采购单可修改明细后重新提交。
     *
     * @throws AuthorizationException
     */
    public function edit(Request $request, ConsumablePurchaseOrder $consumablePurchaseOrder): View|RedirectResponse
    {
        $order = $consumablePurchaseOrder;
        $this->authorizeViewOrder($order);

        if (! $this->canManage()) {
            throw new AuthorizationException;
        }

        if ($order->status !== ConsumablePurchaseOrderState::Returned) {
            return $this->redirectToPurchaseShow($order, $request)
                ->with('error', '只有被主管退回的采购单才能修改，请等待退回后再操作。');
        }

        $order->load(['items.consumable', 'leaderSigner:id,first_name,last_name']);

        return view('consumables.purchase.edit', ['order' => $order]);
    }

    /**
     * 保存修改后的明细并重新提交（returned → submitted），进入下一轮审批。
     */
    public function update(Request $request, ConsumablePurchaseOrder $consumablePurchaseOrder): RedirectResponse
    {
        $order = $consumablePurchaseOrder;
        if (! $this->canManage()) {
            throw new AuthorizationException;
        }
        $this->authorizeViewOrder($order);

        if ($order->status !== ConsumablePurchaseOrderState::Returned) {
            return $this->redirectToPurchaseShow($order, $request)
                ->with('error', '只有被主管退回的采购单才能重新提交。');
        }

        $data = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.consumable_id' => ['required', 'integer', 'exists:consumables,id'],
            'items.*.requested_qty' => ['required', 'integer', 'min:1', 'max:65535'],
            'applicant_note' => ['nullable', 'string', 'max:1000'],
        ]);

        // 同一耗材合并到一行（防重复选取），累加要货量
        $merged = [];
        foreach ($data['items'] as $row) {
            $cid = (int) $row['consumable_id'];
            $merged[$cid] = ($merged[$cid] ?? 0) + (int) $row['requested_qty'];
        }
        $items = [];
        foreach ($merged as $cid => $qty) {
            $items[] = ['consumable_id' => $cid, 'requested_qty' => max(1, $qty)];
        }

        try {
            DB::transaction(function () use ($order, $items, $data): void {
                $order->assertCanTransitionTo(ConsumablePurchaseOrderState::Submitted);

                $order->items()->delete();
                foreach ($items as $row) {
                    $consumable = Consumable::findOrFail($row['consumable_id']);
                    $order->items()->create([
                        'consumable_id' => $consumable->id,
                        'consumable_name' => $consumable->name,
                        'category_name' => $consumable->category?->name,
                        'requested_qty' => (int) $row['requested_qty'],
                    ]);
                }

                $order->update([
                    'applicant_note' => array_key_exists('applicant_note', $data) ? $data['applicant_note'] : null,
                    'status' => ConsumablePurchaseOrderState::Submitted,
                    'leader_review_note' => null,
                    // 重提为新一轮审批：清空上一轮主管签字，避免跨轮次复用旧签名
                    'leader_signature_data' => null,
                    'leader_signed_by' => null,
                    'leader_signed_at' => null,
                    'submitted_at' => now(),
                ]);
            });
        } catch (InvalidAssetFormTransition|ConsumablePurchaseException $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        } catch (Throwable $e) {
            return redirect()->back()->withInput()->with('error', '重新提交失败：'.$e->getMessage());
        }

        return $this->redirectToPurchaseShow($order, $request)
            ->with('success', '采购单已修改并重新提交，请等待主管领导审批。');
    }
}
