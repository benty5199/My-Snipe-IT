<?php

namespace Tests\Feature\Requests;

use App\Actions\CheckoutRequests\CreateCheckoutRequestAction;
use App\Enums\CheckoutRequestState;
use App\Exceptions\DuplicateCheckoutRequest;
use App\Models\Accessory;
use App\Models\Asset;
use App\Models\CheckoutRequest;
use App\Models\Component;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Tests\TestCase;

/**
 * BIZ-1: CreateCheckoutRequestAction carries a Component's target Asset
 * (target_asset_id) and an Accessory/quantity through the request-creation
 * flow while keeping the existing dedup + notification path intact, and
 * returns the created (pending) CheckoutRequest so new flows can surface
 * the new request id (QUICK_SPEC: "该 Action 现返回 bool，Build 须使新
 * 流程取得新申请 ID 且保持既有调用兼容").
 */
class CreateCheckoutRequestActionTest extends TestCase
{
    public function test_component_request_persists_target_asset_id(): void
    {
        $user = User::factory()->create();
        $asset = Asset::factory()->assignedToUser($user)->create();
        $component = Component::factory()->create(['requestable' => true]);

        $this->actingAs($user);
        $created = CreateCheckoutRequestAction::run($component, $user, 2, null, null, null, $asset->id);

        $this->assertInstanceOf(CheckoutRequest::class, $created);
        $this->assertSame(CheckoutRequestState::Pending, $created->state);

        $request = CheckoutRequest::where('requestable_id', $component->id)
            ->where('requestable_type', Component::class)
            ->where('user_id', $user->id)
            ->first();

        $this->assertNotNull($request);
        $this->assertSame($created->id, $request->id);
        $this->assertSame($asset->id, $request->target_asset_id);
        $this->assertSame(2, $request->quantity);
    }

    public function test_component_request_rejects_target_asset_belonging_to_another_user(): void
    {
        $requester = User::factory()->create();
        $other = User::factory()->create();
        $othersAsset = Asset::factory()->assignedToUser($other)->create();
        $component = Component::factory()->create(['requestable' => true]);

        $this->expectException(AuthorizationException::class);

        CreateCheckoutRequestAction::run($component, $requester, 1, null, null, null, $othersAsset->id);
    }

    public function test_component_request_rejects_missing_target_asset(): void
    {
        $user = User::factory()->create();
        $component = Component::factory()->create(['requestable' => true]);

        $this->expectException(AuthorizationException::class);

        CreateCheckoutRequestAction::run($component, $user, 1, null, null, null, 999999);
    }

    public function test_accessory_request_persists_quantity(): void
    {
        $user = User::factory()->create();
        $accessory = Accessory::factory()->create(['requestable' => true]);

        $this->actingAs($user);
        $created = CreateCheckoutRequestAction::run($accessory, $user, 3);

        $this->assertInstanceOf(CheckoutRequest::class, $created);

        $request = CheckoutRequest::where('requestable_id', $accessory->id)
            ->where('requestable_type', Accessory::class)
            ->where('user_id', $user->id)
            ->first();

        $this->assertNotNull($request);
        $this->assertSame($created->id, $request->id);
        $this->assertSame(3, $request->quantity);
        $this->assertNull($request->target_asset_id);
    }

    public function test_action_returns_the_created_pending_request_for_new_callers(): void
    {
        $user = User::factory()->create();
        $asset = Asset::factory()->assignedToUser($user)->create(['requestable' => true]);

        $this->actingAs($user);
        $created = CreateCheckoutRequestAction::run($asset, $user);

        $this->assertInstanceOf(CheckoutRequest::class, $created);
        $this->assertTrue($created->exists);
        $this->assertSame(CheckoutRequestState::Pending, $created->state);
        $this->assertSame($asset->id, $created->requestable_id);
        $this->assertDatabaseHas('checkout_requests', [
            'id' => $created->id,
            'requestable_id' => $asset->id,
            'requestable_type' => Asset::class,
            'user_id' => $user->id,
            'state' => CheckoutRequestState::Pending->value,
        ]);
    }

    public function test_action_persists_explicit_user_without_authenticated_session(): void
    {
        $user = User::factory()->create();
        $accessory = Accessory::factory()->create(['requestable' => true]);

        $created = CreateCheckoutRequestAction::run($accessory, $user);

        $this->assertSame($user->id, $created->user_id);
        $this->assertDatabaseHas('action_logs', [
            'item_id' => $accessory->id,
            'item_type' => Accessory::class,
            'created_by' => $user->id,
            'target_id' => $user->id,
            'action_type' => 'requested',
        ]);
    }

    public function test_duplicate_component_request_is_still_rejected(): void
    {
        $user = User::factory()->create();
        $asset = Asset::factory()->assignedToUser($user)->create();
        $component = Component::factory()->create(['requestable' => true]);

        $this->actingAs($user);
        CreateCheckoutRequestAction::run($component, $user, 1, null, null, null, $asset->id);

        $this->expectException(DuplicateCheckoutRequest::class);

        CreateCheckoutRequestAction::run($component, $user, 1, null, null, null, $asset->id);
    }
}