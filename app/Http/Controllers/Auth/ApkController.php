<?php

namespace App\Http\Controllers\Auth;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\File;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ApkController extends Controller
{
    /** App 安装包支持的下载渠道。 */
    private const CHANNELS = ['internal', 'external'];

    /**
     * 下载指定渠道的 APK 安装包。
     */
    public function download(string $channel): BinaryFileResponse
    {
        $path = base_path('apk/'.$this->filename($channel));
        if (! is_file($path)) {
            abort(404);
        }

        return response()->download($path, basename($path), [
            'Content-Type' => 'application/vnd.android.package-archive',
        ]);
    }

    /**
     * 渲染独立的 App 下载页（含版本、二维码与下载链接）。
     */
    public function show()
    {
        $version = $this->currentVersion();

        $channels = [];
        foreach (self::CHANNELS as $channel) {
            $url = route('apk.download', ['channel' => $channel], true);
            $file = base_path('apk/'.$this->filename($channel));
            $exists = is_file($file);

            $channels[] = [
                'channel' => $channel,
                'url' => $url,
                'exists' => $exists,
                'size' => $exists ? $this->humanSize((int) filesize($file)) : null,
                'qr_svg' => $this->qrSvg($url),
            ];
        }

        return view('auth.app-download', compact('version', 'channels'));
    }

    /**
     * 读取当前 App 版本号（来自 apk/version.txt，发版时同步更新）。
     */
    private function currentVersion(): string
    {
        $file = base_path('apk/version.txt');
        if (is_file($file)) {
            $version = trim(File::get($file));
            if ($version !== '') {
                return $version;
            }
        }

        return '—';
    }

    /**
     * 渠道对应的安装包文件名。
     */
    private function filename(string $channel): string
    {
        return match ($channel) {
            'internal' => 'snipeit-android-internal.apk',
            'external' => 'snipeit-android-external.apk',
            default => abort(404),
        };
    }

    /**
     * 字节数转人类可读的 MB 字符串。
     */
    private function humanSize(int $bytes): string
    {
        return number_format($bytes / 1024 / 1024, 2).' MB';
    }

    /**
     * 生成指向指定 URL 的二维码 SVG 字符串（浏览器可直接内联渲染）。
     */
    private function qrSvg(string $content): string
    {
        $renderer = new ImageRenderer(new RendererStyle(240, 1), new SvgImageBackEnd);

        return (new Writer($renderer))->writeString($content);
    }
}
