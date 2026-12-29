<?php

namespace App\Http\Controllers\Approvals;

use App\Actions\AssetRequestForm\ApproveAssetRequestFormAction;
use App\Actions\AssetRequestForm\AssignAssetRequestFormAction;
use App\Actions\AssetRequestForm\RejectAssetRequestFormAction;
use App\Actions\AssetRequestForm\ReturnAssetRequestFormAction;
use App\Actions\AssetRequestForm\ViewAssetRequestFormAction;
use App\Actions\AssetReturnForm\ApproveAssetReturnFormAction;
use App\Actions\AssetReturnForm\RejectAssetReturnFormAction;
use App\Actions\AssetReturnForm\ReturnAssetReturnFormAction;
use App\Actions\AssetReturnForm\ViewAssetReturnFormAction;
use App\Actions\AssetStockInForm\ApproveAssetStockInFormAction;
use App\Actions\AssetStockInForm\RejectAssetStockInFormAction;
use App\Actions\AssetStockInForm\ReturnAssetStockInFormAction;
use App\Actions\AssetStockInForm\ViewAssetStockInFormAction;
use App\Actions\ConsumableRequestForm\ApproveConsumableRequestFormAction;
use App\Actions\ConsumableRequestForm\AssignConsumableRequestFormAction;
use App\Actions\ConsumableRequestForm\RejectConsumableRequestFormAction;
use App\Actions\ConsumableRequestForm\ReturnConsumableRequestFormAction;
use App\Actions\ConsumableRequestForm\ViewConsumableRequestFormAction;
use App\Enums\AssetRequestFormState;
use App\Enums\AssetReturnFormState;
use App\Enums\AssetStockInFormState;
use App\Enums\ConsumablePurchaseOrderState;
use App\Enums\ConsumableRequestFormState;
use App\Exceptions\InvalidAssetFormTransition;
use App\Http\Controllers\Assets\AssetRequestFormMobileSignatureController;
use App\Http\Controllers\Assets\AssetReturnFormMobileSignatureController;
use App\Http\Controllers\Consumables\ConsumableRequestMobileSignatureController;
use App\Http\Controllers\Controller;
use App\Models\Accessory;
use App\Models\Asset;
use App\Models\AssetRequestForm;
use App\Models\AssetReturnForm;
use App\Models\AssetStockInForm;
use App\Models\Company;
use App\Models\Component;
use App\Models\Consumable;
use App\Models\ConsumablePurchaseOrder;
use App\Models\ConsumableRequestForm;
use App\Support\QrCode;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use InvalidArgumentException;

/**
 * 审批中心（Web）。
 *
 * 一级入口「审批」，二级按资产、配件、耗材、组件分类。
 * 已实现资产类（领用申请单 + 退还单）与耗材申请单的查看/分配/通过/退回/拒绝；
 * 配件、组件先做占位页，待各自表单定义后接入。
 *
 * 权限：按模块分开，资产复用 assets.create，其余复用各自 create 权限。
 */
class ApprovalController extends Controller
{
    /**
     * 审批首页：默认进入资产审批。
     */
    public function index(): RedirectResponse
    {
        return redirect()->route('approvals.assets');
    }

