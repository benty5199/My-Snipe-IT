<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\AssetRequestForm;
use App\Models\AssetReturnForm;
use Illuminate\Contracts\View\View;

/**
 * 资产领用/退还表单待办（ARF WEB-2）。
 *
 * 列出等待管理员处理的申请单与退还单，作为 Web 端待办入口。
 * 权限复用 assets.create。
 */
class AssetFormsTodoController extends Controller
{
    public function index(): View
    {
        if (! auth()->user()->can('create', Asset::class)) {
            abort(403);
        }

        $requests = AssetRequestForm::query()
            ->awaitingAdmin()
            ->with(['user'])
            ->orderBy('created_at')
            ->get();

        $returns = AssetReturnForm::query()
            ->awaitingAdmin()
            ->with(['user'])
            ->orderBy('created_at')
            ->get();

        return view('asset-forms.todo', compact('requests', 'returns'));
    }
}
