<?php

namespace App\Services;

use App\Models\Setting;

/**
 * NavigationVisibility centrally registers the stable navigation keys, maps
 * each to the Group/capability permission that gates it, and reads the
 * site-level allowlist stored in settings.navigation_visibility.
 *
 * The point of this service is to keep the key set and the "which Group
 * permission unlocks which menu entry" mapping in one place, so Blade and the
 * navigation settings screen never parse the settings JSON themselves.
 *
 * There are two independent gates combined by callers:
 *   - capability: the permission a user needs (via User::hasAccess()) to be
 *     allowed to see the entry at all. See requiredPermission().
 *   - allowlist:   a site-wide on/off switch an admin controls from the
 *     settings screen. See isVisible().
 *
 * Hiding an entry is a UI-only change and never a substitute for the
 * permission/Policy checks that enforce access server-side.
 */
class NavigationVisibility
{
    /**
     * Stable menu-key => required permission mapping.
     *
     * Key names are fixed identifiers used by both the allowlist JSON and the
     * navigation renderer, so do not rename them without a storage migration.
     * The permission is the "view" capability for the entry's resource; a
     * superuser always passes because User::hasAccess() short-circuits.
     *
     * Only top-level (main) sidebar entries are registered here. The
     * sub-entries under the admin Settings menu are intentionally not
     * individually hideable: hiding the parent "settings" entry is enough,
     * and per-sub-entry switches would just fragment the admin menu.
     */
    public const KEYS = [
        'dashboard' => 'admin',
        'hardware' => 'assets.view',
        'maintenances' => 'assets.view',
        'approvals' => 'assets.create',
        'licenses' => 'licenses.view',
        'accessories' => 'accessories.view',
        'consumables' => 'consumables.view',
        'components' => 'components.view',
        'kits' => 'kits.view',
        'users' => 'users.view',
        'calendar' => 'users.view',
        'import' => 'import',
        'settings' => 'backend.interact',
        'reports' => 'reports.view',
        'pending_requests' => 'assets.checkout',
        'requestable' => 'assets.view.requestable',
    ];

    /**
     * The settings row backing the allowlist. Falls back to the cached
     * singleton so callers can use the service without wiring a model.
     */
    private function settings(): Setting
    {
        return Setting::getSettings() ?? new Setting;
    }

    /**
     * The full, ordered list of registered navigation keys.
     *
     * @return array<int, string>
     */
    public function allowedKeys(): array
    {
        return array_keys(static::KEYS);
    }

    /**
     * The Group/permission capability that gates a navigation key.
     *
     * Returns null for an unknown key so callers treat it as "not a managed
     * navigation entry" rather than guessing a permission.
     */
    public function requiredPermission(string $key): ?string
    {
        return static::KEYS[$key] ?? null;
    }

    /**
     * Whether a navigation key passes the site-level allowlist.
     *
     * Delegates to Setting::isNavigationVisible(): an empty/unset allowlist
     * shows everything (legacy default), an explicit false hides the entry,
     * and an unknown key (not in KEYS) is treated as visible so a key added
     * later never silently disappears while an admin is mid-config.
     */
    public function isVisible(string $key): bool
    {
        return $this->settings()->isNavigationVisible($key);
    }

    /**
     * Keys currently hidden by the site-level allowlist.
     *
     * @return array<int, string>
     */
    public function hiddenKeys(): array
    {
        $hidden = [];
        foreach ($this->allowedKeys() as $key) {
            if (! $this->isVisible($key)) {
                $hidden[] = $key;
            }
        }

        return $hidden;
    }

    /**
     * Persist the site-level allowlist. The provided keys are hidden; every
     * other registered key is explicitly shown (true). Passing the full key
     * set keeps the stored JSON self-describing and stable over saves.
     *
     * Writing to settings.navigation_visibility is a plain attribute save, not
     * mass assignment, so the column does not need to be in $fillable.
     *
     * @param  array<int, string>  $keys  keys to hide (unknown keys are ignored)
     */
    public function saveHidden(array $keys): void
    {
        $cols = [];
        foreach ($this->allowedKeys() as $key) {
            $cols[$key] = ! in_array($key, $keys, true);
        }

        $settings = $this->settings();
        $settings->navigation_visibility = $cols;
        $settings->save();
    }
}
