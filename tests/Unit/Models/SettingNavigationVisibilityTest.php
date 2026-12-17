<?php

namespace Tests\Unit\Models;

use App\Models\Setting;
use Tests\TestCase;

/**
 * DAO-1: settings.navigation_visibility JSON reading — the per-menu-key
 * visibility helper consumed by the navigation renderer.
 */
class SettingNavigationVisibilityTest extends TestCase
{
    private function settingWith(?array $visibility): Setting
    {
        return Setting::factory()->create([
            'navigation_visibility' => $visibility,
        ]);
    }

    public function test_all_keys_visible_when_column_empty(): void
    {
        $setting = $this->settingWith(null);

        $this->assertTrue($setting->isNavigationVisible('hardware'));
        $this->assertTrue($setting->isNavigationVisible('licenses'));
    }

    public function test_explicit_false_hides_that_key_only(): void
    {
        $setting = $this->settingWith([
            'hardware' => false,
            'licenses' => true,
        ]);

        $this->assertFalse($setting->isNavigationVisible('hardware'));
        $this->assertTrue($setting->isNavigationVisible('licenses'));
    }

    public function test_known_true_and_unknown_key_are_visible(): void
    {
        $setting = $this->settingWith(['hardware' => false]);

        $this->assertTrue($setting->isNavigationVisible('new_key_added_later'));
        $this->assertFalse($setting->isNavigationVisible('hardware'));
    }

    public function test_implicit_missing_key_defaults_to_visible(): void
    {
        $setting = $this->settingWith([]);

        $this->assertTrue($setting->isNavigationVisible('accessories'));
    }
}
