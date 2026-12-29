<?php

namespace Tests\Unit\Support;

use App\Support\SignatureNormalizer;
use App\Support\SignatureValidator;
use Tests\TestCase;

/**
 * 签名体积控制：所有签字模块共用 SignatureNormalizer，入库 base64 必须 ≤ 15KB。
 */
class SignatureNormalizerTest extends TestCase
{
    /** 生成指定尺寸的 PNG base64（白色背景 + 若干斜线，模拟手写笔迹）。 */
    private function makePngBase64(int $width, int $height, int $strokes = 40): string
    {
        $image = imagecreatetruecolor($width, $height);
        $white = imagecolorallocate($image, 255, 255, 255);
        imagefilledrectangle($image, 0, 0, $width, $height, $white);
        $black = imagecolorallocate($image, 0, 0, 0);

        for ($i = 0; $i < $strokes; $i++) {
            $y = (int) (($i + 1) * $height / ($strokes + 1));
            imageline($image, (int) ($width * 0.1), $y, (int) ($width * 0.9), (int) ($y + $height * 0.05), $black);
        }

        ob_start();
        imagepng($image, null, 9);
        $binary = ob_get_clean();

        return base64_encode((string) $binary);
    }

    public function test_small_signature_is_returned_unchanged(): void
    {
        $this->requireGd();

        $small = $this->makePngBase64(160, 80, 5);

        $this->assertLessThanOrEqual(
            SignatureNormalizer::MAX_STORED_BASE64_LENGTH,
            strlen($small),
            '测试用图本身应小于上限，才能验证「原样返回」',
        );
        $this->assertSame($small, SignatureNormalizer::normalize($small));
    }

    public function test_data_uri_prefix_is_stripped(): void
    {
        $this->requireGd();

        $small = $this->makePngBase64(160, 80, 5);
        $normalized = SignatureNormalizer::normalize('data:image/png;base64,'.$small);

        $this->assertSame($small, $normalized);
    }

    public function test_oversized_signature_is_compressed_under_fifteen_kb(): void
    {
        $this->requireGd();

        $large = $this->makePngBase64(1600, 1200, 120);
        $this->assertGreaterThan(
            SignatureNormalizer::MAX_STORED_BASE64_LENGTH,
            strlen($large),
            '测试用图应超过上限，才能触发压缩逻辑',
        );

        $normalized = SignatureNormalizer::normalize('data:image/png;base64,'.$large);

        $this->assertNotNull($normalized);
        $this->assertLessThanOrEqual(
            SignatureNormalizer::MAX_STORED_BASE64_LENGTH,
            strlen($normalized),
            '压缩后 base64 必须 ≤ 15KB',
        );
        // 压缩后仍必须是合法 PNG，否则各模块的 SignatureValidator 会拒绝
        $this->assertTrue(SignatureValidator::isValid($normalized));
    }

    public function test_compression_keeps_aspect_ratio_and_is_decodable(): void
    {
        $this->requireGd();

        $normalized = SignatureNormalizer::normalize($this->makePngBase64(1600, 800, 120));
        $image = imagecreatefromstring((string) base64_decode($normalized, true));

        $this->assertInstanceOf(\GdImage::class, $image);
        $this->assertEqualsWithDelta(2.0, imagesx($image) / imagesy($image), 0.05);
    }

    public function test_rejects_oversized_raw_input(): void
    {
        $huge = str_repeat('A', SignatureNormalizer::MAX_RAW_LENGTH + 1);

        $this->assertNull(SignatureNormalizer::normalize($huge));
    }

    public function test_null_and_empty_normalize_to_null(): void
    {
        $this->assertNull(SignatureNormalizer::normalize(null));
        $this->assertNull(SignatureNormalizer::normalize(''));
    }

    private function requireGd(): void
    {
        if (! function_exists('imagecreatetruecolor')) {
            $this->markTestSkipped('GD 扩展不可用，跳过签名压缩测试');
        }
    }
}
