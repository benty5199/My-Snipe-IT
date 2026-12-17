<?php

namespace Tests\Feature\CheckoutRequests\Api;

use App\Models\Accessory;
use App\Models\Asset;
use App\Models\Component;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * API-1 / API-2 (QUICK_SPEC 接口详细设计):
 *
 * API1: POST /api/v1/account/request/accessory/{accessory} — self-service
 *       accessory request gated on app.login, accepting {quantity, notes}.
 * API2: POST /api/v1/account/request/component/{component} — extension of
 *       the existing component request endpoint, accepting
 *       {target_asset_id, quantity, notes} while historical callers that
 *       post no target stay working (web flow fulfills those).
 *
 * Success responses must carry payload {request_id, state:"pending"}; new
 * endpoints return real HTTP error codes (401/403/404/409/422) instead of
 * the legacy HTTP-200 error envelope.
 */
class AccessoryComponentRequestApiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    private function userWithPermissions(array $permissions): User
    {
        $user = User::factory()->create();
        $user->forceFill(['permissions' => json_encode($permissions)])->save();

        return $user->fresh();
    }

    // ---------------------------------------------------------------
    // API1: accessory request endpoint
    // ---------------------------------------------------------------

    public function test_accessory_request_unauthenticated_returns_401()
    {
        $accessory = Accessory::factory()->create(['requestable' => true]);

        $this->postJson(route('api.accessories.requests.store', $accessory), ['quantity' => 1])
            ->assertStatus(401);
    }

    public function test_accessory_request_without_app_login_returns_403()
    {
        $user = User::factory()->create();
        $accessory = Accessory::factory()->create(['requestable' => true, 'qty' => 10]);

        $this->actingAsForApi($user)
            ->postJson(route('api.accessories.requests.store', $accessory), ['quantity' => 1])
            ->assertStatus(403)
            ->assertStatusMessageIs('error');
    }

    public function test_accessory_request_creates_pending_request_with_quantity_and_notes()
    {
        $user = $this->userWithPermissions(['app.login' => 1]);
        $accessory = Accessory::factory()->create(['requestable' => true, 'qty' => 10]);

        $response = $this->actingAsForApi($user)
            ->postJson(route('api.accessories.requests.store', $accessory), [
                'quantity' => 3,
                'notes' => '外设套装',
            ])
            ->assertOk()
            ->assertStatusMessageIs('success')
            ->assertJsonPath('payload.state', 'pending');

        $row = \App\Models\CheckoutRequest::where('requestable_type', Accessory::class)
            ->where('requestable_id', $accessory->id)
            ->where('user_id', $user->id)
            ->first();

        $this->assertNotNull($row, 'Accessory request row was not created.');
        $response->assertJsonPath('payload.request_id', $row->id);
        $this->assertEquals(3, $row->quantity);
        $this->assertEquals('外设套装', $row->notes);
        $this->assertEquals('pending', $row->state->value);
    }

    public function test_accessory_request_defaults_quantity_to_one()
    {
        $user = $this->userWithPermissions(['app.login' => 1]);
        $accessory = Accessory::factory()->create(['requestable' => true, 'qty' => 10]);

        $this->actingAsForApi($user)
            ->postJson(route('api.accessories.requests.store', $accessory))
            ->assertOk()
            ->assertStatusMessageIs('success');

        $row = \App\Models\CheckoutRequest::where('requestable_type', Accessory::class)
            ->where('requestable_id', $accessory->id)
            ->where('user_id', $user->id)
            ->first();

        $this->assertEquals(1, $row->quantity);
        $this->assertNull($row->notes);
    }

    public function test_accessory_request_quantity_zero_returns_422()
    {
        $user = $this->userWithPermissions(['app.login' => 1]);
        $accessory = Accessory::factory()->create(['requestable' => true, 'qty' => 10]);

        $this->actingAsForApi($user)
            ->postJson(route('api.accessories.requests.store', $accessory), ['quantity' => 0])
            ->assertStatus(422)
            ->assertStatusMessageIs('error');

        $this->assertEquals(
            0,
            \App\Models\CheckoutRequest::where('requestable_type', Accessory::class)
                ->where('requestable_id', $accessory->id)
                ->count(),
            'Invalid quantity must not create a request row.'
        );
    }

    public function test_accessory_request_non_requestable_returns_403()
    {
        $user = $this->userWithPermissions(['app.login' => 1]);
        $accessory = Accessory::factory()->create(['requestable' => false, 'qty' => 10]);

        $this->actingAsForApi($user)
            ->postJson(route('api.accessories.requests.store', $accessory), ['quantity' => 1])
            ->assertStatus(403)
            ->assertStatusMessageIs('error');
    }

    public function test_accessory_request_duplicate_returns_409()
    {
        $user = $this->userWithPermissions(['app.login' => 1]);
        $accessory = Accessory::factory()->create(['requestable' => true, 'qty' => 10]);

        $this->actingAsForApi($user)
            ->postJson(route('api.accessories.requests.store', $accessory), ['quantity' => 1])
            ->assertOk();

        $this->actingAsForApi($user)
            ->postJson(route('api.accessories.requests.store', $accessory), ['quantity' => 2])
            ->assertStatus(409)
            ->assertStatusMessageIs('error');
    }

    public function test_accessory_request_missing_accessory_returns_404()
    {
        $user = $this->userWithPermissions(['app.login' => 1]);

        $this->actingAsForApi($user)
            ->postJson(route('api.accessories.requests.store', 99999999), ['quantity' => 1])
            ->assertStatus(404)
            ->assertStatusMessageIs('error');
    }

    // ---------------------------------------------------------------
    // API2: component request endpoint extension
    // ---------------------------------------------------------------

    public function test_component_request_accepts_target_asset_quantity_and_notes()
    {
        $user = $this->userWithPermissions(['app.login' => 1]);
        $targetAsset = Asset::factory()->create([
            'assigned_to' => $user->id,
            'assigned_type' => User::class,
        ]);
        $component = Component::factory()->create(['requestable' => true, 'qty' => 10]);

        $this->actingAsForApi($user)
            ->postJson(route('api.components.requests.store', $component), [
                'target_asset_id' => $targetAsset->id,
                'quantity' => 2,
                'notes' => '更换内存',
            ])
            ->assertOk()
            ->assertStatusMessageIs('success')
            ->assertJsonPath('payload.state', 'pending');

        $row = \App\Models\CheckoutRequest::where('requestable_type', Component::class)
            ->where('requestable_id', $component->id)
            ->where('user_id', $user->id)
            ->first();

        $this->assertNotNull($row, 'Component request row was not created.');
        $this->assertEquals($targetAsset->id, $row->target_asset_id);
        $this->assertEquals(2, $row->quantity);
        $this->assertEquals('更换内存', $row->notes);
    }

    public function test_component_request_target_not_owned_by_requester_returns_403()
    {
        $user = $this->userWithPermissions(['app.login' => 1]);
        $stranger = User::factory()->create();
        $strangersAsset = Asset::factory()->create([
            'assigned_to' => $stranger->id,
            'assigned_type' => User::class,
        ]);
        $component = Component::factory()->create(['requestable' => true, 'qty' => 10]);

        $this->actingAsForApi($user)
            ->postJson(route('api.components.requests.store', $component), [
                'target_asset_id' => $strangersAsset->id,
                'quantity' => 1,
            ])
            ->assertStatus(403)
            ->assertStatusMessageIs('error');
    }

    public function test_component_request_legacy_payload_without_target_still_works()
    {
        // Historical web / third-party callers post no target asset; the
        // request must still be accepted (fulfillment happens via web).
        $user = User::factory()->create();
        $component = Component::factory()->create(['requestable' => true, 'qty' => 10]);

        $this->actingAsForApi($user)
            ->postJson(route('api.components.requests.store', $component))
            ->assertOk()
            ->assertStatusMessageIs('success');

        $row = \App\Models\CheckoutRequest::where('requestable_type', Component::class)
            ->where('requestable_id', $component->id)
            ->where('user_id', $user->id)
            ->first();

        $this->assertNotNull($row);
        $this->assertNull($row->target_asset_id);
        $this->assertEquals(1, $row->quantity);
    }

    public function test_component_request_quantity_zero_returns_422()
    {
        $user = User::factory()->create();
        $component = Component::factory()->create(['requestable' => true, 'qty' => 10]);

        $this->actingAsForApi($user)
            ->postJson(route('api.components.requests.store', $component), ['quantity' => 0])
            ->assertStatus(422)
            ->assertStatusMessageIs('error');
    }

    public function test_component_request_duplicate_returns_409()
    {
        $user = User::factory()->create();
        $component = Component::factory()->create(['requestable' => true, 'qty' => 10]);

        $this->actingAsForApi($user)
            ->postJson(route('api.components.requests.store', $component))
            ->assertOk();

        $this->actingAsForApi($user)
            ->postJson(route('api.components.requests.store', $component), ['quantity' => 1])
            ->assertStatus(409)
            ->assertStatusMessageIs('error');
    }
}
