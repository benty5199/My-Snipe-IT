<?php

namespace Tests\Unit\Services;

use App\Models\Setting;
use App\Services\NavigationVisibility;
use Tests\TestCase;

/**
 * DAO-2: NavigationVisibility — the stable key registry, the Group
 * capability (permission) mapping, and the settings allowlist read/write.
 */
class NavigationVisibilityTest extends TestCase
{
    private NavigationVisibility $service;

    protected function setUp(): void
    {
        parent::setUp();

        // The service reads Setting::getSettings(), a per-request memo that
        // survives across test methods (it is only reset at app teardown).
        // Drop it so each test starts from the freshly seeded settings row.
        Setting::$_cache = null;

        $this->service = new NavigationVisibility;
    }

    public function test_allowed_keys_returns_registered_key_set(): void
    {
        $keys = $this->service->allowedKeys();

        $this->assertContains('hardware', $keys);
        $this->assertContains('licenses', $keys);
        $this->assertContains('reports', $keys);
        // Settings sub-entries are not individually hideable any more.
        $this->assertNotContains('companies', $keys);
        $this->assertSame(array_keys(NavigationVisibility::KEYS), $keys);
    }

    public function test_every_allowed_key_has_a_permission_mapping(): void
    {
        foreach ($this->service->allowedKeys() as $key) {
            $this->assertNotNull(
                $this->service->requiredPermission($key),
                "Navigation key [{$key}] must map to a permission."
            );
        }
    }

    public function test_required_permission_returns_null_for_unknown_key(): void
    {
        $this->assertNull($this->service->requiredPermission('does-not-exist'));
    }

    public function test_all_visible_when_allowlist_empty(): void
    {
        $this->assertTrue($this->service->isVisible('hardware'));
        $this->assertSame([], $this->service->hiddenKeys());
    }

    public function test_save_hidden_persists_and_hides_only_named_keys(): void
    {
        $this->service->saveHidden(['hardware', 'licenses']);

        $this->assertFalse($this->service->isVisible('hardware'));
        $this->assertFalse($this->service->isVisible('licenses'));
        $this->assertTrue($this->service->isVisible('accessories'));

        $this->assertEqualsCanonicalizing(['hardware', 'licenses'], $this->service->hiddenKeys());

        // Persisted to the settings row for real.
        $stored = Setting::getSettings();
        $this->assertSame(false, $stored->navigation_visibility['hardware']);
        $this->assertSame(true, $stored->navigation_visibility['accessories']);
    }

    public function test_save_hidden_ignores_unknown_keys(): void
    {
        $this->service->saveHidden(['not-a-real-key']);

        // No registered key should have been hidden.
        $this->assertSame([], $this->service->hiddenKeys());
    }

    public function test_resave_restores_previously_hidden_key(): void
    {
        $this->service->saveHidden(['hardware']);
        $this->assertFalse($this->service->isVisible('hardware'));

        $this->service->saveHidden([]);
        $this->assertTrue($this->service->isVisible('hardware'));
        $this->assertSame([], $this->service->hiddenKeys());
    }
}
