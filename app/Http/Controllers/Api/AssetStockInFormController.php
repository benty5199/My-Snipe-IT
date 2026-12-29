<?php

namespace App\Http\Controllers\Api;

use App\Actions\AssetStockInForm\ApproveAssetStockInFormAction;
use App\Actions\AssetStockInForm\RejectAssetStockInFormAction;
use App\Actions\AssetStockInForm\ReturnAssetStockInFormAction;
use App\Actions\AssetStockInForm\ViewAssetStockInFormAction;
use App\Enums\AssetStockInFormState;
use App\Exceptions\InvalidAssetFormTransition;
use App\Helpers\Helper;
use App\Http\Controllers\Controller;
use App\Http\Transformers\AssetStockInFormsTransformer;
use App\Models\Asset;
use App\Models\AssetStockInForm;
use App\Models\Company;
use Exception;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * 资产入库申请单 API（App 端审批）。
 *
 * 镜像 Web 端 ApprovalController::showStockIn / stockInAction：
 * 管理员可查看（自动标记已查看）、通过、退回、拒绝；通过后由 Action 逐条生成资产。
 * 权限复用 assets.create；不得审批自己提交的单据。
 */
class AssetStockInFormController extends Controller
{
    /**
     * 管理员待办：入库单列表（待查看/待审批）。
     */
    public function pending(): JsonResponse
    {
        if (! auth()->user()->can('create', Asset::class)) {
            return $this->forbidden();
        }

        $query = AssetStockInForm::query()
            ->with(['items', 'creator', 'reviewer'])
            ->awaitingAdmin()
            ->orderBy('created_at');

        $total = (clone $query)->count();
        $rows = $query->limit(100)->get();

        return response()->json(
            Helper::formatStandardApiResponse(
                'success',
                (new AssetStockInFormsTransformer)->transformForms($rows, $total),
                null,
            ),
        );
    }

    /**
     * 审批详情：非提交人首次查看 submitted 状态单据时自动标记为已查看。
     */
    public function show(AssetStockInForm $asset_stock_in_form): JsonResponse
    {
        if (! auth()->user()->can('create', Asset::class)) {
            return $this->forbidden();
        }

        if (! Company::isCurrentUserHasAccess($asset_stock_in_form)) {
            return $this->forbidden();
        }

        $form = $asset_stock_in_form->load(['items', 'creator', 'reviewer']);

        if (! $form->isCreatedBy(auth()->user()) && $form->status === AssetStockInFormState::Submitted) {
            try {
                ViewAssetStockInFormAction::run($form, auth()->user());
                $form = $form->fresh()->load(['items', 'creator', 'reviewer']);
            } catch (InvalidAssetFormTransition) {
                // 状态已变更（并发），忽略，直接返回当前快照。
            }
        }

        return response()->json(
            Helper::formatStandardApiResponse(
                'success',
                (new AssetStockInFormsTransformer)->transformFormDetail($form),
                null,
            ),
        );
    }

    /**
     * 管理员动作：view / approve / return / reject。
     */
    public function review(Request $request, AssetStockInForm $asset_stock_in_form): JsonResponse
    {
        if (! auth()->user()->can('create', Asset::class)) {
            return $this->forbidden();
        }

        if (! Company::isCurrentUserHasAccess($asset_stock_in_form)) {
            return $this->forbidden();
        }

        $action = (string) $request->input('action');
        $reviewer = auth()->user();

        // 不得审批自己提交的单据（对齐 Web stockInAction：所有动作均禁止自审）。
        if ($asset_stock_in_form->isCreatedBy($reviewer)) {
            return $this->forbidden();
        }

        // 审批意见校验（置于 try 之外，校验失败由 Laravel 自动返回 422，不被下方 catch 吞掉）。
        if ($action === 'approve') {
            $request->validate(['review_note' => ['nullable', 'string', 'max:2000']]);
        } elseif (in_array($action, ['return', 'reject'], true)) {
            $request->validate(['review_note' => ['required', 'string', 'max:2000']]);
        }

        try {
            switch ($action) {
                case 'view':
                    ViewAssetStockInFormAction::run($asset_stock_in_form, $reviewer);
                    break;

                case 'approve':
                    ApproveAssetStockInFormAction::run($asset_stock_in_form, $reviewer, (string) $request->input('review_note', ''));
                    break;

                case 'return':
                    ReturnAssetStockInFormAction::run($asset_stock_in_form, $reviewer, (string) $request->input('review_note', ''));
                    break;

                case 'reject':
                    RejectAssetStockInFormAction::run($asset_stock_in_form, $reviewer, (string) $request->input('review_note', ''));
                    break;

                default:
                    return $this->unprocessable('未知操作。');
            }
        } catch (InvalidAssetFormTransition $e) {
            return $this->conflict($e->getMessage());
        } catch (InvalidArgumentException $e) {
            return $this->unprocessable($e->getMessage());
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (Exception $e) {
            report($e);

            return response()->json(
                Helper::formatStandardApiResponse('error', null, trans('general.something_went_wrong')),
                500,
            );
        }

        return response()->json(
            Helper::formatStandardApiResponse(
                'success',
                (new AssetStockInFormsTransformer)->transformFormDetail($asset_stock_in_form->fresh()->load(['items', 'creator', 'reviewer'])),
                null,
            ),
        );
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

    private function unprocessable(string $message): JsonResponse
    {
        return response()->json(Helper::formatStandardApiResponse('error', null, $message), 422);
    }
}
