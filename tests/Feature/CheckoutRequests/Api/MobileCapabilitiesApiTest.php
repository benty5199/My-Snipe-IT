<?php

namespace Tests\Feature\CheckoutRequests\Api;

use App\Models\User;
use Tests\TestCase;

/**
 * API-8 (QUICK_SPEC 接口详细设计):
 *
 * GET /api/v1/mobile/capabilities — read-only summary of what the App UI
 * may surface, keyed for an Android client: request (app.login), approve
 * per checkoutable type, audit, asset_edit and asset_creation_review.
 * The endpoint admits a caller holding app.login OR any of the
 * management capabilities it reports; everyone else gets 403. Every real
 * action re-authorizes server-side — the booleans are UI hints only.
 */
class MobileCapabilitiesApiTest extends TestCase
{
    private function userWithPermissions(array $permissions): User
    {
        $user = User::factory()->create();
        $user->forceFill(['permissions' => json_encode($permissions)])->save();

        return $user->fresh();
    }

    public function test_capabilities_unauthenticated_returns_401()
    {
        User::factory()->create();

        $this->getJson(route('api.mobile.capabilities'))
            ->assertStatus(401);
    }

    public function test_capabilities_for_superuser_reports_everything_enabled()
    {
        $superuser = User::factory()->superuser()->create();

        $this->actingAsForApi($superuser)
            ->getJson(route('api.mobile.capabilities'))
            ->assertOk()
            ->assertStatusMessageIs('success')
            ->assertJsonPath('payload.request', true)
            ->assertJsonPath('payload.approve.assets', true)
            ->assertJsonPath('payload.approve.accessories', true)
            ->assertJsonPath('payload.approve.consumables', true)
            ->assertJsonPath('payload.approve.components', true)
            ->assertJsonPath('payload.audit', true)
            ->assertJsonPath('payload.asset_edit', true)
            ->assertJsonPath('payload.asset_creation_review', true);
    }

    public function test_capabilities_for_pure_app_user_reports_request_only()
    {
        $pureAppUser = $this->userWithPermissions(['app.login' => 1]);

        $this->actingAsForApi($pureAppUser)
            ->getJson(route('api.mobile.capabilities'))
            ->assertOk()
            ->assertStatusMessageIs('success')
            ->assertJsonPath('payload.request', true)
            ->assertJsonPath('payload.approve.assets', false)
            ->assertJsonPath('payload.approve.accessories', false)
            ->assertJsonPath('payload.approve.consumables', false)
            ->assertJsonPath('payload.approve.components', false)
            ->assertJsonPath('payload.audit', false)
            ->assertJsonPath('payload.asset_edit', false)
            ->assertJsonPath('payload.asset_creation_review', false);
    }

    public function test_capabilities_for_approver_without_app_login_still_admitted()
    {
        // "Bearer + app.login 或管理权限": an approver who never got the
        // app.login grant still gets a payload (all-false request flag),
        // because the approve capability itself admits them.
        $approver = $this->userWithPermissions(['accessories.checkout' => 1]);

        $this->actingAsForApi($approver)
            ->getJson(route('api.mobile.capabilities'))
            ->assertOk()
            ->assertJsonPath('payload.request', false)
            ->assertJsonPath('payload.approve.accessories', true)
            ->assertJsonPath('payload.approve.assets', false);
    }

    public function test_capabilities_for_auditor_reports_audit_flag()
    {
        $auditor = $this->userWithPermissions(['assets.audit' => 1]);

        $this->actingAsForApi($auditor)
            ->getJson(route('api.mobile.capabilities'))
            ->assertOk()
            ->assertJsonPath('payload.request', false)
            ->assertJsonPath('payload.audit', true)
            ->assertJsonPath('payload.asset_creation_review', false);
    }

    public function test_capabilities_for_user_without_any_capability_returns_403()
    {
        $plainUser = User::factory()->create();

        $this->actingAsForApi($plainUser)
            ->getJson(route('api.mobile.capabilities'))
            ->assertStatus(403)
            ->assertStatusMessageIs('error');
    }
}
