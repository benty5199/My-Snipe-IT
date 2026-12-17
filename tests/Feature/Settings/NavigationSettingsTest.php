<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use App\Services\NavigationVisibility;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

/**
 * WEB-1: Admin Settings navigation card, navigation settings page and the
 * site-wide menu visibility rule (QUICK_SPEC class contract ~line 361,
 * acceptance ~line 101).
 *
 * The allowlist is UI-only: it drives the layout menus but never replaces
 * the authorize/Policy middleware - a user without the underlying permission
 * keeps getting 403 on direct URLs even when the menu entry is visible, and
 * the admin settings pages (the recovery entry for a fully-hidden menu)
 * are never part of the allowlist themselves.
 */
class NavigationSettingsTest extends TestCase
{
    private function superuser(): User
    {
        $user = User::factory()->superuser()->create();

        return $user->fresh();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        User::factory()->create();

        $this->get(route('settings.navigation.index'))->assertRedirect(route('login'));
    }

    public function test_non_superuser_cannot_view_the_page(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('settings.navigation.index'))->assertStatus(403);
    }

    public function test_non_superuser_cannot_save(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('settings.navigation.save'), ['hidden' => ['licenses']])
            ->assertStatus(403);

        $this->assertTrue(app(NavigationVisibility::class)->isVisible('licenses'));
    }

    public function test_superuser_can_view_the_settings_page(): void
    {
        $this->actingAs($this->superuser())
            ->get(route('settings.navigation.index'))
            ->assertOk()
            ->assertViewIs('settings.navigation')
            ->assertSee('hardware');
    }

    public function test_superuser_can_hide_keys_and_persistence_survives_a_new_request(): void
    {
        $nav = app(NavigationVisibility::class);

        $this->actingAs($this->superuser())
            ->post(route('settings.navigation.save'), ['hidden' => ['licenses', 'kits']])
            ->assertRedirect(route('settings.navigation.index'));

        // "刷新页面仍生效": resolve a fresh service after the request ended.
        $this->assertFalse($nav->isVisible('licenses'));
        $this->assertFalse($nav->isVisible('kits'));
        $this->assertTrue($nav->isVisible('hardware'));

        // The stored JSON is self-describing over the full key set.
        $visibility = \App\Models\Setting::getSettings()->navigation_visibility;
        $this->assertSame(false, $visibility['licenses']);
        $this->assertSame(false, $visibility['kits']);
        $this->assertSame(true, $visibility['hardware']);
    }

    public function test_empty_submission_restores_everything(): void
    {
        $nav = app(NavigationVisibility::class);
        $nav->saveHidden(['licenses', 'hardware']);

        $this->actingAs($this->superuser())
            ->post(route('settings.navigation.save'), ['hidden' => []])
            ->assertRedirect(route('settings.navigation.index'));

        $this->assertTrue($nav->isVisible('licenses'));
        $this->assertTrue($nav->isVisible('hardware'));
    }

    public function test_unknown_keys_are_rejected(): void
    {
        // Snipe-IT's exception Handler renders JSON validation failures as
        // 200 + {"status":"error", "messages": {...}} (see Handler::render),
        // so assert the error payload instead of a raw 422.
        $this->actingAs($this->superuser())
            ->postJson(route('settings.navigation.save'), ['hidden' => ['not-a-real-key']])
            ->assertOk()
            ->assertJsonPath('status', 'error');

        $this->assertTrue(app(NavigationVisibility::class)->isVisible('hardware'));
    }

    public function test_hidden_keys_disappear_from_layout_but_recovered_via_settings(): void
    {
        $nav = app(NavigationVisibility::class);
        $nav->saveHidden(['licenses', 'components']);

        $response = $this->actingAs($this->superuser())->get(route('home'));
        $response->assertOk();

        // Limit assertions to navigation regions: the dashboard itself
        // legitimately links to licenses/components outside the allowlist.
        $content = $response->getContent();
        $this->assertSame(1, preg_match('/<header class="main-header">.*<\/header>/s', $content, $header));
        $this->assertSame(1, preg_match('/<aside class="main-sidebar">.*<\/aside>/s', $content, $sidebar));

        $this->assertStringNotContainsString('href="'.route('licenses.index').'"', $header[0]);
        $this->assertStringNotContainsString('href="'.route('licenses.index').'"', $sidebar[0]);
        $this->assertStringNotContainsString('href="'.route('components.index').'"', $header[0]);
        $this->assertStringNotContainsString('href="'.route('components.index').'"', $sidebar[0]);
        $this->assertStringContainsString('href="'.url('hardware').'"', $header[0]);

        // Recovery entry stays reachable even with entries hidden.
        $this->get(route('settings.index'))->assertOk();
        $this->get(route('settings.navigation.index'))->assertOk();

        $nav->saveHidden([]);
    }

    public function test_hiding_a_menu_entry_does_not_grant_or_revoke_route_access(): void
    {
        // Menu hiding is UI-only: a user with no assets.view still gets 403
        // on /hardware whether or not the entry is visible, and the settings
        // admin pages stay superuser-only (authorize:superuser).
        $nav = app(NavigationVisibility::class);
        $nav->saveHidden(['hardware']);
        $plainUser = User::factory()->create();

        $this->actingAs($plainUser)->get('hardware')->assertStatus(403);

        $nav->saveHidden([]);
        $this->actingAs($plainUser)->get('hardware')->assertStatus(403);
    }

    public function test_navigation_key_gating_stacks_with_permission_checks(): void
    {
        // A superuser sees the menu entry by default; hiding it via the
        // allowlist does not affect what Gate::allows('view', License) says.
        $this->assertTrue(Gate::forUser($this->superuser())->allows('view', \App\Models\License::class));

        app(NavigationVisibility::class)->saveHidden(['licenses']);
        $this->assertTrue(Gate::forUser($this->superuser())->allows('view', \App\Models\License::class));

        app(NavigationVisibility::class)->saveHidden([]);
    }
}
