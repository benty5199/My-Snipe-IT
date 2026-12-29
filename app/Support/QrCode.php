<?php

namespace App\Support;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/**
 * 二维码 SVG 渲染（项目已依赖 bacon/bacon-qr-code）。
 *
 * 输出可直接内嵌 Blade 的 SVG 字符串，浏览器无需前端库即可扫码；
 * 与访客表单二维码 ({@see \App\Http\Controllers\Admin\GuestFormSettingsController}) 同一套渲染参数。
 */
class QrCode
{
    /** 生成编码 $url 的二维码 SVG 字符串（默认 320px、边距 1）。 */
    public static function svg(string $url, int $size = 320, int $margin = 1): string
    {
        $renderer = new ImageRenderer(new RendererStyle($size, $margin), new SvgImageBackEnd);

        return (new Writer($renderer))->writeString($url);
    }
}
