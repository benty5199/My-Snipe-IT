<?php

namespace App\Http\Controllers\Accessories;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;

/**
 * 配件二级目录占位页：配件入库。
 *
 * 功能尚未开发，仅提供可访问的占位页面，避免菜单点击出现 404，
 * 后续按功能填充对应控制器与视图。复用通用占位视图（与耗材占位页同结构）。
 */
class PlaceholderController extends Controller
{
    public function stockin(): View
    {
        return view('consumables.placeholder', [
            'title' => '配件入库',
            'description' => '配件入库功能开发中，敬请期待。',
        ]);
    }

    public function purchase(): View
    {
        return view('consumables.placeholder', [
            'title' => '配件采购申请',
            'description' => '配件采购申请（含可打印采购单）功能开发中，敬请期待。',
        ]);
    }
}