    /**
     * 资产审批：领用申请单、退还单与入库单待办。
     */
    public function assets(): View
    {
        $this->ensureCanApprove(Asset::class);

        $requests = AssetRequestForm::query()
            ->whereIn('status', [
                AssetRequestFormState::Submitted->value,
                AssetRequestFormState::Viewed->value,
                AssetRequestFormState::Assigned->value,
                AssetRequestFormState::Signed->value,
                AssetRequestFormState::Returned->value,
            ])
            ->with(['user', 'requestedCategory', 'requestedModel'])
            ->orderBy('created_at')
            ->get();

        $returns = AssetReturnForm::query()
            ->whereIn('status', [
                AssetReturnFormState::Submitted->value,
                AssetReturnFormState::Viewed->value,
            ])
            ->with(['user', 'asset'])
            ->orderBy('created_at')
            ->get();

        // 入库单并入资产审批，不再单设二级目录
        $stockIns = Company::scopeCompanyables(AssetStockInForm::query())
            ->whereIn('status', [
                AssetStockInFormState::Submitted->value,
                AssetStockInFormState::Viewed->value,
            ])
            ->with(['creator'])
            ->orderBy('created_at')
            ->get();

        $handledStockIns = Company::scopeCompanyables(AssetStockInForm::query())
            ->whereIn('status', [
                AssetStockInFormState::Approved->value,
                AssetStockInFormState::Rejected->value,
                AssetStockInFormState::Returned->value,
            ])
            ->with(['creator', 'reviewer'])
            ->orderByDesc('reviewed_at')
            ->limit(20)
            ->get();

        // 待分配申请单的可选资产：同分类且未签出
        $assignable = [];

        foreach ($requests as $form) {
            if ($form->status !== AssetRequestFormState::Viewed || ! $form->requested_category_id) {
                continue;
            }

            $assignable[$form->id] = Asset::query()
                ->whereNull('assigned_to')
                ->whereNull('assigned_type')
                ->whereHas('status', fn ($query) => $query->where('deployable', 1))
                ->whereHas('model', fn ($query) => $query->where('category_id', $form->requested_category_id))
                ->with('model:id,name')
                ->orderBy('asset_tag')
                ->limit(100)
                ->get(['id', 'asset_tag', 'serial', 'model_id']);
        }

        return view('approvals.assets', compact('requests', 'returns', 'assignable', 'stockIns', 'handledStockIns'));
    }

    public function accessories(): View
    {
        $this->ensureCanApprove(Accessory::class);

        return $this->placeholder('配件');
    }

    /**
     * 耗材审批：耗材领用申请单 + 耗材采购申请单的待办与最近处理记录。
     *
     * 准入放宽：拥有耗材领用审批权限（consumables.create）或耗材采购审批权限
     * （consumables.purchase.approve）任一即可进入本页，对应区块按权限展示。
     */
    public function consumables(): View
    {
        $canRequestApprove = auth()->user()->can('create', Consumable::class);
        $canPurchaseApprove = auth()->user()->can('consumables.purchase.approve');
        if (! $canRequestApprove && ! $canPurchaseApprove) {
            abort(403);
        }

        // 领用申请单：待处理 / 最近处理
        $pending = collect();
        $handled = collect();
        if ($canRequestApprove) {
            // 待处理：已提交 / 已查看 / 已分配 / 已签字
            $pending = Company::scopeCompanyables(ConsumableRequestForm::query())
                ->whereIn('status', [
                    ConsumableRequestFormState::Submitted->value,
                    ConsumableRequestFormState::Viewed->value,
                    ConsumableRequestFormState::Assigned->value,
                    ConsumableRequestFormState::Signed->value,
                    ConsumableRequestFormState::Returned->value,
                ])
                ->with(['user', 'requestedCategory'])
                ->orderBy('created_at')
                ->get();

            // 最近处理：已发放 / 已拒绝；退回修改中的单据仍在待处理列表，可拒绝关闭。
            $handled = Company::scopeCompanyables(ConsumableRequestForm::query())
                ->whereIn('status', [
                    ConsumableRequestFormState::Approved->value,
                    ConsumableRequestFormState::Rejected->value,
                ])
                ->with(['user', 'requestedCategory', 'reviewer'])
                ->orderByDesc('reviewed_at')
                ->orderByDesc('created_at')
                ->limit(50)
                ->get();
        }

        // 耗材采购申请单：待主管领导审批（已提交 / 入库申请待审批 / 入库差异待确认）
        $purchasePending = Company::scopeCompanyables(ConsumablePurchaseOrder::query())
            ->whereIn('status', [
                ConsumablePurchaseOrderState::Submitted->value,
                ConsumablePurchaseOrderState::StockInSubmitted->value,
                ConsumablePurchaseOrderState::Discrepancy->value,
            ])
            ->with('creator:id,first_name,last_name,username')
            ->orderByDesc('created_at')
            ->limit(20)
            ->get();

        // 最近处理：主管领导已经手的采购单。
        //   - 终态：已完成 / 已驳回 / 已退回（采购阶段退回）；
        //   - 进行中：已审批（待入库）leader_approved——含部分入库后等待下一批、
        //     以及入库申请被退回后待管理员重提（stockin_returned_at 非空）。
        // 这样主管审批过的在途单不会从视野消失，直到全部完结或进入终态。
        // 待主管立即处理的 submitted / stockin_submitted / discrepancy 在上方「待处理」。
        $purchaseHandled = Company::scopeCompanyables(ConsumablePurchaseOrder::query())
            ->whereIn('status', [
                ConsumablePurchaseOrderState::Completed->value,
                ConsumablePurchaseOrderState::Rejected->value,
                ConsumablePurchaseOrderState::Returned->value,
                ConsumablePurchaseOrderState::LeaderApproved->value,
            ])
            ->with('creator:id,first_name,last_name,username')
            ->orderByDesc('updated_at')
            ->limit(10)
            ->get();

        return view('approvals.consumables', compact(
            'pending',
            'handled',
            'canRequestApprove',
            'canPurchaseApprove',
            'purchasePending',
            'purchaseHandled'
        ));
    }

