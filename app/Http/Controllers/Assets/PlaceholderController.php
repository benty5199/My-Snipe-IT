<?php

namespace App\Http\Controllers\Assets;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;

/**
 * 资产二级目录占位页：资产入库 / 资产报表。
 *
 * 功能尚未开发，仅提供可访问的占位页面，避免菜单点击出现 404，
 * 后续按功能填充对应控制器与视图。复用通用占位视图（与耗材占位页同结构）。
 */
class PlaceholderController extends Controller
{
    public function stockin(): View
    {
        return view('consumables.placeholder', [
            'title' => '资产入库',
            'description' => '资产入库功能开发中，敬请期待。',
        ]);
    }

    public function report(): View
    {
        return view('consumables.placeholder', [
            'title' => '资产报表',
            'description' => '资产报表功能开发中，敬请期待。',
        ]);
    }
}
