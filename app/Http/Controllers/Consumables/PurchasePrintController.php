<?php

namespace App\Http\Controllers\Consumables;

use App\Http\Controllers\Controller;
use App\Models\Consumable;
use App\Models\ConsumablePurchaseOrder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;

/**
 * 耗材采购申请单打印页（A4）。
 *
 * 审批通过后由耗材管理员打印，人工发给供应商；不自动发邮件。
 */
class PurchasePrintController extends Controller
{
    public function show(ConsumablePurchaseOrder $consumablePurchaseOrder): View
    {
        $order = $consumablePurchaseOrder;

        $canView = (int) $order->created_by === (int) Auth::id()
            || Auth::user()->can('create', Consumable::class)
            || Auth::user()->can('consumables.purchase.approve');
        if (! $canView) {
            throw new AuthorizationException;
        }

        $order->load(['items', 'creator:id,first_name,last_name,username,employee_num', 'leaderSigner:id,first_name,last_name,username', 'receiverSigner:id,first_name,last_name,username']);

        return view('consumables.purchase.print', [
            'order' => $order,
        ]);
    }
}
