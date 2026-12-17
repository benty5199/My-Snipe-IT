<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\AssetRequestForm;
use App\Models\AssetReturnForm;
use Illuminate\Contracts\View\View;

/**
 * 资产领用/退还历史（ARF WEB-1）。
 *
 * 汇总某资产的表单式领用记录（申请单 approved）与退还记录（退还单 approved），
 * 供资产详情页「领用/退还历史」按钮进入查看，形成长期留痕。
 */
class AssetHistoryController extends Controller
{
    public function show(Asset $asset): View
    {
        if (! auth()->user()->can('view', $asset)) {
            abort(403);
        }

        $requests = AssetRequestForm::query()
            ->approvedForAsset((int) $asset->id)
            ->with(['user'])
            ->orderByDesc('reviewed_at')
            ->get();

        $returns = AssetReturnForm::query()
            ->approvedForAsset((int) $asset->id)
            ->with(['user'])
            ->orderByDesc('returned_at')
            ->get();

        return view('hardware.history', compact('asset', 'requests', 'returns'));
    }
}
