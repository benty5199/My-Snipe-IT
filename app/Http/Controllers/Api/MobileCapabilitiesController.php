<?php

namespace App\Http\Controllers\Api;

use App\Helpers\Helper;
use App\Http\Controllers\Controller;
use App\Models\Accessory;
use App\Models\Asset;
use App\Models\Component;
use App\Models\Consumable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * API-8 (QUICK_SPEC): GET /api/v1/mobile/capabilities — a read-only
 * summary of what the Android App UI may surface, so the client doesn't
 * have to probe individual endpoints to decide which tabs to render.
 *
 * Admission: the caller must hold app.login OR at least one of the
 * management capabilities this endpoint reports (any checkout / audit /
 * asset edit / asset create). Everyone else gets 403 — a user with no
 * relevant permission has no business calling an App-only summary.
 *
 * The booleans are UI hints ONLY. Every real action re-authorizes
 * server-side through the same policies; nothing here grants anything.
 */
class MobileCapabilitiesController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $user = auth()->user();

        $capabilities = self::capabilitiesFor($user);

        if (! array_reduce($capabilities, fn (bool $carry, bool $enabled) => $carry || $enabled, false)) {
            return response()->json(
                Helper::formatStandardApiResponse('error', null, trans('general.insufficient_permissions')),
                403,
            );
        }

        return response()->json(Helper::formatStandardApiResponse('success', [
            'request' => $capabilities['request'],
            'approve' => [
                'assets' => $capabilities['approve_assets'],
                'consumables' => $capabilities['approve_consumables'],
                'accessories' => $capabilities['approve_accessories'],
                'components' => $capabilities['approve_components'],
            ],
            'audit' => $capabilities['audit'],
            'asset_edit' => $capabilities['asset_edit'],
            'asset_creation_review' => $capabilities['asset_creation_review'],
        ]));
    }

    /**
     * Compute the capability bit-set for a user. Static so tests (and
     * any future internal caller) can assert against the same source of
     * truth the endpoint uses.
     *
     * @return array<string, bool>
     */
    public static function capabilitiesFor($user): array
    {
        return [
            // BIZ-4's mobile entry permission.
            'request' => Gate::forUser($user)->allows('app.login'),
            // Approve = checkout permission per checkoutable type (the
            // same gate ResolveCheckoutRequestAction enforces on every
            // fulfill call). License rows are legacy (web flow only) and
            // intentionally not reported.
            'approve_assets' => Gate::forUser($user)->allows('checkout', Asset::class),
            'approve_consumables' => Gate::forUser($user)->allows('checkout', Consumable::class),
            'approve_accessories' => Gate::forUser($user)->allows('checkout', Accessory::class),
            'approve_components' => Gate::forUser($user)->allows('checkout', Component::class),
            // Audit drives the App's scan-to-audit tab (API-5 submit gate
            // is app.login + assets.audit).
            'audit' => Gate::forUser($user)->allows('audit', Asset::class),
            // Asset edit whitelist drives the App's field-edit flow.
            'asset_edit' => Gate::forUser($user)->allows('update', Asset::class),
            // Draft review drives API-6 / API-7 (assets.create).
            'asset_creation_review' => Gate::forUser($user)->allows('create', Asset::class),
        ];
    }
}
