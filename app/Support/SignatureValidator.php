<?php

namespace App\Support;

/**
 * 电子签名合法性校验（服务端二次把关）。
 *
 * 客户端已压缩，服务端仍校验：
 *  - base64 可解码
 *  - 解码后 ≤ 200KB
 *  - 文件魔数为 PNG 或 WEBP（拒绝任意二进制/伪装文本）
 */
class SignatureValidator
{
    public const MAX_BYTES = 204800;

    public static function isValid(?string $base64): bool
    {
        if ($base64 === null || $base64 === '') {
            return false;
        }

        $data = base64_decode($base64, true);

        if ($data === false || $data === '' || strlen($data) > self::MAX_BYTES) {
            return false;
        }

        // PNG: 89 50 4E 47 0D 0A 1A 0A
        if (str_starts_with($data, "\x89PNG")) {
            return true;
        }

        // WEBP: "RIFF" .... "WEBP"
        if (strlen($data) >= 12 && substr($data, 0, 4) === 'RIFF' && substr($data, 8, 4) === 'WEBP') {
            return true;
        }

        return false;
    }
}
