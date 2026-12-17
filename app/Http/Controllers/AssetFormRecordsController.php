<?php

namespace App\Http\Controllers;

use App\Models\Actionlog;
use App\Models\Asset;
use App\Models\AssetRequestForm;
use App\Models\AssetReturnForm;
use App\Models\AssetStockInForm;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * 资产 → 资产记录（Web）。
 *
 * 顶部四个页签：资产领用记录 / 资产退还记录 / 入库记录 / 盘点记录。
 * 领用/退还来自申请表单与退还表单；入库来自资产入库申请单；
 * 盘点来自 action_logs（action_type=audit）。具备资产审批权限（assets.create）
 * 的账号可查看全部，其他人仅看本人（含代填）记录。
 */
class AssetFormRecordsController extends Controller
{
    /**
     * 记录列表，`?tab=returns|audits|stockins` 切换页签。
     */
    public function index(Request $request): View
    {
        $user = auth()->user();
        $canApprove = $user->can('create', Asset::class);
        $tab = in_array($request->query('tab'), ['requests', 'returns', 'audits', 'stockins'], true)
            ? $request->query('tab')
            : 'requests';

        $requests = null;
        $returns = null;
        $audits = null;
        $stockins = null;

        if ($tab === 'returns') {
            $query = AssetReturnForm::query();

            if (! $canApprove) {
                $query->where(function ($builder) use ($user): void {
                    $builder->where('user_id', $user->id)->orWhere('created_by', $user->id);
                });
            }

            $returns = $query->orderByDesc('created_at')->paginate(30)->withQueryString();
        } elseif ($tab === 'stockins') {
            // 入库记录来自资产入库申请单（单个入库 / CSV 批量导入）
            $query = AssetStockInForm::query()->with(['creator', 'reviewer']);

            if (! $canApprove) {
                $query->where('created_by', $user->id);
            }

            $stockins = $query->orderByDesc('created_at')->paginate(30)->withQueryString();
        } elseif ($tab === 'audits') {
            // 盘点记录来自 action_logs：item_type=Asset，action_type=audit
            $query = Actionlog::query()
                ->where('item_type', Asset::class)
                ->where('action_type', 'audit')
                ->with(['item', 'adminuser']);

            if (! $canApprove) {
                $query->where('user_id', $user->id);
            }

            $audits = $query->orderByDesc('created_at')->paginate(30)->withQueryString();
        } else {
            // 默认 requests
            $query = AssetRequestForm::query();

            if (! $canApprove) {
                $query->where('user_id', $user->id);
            }

            $requests = $query->orderByDesc('created_at')->paginate(30)->withQueryString();
        }

        return view('asset-records.index', [
            'tab' => $tab,
            'requests' => $requests,
            'returns' => $returns,
            'audits' => $audits,
            'stockins' => $stockins,
            'canApprove' => $canApprove,
        ]);
    }

    /**
     * 单个资产的历史申领/退还记录，`?tab=returns` 切换到退还记录。
     */
    public function asset(Request $request, Asset $asset): View
    {
        $user = auth()->user();
        $canApprove = $user->can('create', Asset::class);
        $tab = $request->query('tab') === 'returns' ? 'returns' : 'requests';

        $requestQuery = AssetRequestForm::query()->where('assigned_asset_id', $asset->id);
        $returnQuery = AssetReturnForm::query()->where('asset_id', $asset->id);

        if (! $canApprove) {
            $requestQuery->where('user_id', $user->id);
            $returnQuery->where(function ($builder) use ($user): void {
                $builder->where('user_id', $user->id)->orWhere('created_by', $user->id);
            });
        }

        return view('asset-records.asset', [
            'asset' => $asset,
            'tab' => $tab,
            'requests' => $tab === 'requests'
                ? $requestQuery->orderByDesc('created_at')->paginate(30)->withQueryString()
                : null,
            'returns' => $tab === 'returns'
                ? $returnQuery->orderByDesc('created_at')->paginate(30)->withQueryString()
                : null,
        ]);
    }
}
