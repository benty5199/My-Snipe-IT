<?php

namespace App\Http\Middleware;

use App\Models\GuestFormToken;
use App\Models\Setting;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * 访客扫码表单 G-3：二维码令牌校验。
 *
 * 校验顺序：签名与有效期 → 类型是否匹配目标表单 → 该通道是否开启。
 * 通道关闭只拦截「扫码进入 + 新提交」，在途单据的刷新与签字走 form_token，
 * 不经过本中间件，因此不会被关闭动作卡死。
 */
class EnsureGuestFormToken
{
    /**
     * Laravel 会把 `guest.form:asset_request,asset_return` 的逗号参数拆成多个实参，
     * 因此这里用可变参数接收，避免只认到第一个类型。
     *
     * @param  string  ...$expectedTypes  允许的表单类型
     */
    public function handle(Request $request, Closure $next, string ...$expectedTypes): Response
    {
        $resolved = GuestFormToken::resolve($request->query('k'));

        if ($resolved === null) {
            return $this->closed('二维码无效或已过期，请联系管理员重新获取。');
        }

        /** @var GuestFormToken $token */
        $token = $resolved['token'];

        $allowed = array_filter(array_map('trim', $expectedTypes));

        if (! in_array($token->form_type, $allowed, true)) {
            return $this->closed('该二维码不适用于当前页面，请扫描对应类型的二维码。');
        }

        if (! $this->channelEnabled($token->form_type)) {
            return $this->closed('该申请通道已关闭，请联系管理员。');
        }

        $request->attributes->set('guest_form_token', $token);

        $response = $next($request);

        // 访客扫码页严禁缓存：微信 WebView 缓存旧版 HTML/JS 会导致用户提交旧逻辑
        // （如未压缩的签名大图超限被 PHP 丢弃 POST 数据），出现「提示成功但未落库」。
        $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
        $response->headers->set('Pragma', 'no-cache');
        $response->headers->set('Expires', '0');

        return $response;
    }

    private function channelEnabled(string $formType): bool
    {
        $switch = GuestFormToken::typeMap()[$formType]['switch'] ?? null;

        if ($switch === null) {
            return false;
        }

        return (bool) Setting::getSettings()->{$switch};
    }

    private function closed(string $reason): Response
    {
        return response()->view('guest.closed', ['reason' => $reason], 403);
    }
}
