<?php

namespace App\Http\Controllers;

use App\Models\Consumable;
use App\Models\ConsumableRequestForm;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * 耗材 → 耗材记录（Web）。
 *
 * 顶部三个页签：申请记录 / 采购记录 / 入库记录。
 * 当前仅"申请记录"有数据，展示全部耗材申请单（不限状态）；
 * 具备耗材审批权限（consumables.create）的账号可查看全部记录，其他人仅看本人记录。
 * 采购记录 / 入库记录为后续功能占位。
 */
class ConsumableFormRecordsController extends Controller
{
    /**
     * 记录列表，`?tab=purchases|stockins` 切换占位页签。
     * `?consumable_id=X` 时，申请记录页签仅展示分配了该耗材的申请单
     * （由耗材库存列表每行的「记录」图标入口带入）。
     */
    public function index(Request $request): View
    {
        $user = auth()->user();
        $canApprove = $user->can('create', Consumable::class);
        $tab = in_array($request->query('tab'), ['requests', 'purchases', 'stockins'], true)
            ? $request->query('tab')
            : 'requests';

        $consumableId = $request->query('consumable_id');
        $filteredConsumable = null;
        $requests = null;

        if ($tab === 'requests') {
            $query = ConsumableRequestForm::query();

            if (! $canApprove) {
                $query->where('user_id', $user->id);
            }

            if ($consumableId) {
                $query->where('assigned_consumable_id', $consumableId);
                $filteredConsumable = Consumable::find($consumableId);
            }

            $requests = $query->orderByDesc('created_at')->paginate(30)->withQueryString();
        }

        return view('consumable-records.index', [
            'tab' => $tab,
            'requests' => $requests,
            'canApprove' => $canApprove,
            'filteredConsumable' => $filteredConsumable,
        ]);
    }
}
