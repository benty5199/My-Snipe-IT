<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateNavigationSettingsRequest;
use App\Services\NavigationVisibility;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * WEB-1: superuser-only screen for the site-wide navigation allowlist
 * (QUICK_SPEC class contract ~line 361: `index(): View`;
 * `update(UpdateNavigationSettingsRequest $request): RedirectResponse`).
 *
 * Reads and persists through NavigationVisibility only - neither this
 * controller nor the Blade view ever parses the settings JSON directly.
 * The allowlist is purely UI: hiding an entry never changes what the
 * authorize middleware or the Policies enforce.
 */
class NavigationSettingsController extends Controller
{
    public function __construct(private NavigationVisibility $navigation) {}

    /**
     * Show the navigation visibility settings page: every registered
     * stable key with its current checked/hidden state.
     */
    public function index(): View
    {
        $entries = [];
        foreach ($this->navigation->allowedKeys() as $key) {
            $entries[] = [
                'key' => $key,
                'label' => $this->labelFor($key),
                'visible' => $this->navigation->isVisible($key),
            ];
        }

        return view('settings/navigation', [
            'entries' => $entries,
        ]);
    }

    /**
     * Persist the allowlist. Keys present in `hidden` get hidden; every
     * other registered key is explicitly written as visible so the
     * stored JSON stays self-describing. An absent/empty `hidden`
     * restores the full default menu.
     */
    public function update(UpdateNavigationSettingsRequest $request): RedirectResponse
    {
        $this->navigation->saveHidden($request->input('hidden', []));

        return redirect()->route('settings.navigation.index')
            ->with('success', trans('admin/settings/message.update.success'));
    }

    /**
     * Human label for a stable key, reusing the same translations the
     * layout menus render so the settings screen and the sidebar can
     * never drift apart.
     */
    private function labelFor(string $key): string
    {
        // Matches the entry labels used in layouts/default.blade.php.
        $labels = [
            'dashboard' => trans('general.dashboard'),
            'hardware' => trans('general.assets'),
            'maintenances' => trans('general.maintenances'),
            'approvals' => '审批',
            'licenses' => trans('general.licenses'),
            'accessories' => trans('general.accessories'),
            'consumables' => trans('general.consumables'),
            'components' => trans('general.components'),
            'kits' => trans('general.kits'),
            'users' => trans('general.people'),
            'calendar' => trans('general.calendar'),
            'import' => trans('general.import'),
            'settings' => trans('general.settings'),
            'reports' => trans('general.reports'),
            'pending_requests' => trans('general.pending_requests'),
            'requestable' => trans('general.requestable_items'),
        ];

        return $labels[$key] ?? $key;
    }
}
