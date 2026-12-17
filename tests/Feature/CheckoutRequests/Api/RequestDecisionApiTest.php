<?php

namespace Tests\Feature\CheckoutRequests\Api;

use App\Actions\CheckoutRequests\CreateCheckoutRequestAction;
use App\Models\Accessory;
use App\Models\Asset;
use App\Models\AssetModel;
use App\Models\Component;
use App\Models\Consumable;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * API-3 / API-4 (QUICK_SPEC 接口详细设计):
 *
 * API3: POST /api/v1/requests/{request}/fulfill — approve a pending
 *       request by id and deliver the whole remaining quantity in one
 *       atomic transaction. quantity is decided by remainingQuantity(),
 *       never by the client.
 * API4: POST /api/v1/requests/{request}/reject — cancel a pending
 *       request by id with a mandatory reason, decrementing the Asset
 *       requests_counter symmetrically.
 *
 * Both map action exceptions onto real HTTP codes: 403 permission /
 * 404 missing request / 409 already-processed or stock conflict /
 * 422 legacy AssetModel + License requests (web flow) and bad input.
 */
class RequestDecisionApiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    private function approverWithPermissions(array $permissions): User
    {
        $user = User::factory()->create();
        $user->forceFill(['permissions' => json_encode($permissions)])->save();

        return $user->fresh();
    }

    // ---------------------------------------------------------------
    // API3: fulfill
    // ---------------------------------------------------------------

    public function test_fulfill_delivers_whole_quantity_and_returns_fulfilled_payload()
    {
        $requester = User::factory()->create();
        $approver = $this->approverWithPermissions(['accessories.checkout' => 1]);
        $accessory = Accessory::factory()->create(['requestable' => true, 'qty' => 10]);
        $request = CreateCheckoutRequestAction::run($accessory, $requester, 3);

        $this->actingAsForApi($approver)
            ->postJson(route('api.requests.fulfill', $request->id), ['note' => '已交付'])
            ->assertOk()
            ->assertStatusMessageIs('success')
            ->assertJsonPath('payload.request_id', $request->id)
            ->assertJsonPath('payload.state', 'fulfilled')
            ->assertJsonPath('payload.fulfilled_quantity', 3);

        $this->assertNotNull($request->fresh()->checkout_actionlog_id, 'Fulfillment must link the checkout actionlog.');
        $this->assertEquals(3, $request->fresh()->fulfilled_quantity);
        $this->assertEquals(7, $accessory->fresh()->numRemaining());
    }

    public function test_fulfill_without_checkout_permission_returns_403()
    {
        $requester = User::factory()->create();
        $plainUser = User::factory()->create();
        $accessory = Accessory::factory()->create(['requestable' => true, 'qty' => 10]);
        $request = CreateCheckoutRequestAction::run($accessory, $requester, 1);

        $this->actingAsForApi($plainUser)
            ->postJson(route('api.requests.fulfill', $request->id))
            ->assertStatus(403)
            ->assertStatusMessageIs('error');

        $this->assertEquals('pending', $request->fresh()->state->value);
    }

    public function test_fulfill_missing_request_returns_404()
    {
        $approver = $this->approverWithPermissions(['superuser' => 1]);

        $this->actingAsForApi($approver)
            ->postJson(route('api.requests.fulfill', 99999999), ['note' => 'x'])
            ->assertStatus(404)
            ->assertStatusMessageIs('error');
    }

    public function test_fulfill_already_processed_request_returns_409()
    {
        $requester = User::factory()->create();
        $approver = $this->approverWithPermissions(['accessories.checkout' => 1]);
        $accessory = Accessory::factory()->create(['requestable' => true, 'qty' => 10]);
        $request = CreateCheckoutRequestAction::run($accessory, $requester, 1);

        $this->actingAsForApi($approver)
            ->postJson(route('api.requests.fulfill', $request->id))
            ->assertOk();

        $this->actingAsForApi($approver)
            ->postJson(route('api.requests.fulfill', $request->id))
            ->assertStatus(409)
            ->assertStatusMessageIs('error');
    }

    public function test_fulfill_legacy_asset_model_request_returns_422()
    {
        $requester = User::factory()->create();
        $approver = $this->approverWithPermissions(['superuser' => 1]);
        $model = AssetModel::factory()->create(['requestable' => true]);
        $request = CreateCheckoutRequestAction::run($model, $requester);

        $this->actingAsForApi($approver)
            ->postJson(route('api.requests.fulfill', $request->id))
            ->assertStatus(422)
            ->assertStatusMessageIs('error');

        $this->assertEquals('pending', $request->fresh()->state->value);
    }

    public function test_fulfill_insufficient_stock_returns_409_and_keeps_request_pending()
    {
        // Request-time flow never reserves stock; approval is the final
        // judge. A request for 5 against 1 remaining must 409 and stay
        // pending so the admin can replenish and approve later.
        $requester = User::factory()->create();
        $approver = $this->approverWithPermissions(['accessories.checkout' => 1]);
        $accessory = Accessory::factory()->create(['requestable' => true, 'qty' => 1]);
        $request = CreateCheckoutRequestAction::run($accessory, $requester, 5);

        $this->actingAsForApi($approver)
            ->postJson(route('api.requests.fulfill', $request->id))
            ->assertStatus(409)
            ->assertStatusMessageIs('error');

        $this->assertEquals('pending', $request->fresh()->state->value);
        $this->assertEquals(1, $accessory->fresh()->numRemaining());
    }

    public function test_fulfill_component_request_delivers_to_target_asset()
    {
        $requester = User::factory()->create();
        $approver = $this->approverWithPermissions(['components.checkout' => 1]);
        $targetAsset = Asset::factory()->create([
            'assigned_to' => $requester->id,
            'assigned_type' => User::class,
        ]);
        $component = Component::factory()->create(['requestable' => true, 'qty' => 10]);
        $request = CreateCheckoutRequestAction::run($component, $requester, 2, null, null, null, $targetAsset->id);

        $this->actingAsForApi($approver)
            ->postJson(route('api.requests.fulfill', $request->id))
            ->assertOk()
            ->assertStatusMessageIs('success')
            ->assertJsonPath('payload.fulfilled_quantity', 2);

        $this->assertEquals(
            1,
            $targetAsset->fresh()->components()->where('components.id', $component->id)->count(),
            'Component must be attached to the target asset.'
        );
    }

    public function test_fulfill_legacy_component_request_without_target_returns_409()
    {
        // Historical component rows have no target asset; whole-order
        // fulfillment can't pick an asset for the requester, so the call
        // is a conflict pointing the admin back to the web flow.
        $requester = User::factory()->create();
        $approver = $this->approverWithPermissions(['components.checkout' => 1]);
        $component = Component::factory()->create(['requestable' => true, 'qty' => 10]);
        $request = CreateCheckoutRequestAction::run($component, $requester);

        $this->actingAsForApi($approver)
            ->postJson(route('api.requests.fulfill', $request->id))
            ->assertStatus(409)
            ->assertStatusMessageIs('error');
    }

    // ---------------------------------------------------------------
    // API4: reject
    // ---------------------------------------------------------------

    public function test_reject_requires_reason()
    {
        $requester = User::factory()->create();
        $approver = $this->approverWithPermissions(['accessories.checkout' => 1]);
        $accessory = Accessory::factory()->create(['requestable' => true, 'qty' => 10]);
        $request = CreateCheckoutRequestAction::run($accessory, $requester, 1);

        $this->actingAsForApi($approver)
            ->postJson(route('api.requests.reject', $request->id))
            ->assertStatus(422)
            ->assertStatusMessageIs('error');

        $this->actingAsForApi($approver)
            ->postJson(route('api.requests.reject', $request->id), ['reason' => str_repeat('x', 1001)])
            ->assertStatus(422)
            ->assertStatusMessageIs('error');

        $this->assertEquals('pending', $request->fresh()->state->value);
    }

    public function test_reject_cancels_request_and_returns_canceled_payload()
    {
        $requester = User::factory()->create();
        $approver = $this->approverWithPermissions(['accessories.checkout' => 1]);
        $accessory = Accessory::factory()->create(['requestable' => true, 'qty' => 10]);
        $request = CreateCheckoutRequestAction::run($accessory, $requester, 2);

        $this->actingAsForApi($approver)
            ->postJson(route('api.requests.reject', $request->id), ['reason' => '需求不符合'])
            ->assertOk()
            ->assertStatusMessageIs('success')
            ->assertJsonPath('payload.request_id', $request->id)
            ->assertJsonPath('payload.state', 'canceled');

        $fresh = $request->fresh();
        $this->assertEquals('canceled', $fresh->state->value);
        $this->assertNotNull($fresh->canceled_at);
        $this->assertEquals($approver->id, $fresh->resolved_by);
        $this->assertEquals('需求不符合', $fresh->resolution_note);
    }

    public function test_reject_asset_request_decrements_requests_counter()
    {
        $requester = User::factory()->create();
        $approver = $this->approverWithPermissions(['assets.checkout' => 1]);
        $asset = Asset::factory()->requestable()->create(['requests_counter' => 0]);
        $request = CreateCheckoutRequestAction::run($asset, $requester);

        $this->assertEquals(1, $asset->fresh()->requests_counter);

        $this->actingAsForApi($approver)
            ->postJson(route('api.requests.reject', $request->id), ['reason' => '资产受限'])
            ->assertOk()
            ->assertStatusMessageIs('success');

        $this->assertEquals(0, $asset->fresh()->requests_counter);
    }

    public function test_reject_already_canceled_returns_409()
    {
        $requester = User::factory()->create();
        $approver = $this->approverWithPermissions(['accessories.checkout' => 1]);
        $accessory = Accessory::factory()->create(['requestable' => true, 'qty' => 10]);
        $request = CreateCheckoutRequestAction::run($accessory, $requester, 1);

        $this->actingAsForApi($approver)
            ->postJson(route('api.requests.reject', $request->id), ['reason' => '第一次拒绝'])
            ->assertOk();

        $this->actingAsForApi($approver)
            ->postJson(route('api.requests.reject', $request->id), ['reason' => '第二次拒绝'])
            ->assertStatus(409)
            ->assertStatusMessageIs('error');

        $this->assertEquals('第一次拒绝', $request->fresh()->resolution_note);
    }

    public function test_reject_without_checkout_permission_returns_403()
    {
        $requester = User::factory()->create();
        $plainUser = User::factory()->create();
        $consumable = Consumable::factory()->create(['requestable' => true, 'qty' => 10]);
        $request = CreateCheckoutRequestAction::run($consumable, $requester, 1);

        $this->actingAsForApi($plainUser)
            ->postJson(route('api.requests.reject', $request->id), ['reason' => 'nope'])
            ->assertStatus(403)
            ->assertStatusMessageIs('error');

        $this->assertEquals('pending', $request->fresh()->state->value);
    }

    public function test_reject_missing_request_returns_404()
    {
        $approver = $this->approverWithPermissions(['superuser' => 1]);

        $this->actingAsForApi($approver)
            ->postJson(route('api.requests.reject', 99999999), ['reason' => 'x'])
            ->assertStatus(404)
            ->assertStatusMessageIs('error');
    }
}
