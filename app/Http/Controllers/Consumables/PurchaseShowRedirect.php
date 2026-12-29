<?php

namespace App\Http\Controllers\Consumables;

use App\Models\ConsumablePurchaseOrder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * 采购单详情页「返回列表」可逆导航：
 *
 * 详情页可从多个入口进入（采购申请列表、审批中心、耗材记录-采购/入库等），
 * 入口链接附带 return_to 参数。本 trait 负责在所有「redirect 回详情页」的位置
 * 原样透传 return_to，使详情页的「返回列表」按钮始终回到正确的入口列表。
 *
 * return_to 支持命名路由或本站同源 URL；原样透传到详情页 URL，
 * 详情页由 Helper::resolveReturnTo 统一校验（防开放重定向）并决定最终跳转目标。
 */
trait PurchaseShowRedirect
{
    protected function redirectToPurchaseShow(ConsumablePurchaseOrder $order, Request $request): RedirectResponse
    {
        $params = ['consumablePurchaseOrder' => $order];
        $returnTo = $request->input('return_to');

        // 非空即透传原始值（命名路由或同源 URL），合法性由详情页 resolveReturnTo 兜底，
        // 避免因 str_starts_with 只认完整 URL 而丢失来自审批中心的命名路由 return_to。
        if (is_string($returnTo) && $returnTo !== '') {
            $params['return_to'] = $returnTo;
        }

        return redirect()->route('consumables.purchase.show', $params);
    }
}
