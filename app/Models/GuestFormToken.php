<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * 访客扫码表单的二维码批次。
 *
 * token 为自包含签名串：base64url(payload).hmac_sha256(payload, APP_KEY)，
 * payload = {"t": form_type, "b": batch_id, "e": 过期时间戳}。
 * 签名避免令牌被伪造，batch_id 用于追溯与作废。
 */
class GuestFormToken extends Model
{
    public const TYPE_ASSET_REQUEST = 'asset_request';

    public const TYPE_ASSET_RETURN = 'asset_return';

    public const TYPE_ACCESSORY = 'accessory';

    public const TYPE_CONSUMABLE = 'consumable';

    public const TYPE_COMPONENT = 'component';

    protected $table = 'guest_form_tokens';

    protected $fillable = [
        'batch_name',
        'form_type',
        'token',
        'expires_at',
        'revoked_at',
        'created_by',
    ];

    protected $casts = [
        'expires_at' => 'datetime',
        'revoked_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * 各类型的展示名与通道开关字段。
     *
     * @return array<string, array{label: string, switch: string}>
     */
    public static function typeMap(): array
    {
        return [
            self::TYPE_ASSET_REQUEST => ['label' => '资产申请', 'switch' => 'guest_asset_form_enabled'],
            self::TYPE_ASSET_RETURN => ['label' => '资产退还', 'switch' => 'guest_asset_form_enabled'],
            self::TYPE_ACCESSORY => ['label' => '配件申请', 'switch' => 'guest_accessory_form_enabled'],
            self::TYPE_CONSUMABLE => ['label' => '耗材申请', 'switch' => 'guest_consumable_form_enabled'],
            self::TYPE_COMPONENT => ['label' => '组件申请', 'switch' => 'guest_component_form_enabled'],
        ];
    }

    public function typeLabel(): string
    {
        return self::typeMap()[$this->form_type]['label'] ?? $this->form_type;
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }

    public function isUsable(): bool
    {
        return ! $this->isRevoked() && ! $this->isExpired();
    }

    /**
     * 生成一个新批次的令牌并落库。
     */
    public static function issue(string $formType, ?string $batchName = null, ?int $ttlDays = null, ?int $createdBy = null): self
    {
        $ttlDays = $ttlDays ?? (int) config('arf.qr_ttl_days', 30);
        $expiresAt = $ttlDays > 0 ? Carbon::now()->addDays($ttlDays) : null;

        $token = new self;
        $token->batch_name = $batchName;
        $token->form_type = $formType;
        $token->expires_at = $expiresAt;
        $token->created_by = $createdBy;
        // 先占位拿到自增 id，再用 id 参与签名，避免并发下临时令牌重复。
        $token->token = Str::random(48);
        $token->save();

        // 二次签名，把自增 id 写进 payload，便于服务端快速定位批次。
        $token->token = self::sign([
            't' => $formType,
            'b' => $token->id,
            'e' => $expiresAt?->getTimestamp(),
        ]);
        $token->save();

        return $token;
    }

    /**
     * 校验令牌字符串：签名正确、未过期、批次存在且可用。
     *
     * @return array{token: self, payload: array<string, mixed>}|null
     */
    public static function resolve(?string $raw): ?array
    {
        $payload = self::unsign($raw);

        if ($payload === null) {
            return null;
        }

        $record = self::find($payload['b'] ?? 0);

        if (! $record || ! $record->isUsable()) {
            return null;
        }

        if (($payload['t'] ?? null) !== $record->form_type) {
            return null;
        }

        return ['token' => $record, 'payload' => $payload];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function sign(array $payload): string
    {
        $body = self::base64UrlEncode(json_encode($payload));

        return $body.'.'.self::signature($body);
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function unsign(?string $raw): ?array
    {
        if (! is_string($raw) || ! Str::contains($raw, '.')) {
            return null;
        }

        [$body, $signature] = explode('.', $raw, 2);

        if (! hash_equals(self::signature($body), $signature)) {
            return null;
        }

        $payload = json_decode(self::base64UrlDecode($body) ?? '', true);

        if (! is_array($payload)) {
            return null;
        }

        if (isset($payload['e']) && $payload['e'] !== null && (int) $payload['e'] < time()) {
            return null;
        }

        return $payload;
    }

    private static function signature(string $body): string
    {
        return self::base64UrlEncode(hash_hmac('sha256', $body, (string) config('app.key'), true));
    }

    private static function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private static function base64UrlDecode(string $value): ?string
    {
        $decoded = base64_decode(strtr($value, '-_', '+/'), true);

        return $decoded === false ? null : $decoded;
    }
}
