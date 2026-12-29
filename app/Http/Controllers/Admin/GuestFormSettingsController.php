<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\GuestFormToken;
use App\Models\Setting;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * 管理员设置 → 访客申请权限管理。
 *
 * 一页管理两件事：4 个访客通道开关，以及二维码批次（生成/下载/作废）。
 * 关闭通道只拦新提交，在途单据仍可刷新与签字（见 EnsureGuestFormToken）。
 */
class GuestFormSettingsController extends Controller
{
    /**
     * 4 个通道开关字段。
     */
    private const SWITCHES = [
        'guest_asset_form_enabled',
        'guest_accessory_form_enabled',
        'guest_consumable_form_enabled',
        'guest_component_form_enabled',
    ];

    /**
     * 目前开放资产与耗材表单，其余两类保留开关占位。
     */
    private const ISSUABLE_TYPES = [
        GuestFormToken::TYPE_ASSET_REQUEST,
        GuestFormToken::TYPE_ASSET_RETURN,
        GuestFormToken::TYPE_CONSUMABLE,
    ];

    public function index(): View
    {
        return view('settings.guest-forms', [
            'settings' => Setting::getSettings(),
            'tokens' => GuestFormToken::query()->orderByDesc('created_at')->limit(50)->get(),
            'types' => GuestFormToken::typeMap(),
            'issuableTypes' => self::ISSUABLE_TYPES,
        ]);
    }

    public function save(Request $request): RedirectResponse
    {
        $settings = Setting::getSettings();

        foreach (self::SWITCHES as $switch) {
            $settings->{$switch} = $request->boolean($switch);
        }

        $settings->save();

        return redirect()->route('settings.guest_forms.index')->with('success', '访客通道开关已保存。');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'form_type' => ['required', 'string', 'in:'.implode(',', self::ISSUABLE_TYPES)],
            'batch_name' => ['nullable', 'string', 'max:100'],
            'ttl_days' => ['required', 'integer', 'in:0,1,7,30'],
        ]);

        GuestFormToken::issue(
            (string) $data['form_type'],
            $data['batch_name'] ?? null,
            (int) $data['ttl_days'],
            Auth::id(),
        );

        return redirect()->route('settings.guest_forms.index')->with('success', '二维码已生成。');
    }

    public function revoke(GuestFormToken $guest_form_token): RedirectResponse
    {
        $guest_form_token->revoked_at = now();
        $guest_form_token->save();

        return redirect()->route('settings.guest_forms.index')->with('success', '该二维码已作废，扫码将提示失效。');
    }

    /**
     * 输出二维码 SVG（浏览器可直接打印，无需前端库）。
     */
    public function qr(GuestFormToken $guest_form_token): Response
    {
        return response($this->renderSvg($guest_form_token), 200, [
            'Content-Type' => 'image/svg+xml',
            'Cache-Control' => 'private, max-age=300',
        ]);
    }

    /**
     * 可打印的二维码页面：新标签页打开后自动调用浏览器本地打印机。
     */
    public function print(GuestFormToken $guest_form_token): View
    {
        return view('settings.guest-form-print', [
            'token' => $guest_form_token,
            'svg' => $this->renderSvg($guest_form_token),
            'formUrl' => $this->formUrl($guest_form_token),
        ]);
    }

    /**
     * 删除已作废的二维码批次记录。
     *
     * 表单表的 token_batch 仅是快照整数且无外键，form_token 为提交时独立生成的凭证，
     * 因此删除作废记录不会破坏已提交表单的数据，也不影响在途单据的刷新与签字。
     */
    public function destroy(GuestFormToken $guest_form_token): RedirectResponse
    {
        if (! $guest_form_token->isRevoked()) {
            return redirect()->route('settings.guest_forms.index')
                ->with('error', '只有已作废的二维码记录才允许删除。');
        }

        $guest_form_token->delete();

        return redirect()->route('settings.guest_forms.index')
            ->with('success', '作废的二维码记录已删除。已提交的表单数据不受影响。');
    }

    /**
     * 扫码地址（供页面复制，也供二维码编码）。
     */
    public function formUrl(GuestFormToken $token): string
    {
        $path = match ($token->form_type) {
            GuestFormToken::TYPE_ASSET_RETURN => 'return-form',
            GuestFormToken::TYPE_CONSUMABLE => 'consumable-request-form',
            default => 'request-form',
        };

        return url('/m/'.$path.'?k='.$token->token);
    }

    /**
     * 生成二维码 SVG 字符串（列表缩略图与打印页共用）。
     */
    private function renderSvg(GuestFormToken $token): string
    {
        $renderer = new ImageRenderer(new RendererStyle(320, 1), new SvgImageBackEnd);

        return (new Writer($renderer))->writeString($this->formUrl($token));
    }
}
