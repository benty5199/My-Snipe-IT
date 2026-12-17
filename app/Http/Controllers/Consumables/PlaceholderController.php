<?php

namespace App\Http\Controllers\Consumables;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;

/**
 * 耗材二级目录占位页：入库 / 采购申请 / 报表。
 *
 * 这些功能尚未开发，仅提供可访问的占位页面，避免菜单点击出现 404，
 * 后续按功能填充对应控制器与视图。
 */
class PlaceholderController extends Controller
{
    public function stockin(): View
    {
        return view('consumables.placeholder', [
            'title' => '耗材入库',
            'description' => '耗材入库功能开发中，敬请期待。',
        ]);
    }

    public function purchase(): View
    {
        return view('consumables.placeholder', [
            'title' => '耗材采购申请',
            'description' => '耗材采购申请（含可打印采购单）功能开发中，敬请期待。',
        ]);
    }

    public function report(): View
    {
        return view('consumables.placeholder', [
            'title' => '耗材报表',
            'description' => '耗材报表功能开发中，敬请期待。',
        ]);
    }
}