    public function components(): View
    {
        $this->ensureCanApprove(Component::class);

        return $this->placeholder('组件');
    }

    /**
     * 领用申请单审批动作：view / assign / approve / return / reject。
     */
    public function requestFormAction(Request $request, AssetRequestForm $asset_request_form, string $action): RedirectResponse
    {
        $this->ensureCanApprove(Asset::class);

        if (! Company::isCurrentUserHasAccess($asset_request_form)) {
            return back()->with('error', '无权操作该申请单。');
        }

        $reviewer = auth()->user();

        try {
            switch ($action) {
                case 'view':
                    ViewAssetRequestFormAction::run($asset_request_form, $reviewer);
                    break;

                case 'assign':
                    $asset = Asset::query()->find((int) $request->input('asset_id'));
                    if (! $asset) {
                        return back()->with('error', '请选择要分配的资产。');
                    }
                    AssignAssetRequestFormAction::run($asset_request_form, $asset, $reviewer);
                    break;

                case 'approve':
                    ApproveAssetRequestFormAction::run($asset_request_form, $reviewer);
                    break;

                case 'return':
                    ReturnAssetRequestFormAction::run($asset_request_form, $reviewer, (string) $request->input('review_note', ''));
                    break;

                case 'reject':
                    RejectAssetRequestFormAction::run($asset_request_form, $reviewer, (string) $request->input('review_note', ''));
                    break;

                default:
                    return back()->with('error', '未知操作。');
            }
        } catch (InvalidAssetFormTransition|InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return $this->redirectToDetail('approvals.request-forms.show', ['asset_request_form' => $asset_request_form], $request, '申请单操作已完成。');
    }

    /**
     * 申请单详情页（审批用）：展示表单整体状态与电子签名，并提供审批动作。
     *
     * 打开即视为「已查看」（与 App 端一致），状态已推进时忽略并展示最新内容。
     */
    public function showRequestForm(AssetRequestForm $asset_request_form): View
    {
        $user = auth()->user();
        $isOwner = (int) $asset_request_form->user_id === (int) $user->id;
        $isApprover = $user->can('create', Asset::class);

        // 申请人本人可查看自己的记录（只读），审批人可执行动作
        if (! $isOwner && ! $isApprover) {
            abort(403);
        }

        if (! Company::isCurrentUserHasAccess($asset_request_form)) {
            abort(403);
        }

        if ($isApprover && $asset_request_form->status === AssetRequestFormState::Submitted) {
            try {
                ViewAssetRequestFormAction::run($asset_request_form, $user);
                $asset_request_form->refresh();
            } catch (InvalidAssetFormTransition) {
                $asset_request_form->refresh();
            }
        }

        $assignable = collect();

        if ($isApprover && $asset_request_form->status === AssetRequestFormState::Viewed && $asset_request_form->requested_category_id) {
            $assignable = Asset::query()
                ->whereNull('assigned_to')
                ->whereNull('assigned_type')
                ->whereHas('status', fn ($query) => $query->where('deployable', 1))
                ->whereHas('model', fn ($query) => $query->where('category_id', $asset_request_form->requested_category_id))
                ->with('model:id,name')
                ->orderBy('asset_tag')
                ->limit(200)
                ->get(['id', 'asset_tag', 'serial', 'model_id']);
        }

        $asset_request_form->load('reviewerSigner:id,first_name,last_name,username');

        // 管理员扫码签字：仅审批人 + 待终审（signed）状态展示二维码；签完回写后通过按钮可用。
        $canReviewerApprove = $isApprover && $asset_request_form->status === AssetRequestFormState::Signed;
        $reviewerMobileSignQr = null;
        $reviewerSignPollUrl = null;
        $reviewerSigningExpiry = null;
        if ($canReviewerApprove) {
            $expiry = now()->addHours(AssetRequestFormMobileSignatureController::EXPIRY_HOURS);
            $params = ['asset_request_form' => $asset_request_form, 'approver' => $user->id];
            $signShowUrl = URL::temporarySignedRoute('assets.request.mobile-sign.show', $expiry, $params);
            $reviewerMobileSignQr = $this->responsiveQrSvg($signShowUrl);
            $reviewerSignPollUrl = URL::temporarySignedRoute('assets.request.mobile-sign.status', $expiry, $params);
            $reviewerSigningExpiry = $expiry;
        }
        $reviewerHasSignature = $asset_request_form->hasReviewerSignature();

        return view('approvals.request-form', [
            'form' => $asset_request_form,
            'assignable' => $assignable,
            'isApprover' => $isApprover,
            'canReviewerApprove' => $canReviewerApprove,
            'reviewerMobileSignQr' => $reviewerMobileSignQr,
            'reviewerHasSignature' => $reviewerHasSignature,
            'reviewerSignPollUrl' => $reviewerSignPollUrl,
            'reviewerSigningExpiry' => $reviewerSigningExpiry,
            'reviewerSignPolling' => $canReviewerApprove && ! $reviewerHasSignature,
        ]);
    }

    /**
     * 生成宽度自适应的二维码 SVG（内联 max-width/height）。
     *
     * 放在控制器而非 Blade 的 @php 块里：Blade 中嵌套 @php 会干扰
     * Livewire 的编译注入，导致编译产物出现未配对的 endif。
     */
    private function responsiveQrSvg(string $url): string
    {
        return preg_replace(
            '/<svg\b/i',
            '<svg style="max-width:100%;height:auto;display:block;"',
            QrCode::svg($url),
            1,
        );
    }

    /**
     * 退还单详情页（审批用）：展示表单整体状态与电子签名，并提供审批动作。
     */
    public function showReturnForm(AssetReturnForm $asset_return_form): View
    {
        $user = auth()->user();
        $isOwner = (int) $asset_return_form->user_id === (int) $user->id
            || (int) $asset_return_form->created_by === (int) $user->id;
        $isApprover = $user->can('create', Asset::class);

        if (! $isOwner && ! $isApprover) {
            abort(403);
        }

        if (! Company::isCurrentUserHasAccess($asset_return_form)) {
            abort(403);
        }

        if ($isApprover && $asset_return_form->status === AssetReturnFormState::Submitted) {
            try {
                ViewAssetReturnFormAction::run($asset_return_form, $user);
                $asset_return_form->refresh();
            } catch (InvalidAssetFormTransition) {
                $asset_return_form->refresh();
            }
        }

        $asset_return_form->load('reviewerSigner:id,first_name,last_name,username');

        // 退还单无独立「已签字」状态，终审环节即「已查看（待核准）」：仅审批人 + viewed 展示二维码。
        $canReviewerApprove = $isApprover && $asset_return_form->status === AssetReturnFormState::Viewed;
        $reviewerMobileSignQr = null;
        $reviewerSignPollUrl = null;
        $reviewerSigningExpiry = null;
        if ($canReviewerApprove) {
            $expiry = now()->addHours(AssetReturnFormMobileSignatureController::EXPIRY_HOURS);
            $params = ['asset_return_form' => $asset_return_form, 'approver' => $user->id];
            $signShowUrl = URL::temporarySignedRoute('assets.return.mobile-sign.show', $expiry, $params);
            $reviewerMobileSignQr = $this->responsiveQrSvg($signShowUrl);
            $reviewerSignPollUrl = URL::temporarySignedRoute('assets.return.mobile-sign.status', $expiry, $params);
            $reviewerSigningExpiry = $expiry;
        }
        $reviewerHasSignature = $asset_return_form->hasReviewerSignature();

        return view('approvals.return-form', [
            'form' => $asset_return_form,
            'isApprover' => $isApprover,
            'canReviewerApprove' => $canReviewerApprove,
            'reviewerMobileSignQr' => $reviewerMobileSignQr,
            'reviewerHasSignature' => $reviewerHasSignature,
            'reviewerSignPollUrl' => $reviewerSignPollUrl,
            'reviewerSigningExpiry' => $reviewerSigningExpiry,
            'reviewerSignPolling' => $canReviewerApprove && ! $reviewerHasSignature,
        ]);
    }

    /**
     * 退还单审批动作：view / approve / return / reject。
     *
     * approve 会在同一事务内自动回收资产（checkin）。
     */
    public function returnFormAction(Request $request, AssetReturnForm $asset_return_form, string $action): RedirectResponse
    {
        $this->ensureCanApprove(Asset::class);

        if (! Company::isCurrentUserHasAccess($asset_return_form)) {
            return back()->with('error', '无权操作该退还单。');
        }

        $reviewer = auth()->user();

        try {
            switch ($action) {
                case 'view':
                    ViewAssetReturnFormAction::run($asset_return_form, $reviewer);
                    break;

                case 'approve':
                    ApproveAssetReturnFormAction::run($asset_return_form, $reviewer);
                    break;

                case 'return':
                    ReturnAssetReturnFormAction::run($asset_return_form, $reviewer, (string) $request->input('review_note', ''));
                    break;

                case 'reject':
                    RejectAssetReturnFormAction::run($asset_return_form, $reviewer, (string) $request->input('review_note', ''));
                    break;

                default:
                    return back()->with('error', '未知操作。');
            }
        } catch (InvalidAssetFormTransition|InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return $this->redirectToDetail('approvals.return-forms.show', ['asset_return_form' => $asset_return_form], $request, '退还单操作已完成。');
    }

    /**
     * 耗材申请单详情页（审批用）：展示申请信息、分配信息与电子签名，并提供审批动作。
     *
     * 审批人首次打开「已提交」的申请单时自动推进为「已查看」（与 App 端一致）。
     */
    public function showConsumableRequestForm(ConsumableRequestForm $consumable_request_form): View
    {
        $user = auth()->user();
        $isOwner = (int) $consumable_request_form->user_id === (int) $user->id;
        $isApprover = $user->can('create', Consumable::class);

        // 申请人本人可查看自己的记录（只读），审批人可执行动作
        if (! $isOwner && ! $isApprover) {
            abort(403);
        }

        if (! Company::isCurrentUserHasAccess($consumable_request_form)) {
            abort(403);
        }

        if ($isApprover && $consumable_request_form->status === ConsumableRequestFormState::Submitted) {
            try {
                ViewConsumableRequestFormAction::run($consumable_request_form, $user);
            } catch (InvalidAssetFormTransition) {
                // 状态已被他人推进，忽略并展示最新内容
            }
        }

        $consumable_request_form->refresh();
        $consumable_request_form->load(['user', 'requestedCategory', 'assignedConsumable', 'reviewer', 'reviewerSigner:id,first_name,last_name,username']);

        // 分配耗材型号下拉：仅取申请耗材类型（requested_category_id）下的耗材（consumables.name）
        $consumables = collect();

        if ($isApprover && $consumable_request_form->requested_category_id) {
            $consumables = Consumable::query()
                ->where('category_id', $consumable_request_form->requested_category_id)
                ->orderBy('name')
                ->limit(1000)
                ->get(['id', 'name']);
        }

        // 管理员扫码签字：仅审批人 + 待终审（signed）状态展示二维码；签完回写后通过按钮可用。
        $canReviewerApprove = $isApprover && $consumable_request_form->status === ConsumableRequestFormState::Signed;
        $reviewerMobileSignQr = null;
        $reviewerSignPollUrl = null;
        if ($canReviewerApprove) {
            $expiry = now()->addHours(ConsumableRequestMobileSignatureController::EXPIRY_HOURS);
            $params = ['consumable_request_form' => $consumable_request_form, 'approver' => $user->id];
            $signShowUrl = URL::temporarySignedRoute('consumables.request.mobile-sign.show', $expiry, $params);
            $reviewerMobileSignQr = QrCode::svg($signShowUrl);
            $reviewerSignPollUrl = URL::temporarySignedRoute('consumables.request.mobile-sign.status', $expiry, $params);
        }

        return view('approvals.consumable-request-form-detail', [
            'form' => $consumable_request_form,
            'consumables' => $consumables,
            'isApprover' => $isApprover,
            'canReviewerApprove' => $canReviewerApprove,
            'reviewerMobileSignQr' => $reviewerMobileSignQr,
            'reviewerHasSignature' => $consumable_request_form->hasReviewerSignature(),
            'reviewerSignPollUrl' => $reviewerSignPollUrl,
            'reviewerSignPolling' => $canReviewerApprove && ! $consumable_request_form->hasReviewerSignature(),
        ]);
    }

    /**
     * 耗材申请单审批动作：view / assign / approve / return / reject。
     */
    public function consumableRequestFormAction(Request $request, ConsumableRequestForm $consumable_request_form, string $action): RedirectResponse
    {
        $this->ensureCanApprove(Consumable::class);

        if (! Company::isCurrentUserHasAccess($consumable_request_form)) {
            return back()->with('error', '无权操作该申请单。');
        }

        $reviewer = auth()->user();

        try {
            switch ($action) {
                case 'view':
                    ViewConsumableRequestFormAction::run($consumable_request_form, $reviewer);
                    $message = '申请单已标记为已查看。';
                    break;

                case 'assign':
                    $request->validate([
                        'assigned_consumable_id' => ['required', 'integer', 'exists:consumables,id'],
                        'assigned_quantity' => ['required', 'integer', 'min:1'],
                        'extra_note' => ['nullable', 'string', 'max:2000'],
                    ]);

                    $consumable = Consumable::query()->find((int) $request->input('assigned_consumable_id'));

                    if (! $consumable) {
                        return back()->with('error', '请选择要分配的耗材型号。');
                    }

                    $extraNote = $request->filled('extra_note') ? (string) $request->input('extra_note') : null;

                    AssignConsumableRequestFormAction::run(
                        $consumable_request_form,
                        $consumable,
                        (int) $request->input('assigned_quantity'),
                        $extraNote,
                        $reviewer,
                    );
                    $message = '分配信息已保存。';
                    break;

                case 'approve':
                    ApproveConsumableRequestFormAction::run($consumable_request_form, $reviewer);
                    $message = '申请单已通过。';
                    break;

                case 'return':
                    $request->validate([
                        'review_note' => ['required', 'string', 'max:2000'],
                    ]);
                    ReturnConsumableRequestFormAction::run($consumable_request_form, $reviewer, (string) $request->input('review_note'));
                    $message = '申请单已退回。';
                    break;

                case 'reject':
                    $request->validate([
                        'review_note' => ['required', 'string', 'max:2000'],
                    ]);
                    RejectConsumableRequestFormAction::run($consumable_request_form, $reviewer, (string) $request->input('review_note'));
                    $message = '申请单已拒绝。';
                    break;

                default:
                    return back()->with('error', '未知操作。');
            }
        } catch (InvalidAssetFormTransition|InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return $this->redirectToDetail('approvals.consumable-request-forms.show', ['consumable_request_form' => $consumable_request_form], $request, $message);
    }

    /**
     * 资产入库单审批详情：打开即视为「已查看」（提交人本人打开不推进状态）。
     */
    public function showStockIn(AssetStockInForm $asset_stock_in_form): View
    {
        $this->ensureCanApprove(Asset::class);

        $user = auth()->user();

        if (! Company::isCurrentUserHasAccess($asset_stock_in_form)) {
            abort(403);
        }

        $isOwner = $asset_stock_in_form->isCreatedBy($user);

        if (! $isOwner && $asset_stock_in_form->status === AssetStockInFormState::Submitted) {
            try {
                ViewAssetStockInFormAction::run($asset_stock_in_form, $user);
            } catch (InvalidAssetFormTransition) {
                // 状态已被他人推进，忽略并展示最新内容
            }
        }

        $asset_stock_in_form->refresh();
        $asset_stock_in_form->load(['items.asset', 'creator', 'reviewer']);

        return view('assets.stockin.show', [
            'form' => $asset_stock_in_form,
            'isOwner' => $isOwner,
            'isApprover' => ! $isOwner,
        ]);
    }

    /**
     * 资产入库审批动作：view / approve / return / reject。
     *
     * 审批人不得审批自己提交的入库单，避免自审自过。
     */
    public function stockInAction(Request $request, AssetStockInForm $asset_stock_in_form, string $action): RedirectResponse
    {
        $this->ensureCanApprove(Asset::class);

        $reviewer = auth()->user();

        if (! Company::isCurrentUserHasAccess($asset_stock_in_form)) {
            return back()->with('error', '无权操作该入库单。');
        }

        if ($asset_stock_in_form->isCreatedBy($reviewer)) {
            return back()->with('error', '不能审批自己提交的入库申请。');
        }

        try {
            switch ($action) {
                case 'view':
                    ViewAssetStockInFormAction::run($asset_stock_in_form, $reviewer);
                    $message = '入库单已标记为已查看。';
                    break;

                case 'approve':
                    $request->validate(['review_note' => ['nullable', 'string', 'max:2000']]);
                    ApproveAssetStockInFormAction::run($asset_stock_in_form, $reviewer, (string) $request->input('review_note', ''));
                    $message = '入库单已通过，资产已生成。';
                    break;

                case 'return':
                    $request->validate(['review_note' => ['required', 'string', 'max:2000']]);
                    ReturnAssetStockInFormAction::run($asset_stock_in_form, $reviewer, (string) $request->input('review_note'));
                    $message = '入库单已退回。';
                    break;

                case 'reject':
                    $request->validate(['review_note' => ['required', 'string', 'max:2000']]);
                    RejectAssetStockInFormAction::run($asset_stock_in_form, $reviewer, (string) $request->input('review_note'));
                    $message = '入库单已拒绝。';
                    break;

                default:
                    return back()->with('error', '未知操作。');
            }
        } catch (InvalidAssetFormTransition|InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return $this->redirectToDetail('approvals.asset-stockins.show', ['asset_stock_in_form' => $asset_stock_in_form], $request, $message);
    }

    /**
     * 审批操作成功后跳回详情页，并原样透传 return_to，
     * 确保详情页「返回列表」回到进入时的来源页（如审批中心），而不是导航条一级目录。
     * return_to 合法性由详情页的 Helper::resolveReturnTo 兜底（防开放重定向）。
     *
     * @param  array<string, mixed>  $routeParams
     */
    private function redirectToDetail(string $route, array $routeParams, Request $request, string $successMessage): RedirectResponse
    {
        $returnTo = $request->input('return_to');
        if (is_string($returnTo) && $returnTo !== '') {
            $routeParams['return_to'] = $returnTo;
        }

        return redirect()->route($route, $routeParams)->with('success', $successMessage);
    }

    private function placeholder(string $title): View
    {
        return view('approvals.placeholder', ['title' => $title]);
    }

    /**
     * 模块权限校验，无权限返回 403。
     */
    private function ensureCanApprove(string $modelClass): void
    {
        if (! auth()->user()->can('create', $modelClass)) {
            abort(403);
        }
    }
}
