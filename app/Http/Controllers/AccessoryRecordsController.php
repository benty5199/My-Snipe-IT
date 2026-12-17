<?php

namespace App\Http\Controllers;

use App\Models\Accessory;
use App\Models\Actionlog;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * 配件 → 配件领用记录（Web）。
 *
 * 展示配件的领用 / 归还历史（来自 action_logs：item_type=Accessory，
 * action_type=checkout/checkin）。具备配件签出权限（accessories.checkout）
 * 的账号可查看全部记录，其他人仅看本人作为领用目标的记录。
 */
class AccessoryRecordsController extends Controller
{
    public function index(Request $request): View
    {
        $user = auth()->user();
        $canManage = $user->can('checkout', Accessory::class);

        // 由配件库存列表每行「记录」图标入口带入时，仅展示该配件的领用/归还历史
        $accessoryId = $request->query('accessory_id');
        $filteredAccessory = null;

        $query = Actionlog::query()
            ->where('item_type', Accessory::class)
            ->whereIn('action_type', ['checkout', 'checkin'])
            ->with(['item', 'adminuser', 'target']);

        if ($accessoryId) {
            $query->where('item_id', $accessoryId);
            $filteredAccessory = Accessory::find($accessoryId);
        }

        if (! $canManage) {
            $query->where('target_type', User::class)
                ->where('target_id', $user->id);
        }

        $records = $query->orderByDesc('created_at')->paginate(30)->withQueryString();

        return view('accessory-records.index', [
            'records' => $records,
            'canManage' => $canManage,
            'filteredAccessory' => $filteredAccessory,
        ]);
    }
}
