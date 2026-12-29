<?php

namespace App\Support;

/**
 * 电子签名数据清洗与体积控制：剥离 data URL 前缀，输出纯 base64，并保证入库体积受控。
 *
 * 与 {@see SignatureValidator} 配合：先 normalize 再 isValid。
 * 所有签字模块（耗材申请、资产申请、资产退还、耗材采购、入库收货、Web 扫码签字）
 * 统一走这里，因此体积上限只需在此维护一处。
 */
class SignatureNormalizer
{
    /**
     * 客户端原始串上限（data URI 或纯 base64），超过视为异常并拒绝。
     */
    public const MAX_RAW_LENGTH = 270000;

    /**
     * 入库 base64 字符串上限（15KB）。
     *
     * 超过该值的签名会在服务端重新采样压缩（PNG，必要时转调色板），
     * 保证所有模块保存的签字照片体积一致可控。
     */
    public const MAX_STORED_BASE64_LENGTH = 15360;

    /**
     * 压缩时允许的最小最长边（px）：再小会影响笔迹辨认，作为下界。
     */
    private const MIN_EDGE = 320;

    /**
     * 每次压缩尝试的缩放比例。
     */
    private const SCALE_STEP = 0.8;

    public static function normalize(?string $raw): ?string
    {
        if ($raw === null || $raw === '') {
            return null;
        }

        $data = preg_replace('#^data:image/(png|jpeg|webp);base64,#i', '', $raw) ?? '';

        if ($data === '' || strlen($data) > self::MAX_RAW_LENGTH) {
            return null;
        }

        // 体积已达标：原样返回，不做任何重编码（避免无谓画质损失）。
        if (strlen($data) <= self::MAX_STORED_BASE64_LENGTH) {
            return $data;
        }

        // 超标：服务端重采样压缩；若环境缺少 GD 或数据不可解码，退化为原值，
        // 由 SignatureValidator 做最终格式/上限把关（不阻断审批流程）。
        return self::shrink($data) ?? $data;
    }

    /**
     * 逐级缩小并重新编码为 PNG，直到 base64 长度满足上限。
     *
     * @return string|null 压缩后的纯 base64；无法压缩时返回 null
     */
    private static function shrink(string $base64): ?string
    {
        if (! function_exists('imagecreatefromstring')) {
            return null;
        }

        $binary = base64_decode($base64, true);

        if ($binary === false || $binary === '') {
            return null;
        }

        $source = @imagecreatefromstring($binary);

        if (! $source instanceof \GdImage) {
            return null;
        }

        $edge = max(imagesx($source), imagesy($source));
        $best = null;

        while (true) {
            $encoded = self::reencode($source, $edge);

            if ($encoded !== null) {
                if ($best === null || strlen($encoded) < strlen($best)) {
                    $best = $encoded;
                }

                if (strlen($encoded) <= self::MAX_STORED_BASE64_LENGTH) {
                    return $encoded;
                }
            }

            if ($edge <= self::MIN_EDGE) {
                break;
            }

            $edge = max(self::MIN_EDGE, (int) floor($edge * self::SCALE_STEP));
        }

        return $best;
    }

    /**
     * 按目标最长边等比缩放并输出 PNG base64；体积仍偏大时再转调色板（线稿签名可再减半）。
     */
    private static function reencode(\GdImage $source, int $targetEdge): ?string
    {
        $width = imagesx($source);
        $height = imagesy($source);
        $longEdge = max($width, $height);

        if ($longEdge < 1) {
            return null;
        }

        $scale = min(1.0, $targetEdge / $longEdge);
        $newWidth = max(1, (int) round($width * $scale));
        $newHeight = max(1, (int) round($height * $scale));

        $canvas = imagecreatetruecolor($newWidth, $newHeight);

        // 透明背景压白，避免转存后出现黑底。
        $white = imagecolorallocate($canvas, 255, 255, 255);
        imagefilledrectangle($canvas, 0, 0, $newWidth, $newHeight, $white);
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

        $binary = self::pngBinary($canvas, 9);

        if ($binary !== null && strlen($binary) > (int) (self::MAX_STORED_BASE64_LENGTH * 3 / 4)) {
            imagetruecolortopalette($canvas, true, 8);
            $palette = self::pngBinary($canvas, 9);

            if ($palette !== null && strlen($palette) < strlen($binary)) {
                $binary = $palette;
            }
        }

        return $binary === null ? null : base64_encode($binary);
    }

    private static function pngBinary(\GdImage $image, int $quality): ?string
    {
        ob_start();
        imagepng($image, null, $quality);
        $binary = ob_get_clean();

        return is_string($binary) && $binary !== '' ? $binary : null;
    }
}
