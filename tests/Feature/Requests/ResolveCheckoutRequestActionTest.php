<?php

namespace Tests\Feature\Requests;

use App\Actions\CheckoutRequests\CreateCheckoutRequestAction;
use App\Actions\CheckoutRequests\ResolveCheckoutRequestAction;
use App\Enums\CheckoutRequestState;
use App\Exceptions\CheckoutNotAllowed;
use App\Exceptions\InvalidCheckoutRequestTransition;
use App\Models\Accessory;
use App\Models\Asset;
use App\Models\Component;
use App\Models\Consumable;
use App\Models\CheckoutRequest;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * BIZ-2: ResolveCheckoutRequestAction implements the "approve = one
 * atomic whole-order fulfillment" / "reject = cancel with reason"
 * decisions against a CheckoutRequest id (QUICK_SPEC: 事务内锁定请求
 * 及库存，核查对应 checkout 权限、目标用户、Component 目标 Asset、
 * FMCS、余量及幂等性；库存不足保持 pending，不得部分发放).
 *
 * The per-type checkout writes mirror the exact in-transaction write
 * cores of the existing web checkout controllers (asset checkOut(),
 * accessory checkout rows, consumable pivot rows, component pivot
 * row), so behavior stays identical to the admin UI flows.
 */
class ResolveCheckoutRequestActionTest extends TestCase
{
    /* ----------------------------------------------------------------
     * fulfill — happy paths (one per requestable type)
     * ---------------------------------------------------------------- */

    public function test_fulfill_asset_request_checks_out_asset_to_requester(): void
    {
        $requester = User::factory()->create();
        $reviewer = User::factory()->superuser()->create();
        $asset = Asset::factory()->create(['requestable' => true]);

        $this->actingAs($requester);
        $request = CreateCheckoutRequestAction::run($asset, $requester);
        $this->actingAs($reviewer);

        $resolved = ResolveCheckoutRequestAction::fulfill($request, $reviewer, 'approved via app');

        $this->assertSame(CheckoutRequestState::Fulfilled, $resolved->state);
        $this->assertSame('approved via app', $resolved->resolution_note);
        $this->assertSame((int) $resolved->fulfilled_quantity, (int) $resolved->quantity);

        $asset->refresh();
        $this->assertSame($requester->id, (int) $asset->assigned_to);
        $this->assertSame(User::class, $asset->assigned_type);
    }

    public function test_fulfill_accessory_request_creates_checkout_rows_and_fulfills(): void
    {
        $requester = User::factory()->create();
        $reviewer = User::factory()->superuser()->create();
        $accessory = Accessory::factory()->create(['requestable' => true, 'qty' => 3]);

        $this->actingAs($requester);
        $request = CreateCheckoutRequestAction::run($accessory, $requester, 3);
        $this->actingAs($reviewer);

        $resolved = ResolveCheckoutRequestAction::fulfill($request, $reviewer);

        $this->assertSame(CheckoutRequestState::Fulfilled, $resolved->state);
        $this->assertSame(3, (int) $resolved->fulfilled_quantity);

        $this->assertDatabaseHas('accessories_checkout', [
            'accessory_id' => $accessory->id,
            'assigned_to' => $requester->id,
            'assigned_type' => User::class,
        ]);
        $this->assertSame(
            3,
            \DB::table('accessories_checkout')->where('accessory_id', $accessory->id)->count(),
        );
    }

    public function test_fulfill_consumable_request_attaches_rows_to_requester(): void
    {
        $requester = User::factory()->create();
        $reviewer = User::factory()->superuser()->create();
        $consumable = Consumable::factory()->create(['requestable' => true]);

        $this->actingAs($requester);
        $request = CreateCheckoutRequestAction::run($consumable, $requester, 2);
        $this->actingAs($reviewer);

        $resolved = ResolveCheckoutRequestAction::fulfill($request, $reviewer);

        $this->assertSame(CheckoutRequestState::Fulfilled, $resolved->state);
        $this->assertSame(2, (int) $resolved->fulfilled_quantity);

        $this->assertSame(
            2,
            \DB::table('consumables_users')
                ->where('consumable_id', $consumable->id)
                ->where('assigned_to', $requester->id)
                ->count(),
        );
    }

    public function test_fulfill_component_request_installs_to_target_asset(): void
    {
        $requester = User::factory()->create();
        $reviewer = User::factory()->superuser()->create();
        $targetAsset = Asset::factory()->assignedToUser($requester)->create();
        $component = Component::factory()->create(['requestable' => true]);

        $this->actingAs($requester);
        $request = CreateCheckoutRequestAction::run($component, $requester, 2, null, null, null, $targetAsset->id);
        $this->actingAs($reviewer);

        $resolved = ResolveCheckoutRequestAction::fulfill($request, $reviewer);

        $this->assertSame(CheckoutRequestState::Fulfilled, $resolved->state);
        $this->assertSame(2, (int) $resolved->fulfilled_quantity);

        $this->assertDatabaseHas('components_assets', [
            'component_id' => $component->id,
            'asset_id' => $targetAsset->id,
            'assigned_qty' => 2,
        ]);
    }

    /* ----------------------------------------------------------------
     * fulfill — failure modes
     * ---------------------------------------------------------------- */

    public function test_fulfill_rejects_reviewer_without_checkout_permission(): void
    {
        $requester = User::factory()->create();
        $reviewer = User::factory()->create(); // plain user, no checkout permission
        $accessory = Accessory::factory()->create(['requestable' => true]);

        $this->actingAs($requester);
        $request = CreateCheckoutRequestAction::run($accessory, $requester, 1);

        $this->expectException(AuthorizationException::class);

        ResolveCheckoutRequestAction::fulfill($request, $reviewer);
    }

    public function test_fulfill_non_pending_request_throws_and_does_not_double_fulfill(): void
    {
        $requester = User::factory()->create();
        $reviewer = User::factory()->superuser()->create();
        $accessory = Accessory::factory()->create(['requestable' => true]);

        $this->actingAs($requester);
        $request = CreateCheckoutRequestAction::run($accessory, $requester, 1);
        $this->actingAs($reviewer);

        ResolveCheckoutRequestAction::fulfill($request, $reviewer);
        $rowsAfterFirst = \DB::table('accessories_checkout')->where('accessory_id', $accessory->id)->count();

        $this->expectException(InvalidCheckoutRequestTransition::class);

        try {
            ResolveCheckoutRequestAction::fulfill($request, $reviewer);
        } finally {
            $this->assertSame(
                $rowsAfterFirst,
                \DB::table('accessories_checkout')->where('accessory_id', $accessory->id)->count(),
            );
        }
    }

    public function test_fulfill_insufficient_inventory_keeps_request_pending(): void
    {
        $requester = User::factory()->create();
        $reviewer = User::factory()->superuser()->create();
        $accessory = Accessory::factory()->create(['requestable' => true, 'qty' => 1]);

        $this->actingAs($requester);
        // Request more than the accessory will ever have in stock.
        $request = CreateCheckoutRequestAction::run($accessory, $requester, 5);
        $this->actingAs($reviewer);

        // Shrink stock after request creation so the fulfill-time
        // check is what trips (quantity validation on request
        // creation only guards a best-effort lower bound).
        \DB::table('accessories')->where('id', $accessory->id)->update(['qty' => 1]);

        try {
            ResolveCheckoutRequestAction::fulfill($request, $reviewer);
            $this->fail('CheckoutNotAllowed was expected.');
        } catch (CheckoutNotAllowed $e) {
            // request must remain pending, nothing written
        }

        $this->assertSame(
            CheckoutRequestState::Pending->value,
            CheckoutRequest::find($request->id)->state->value,
        );
        $this->assertSame(
            0,
            \DB::table('accessories_checkout')->where('accessory_id', $accessory->id)->count(),
        );
    }

    public function test_fulfill_component_request_without_target_asset_is_rejected(): void
    {
        $requester = User::factory()->create();
        $reviewer = User::factory()->superuser()->create();
        $component = Component::factory()->create(['requestable' => true]);

        // Simulate a legacy component request (no target_asset_id).
        $this->actingAs($requester);
        $request = CreateCheckoutRequestAction::run($component, $requester);
        \DB::table('checkout_requests')->where('id', $request->id)->update(['target_asset_id' => null]);
        $this->actingAs($reviewer);

        $this->expectException(CheckoutNotAllowed::class);

        ResolveCheckoutRequestAction::fulfill($request, $reviewer);
    }

    public function test_fulfill_component_rejects_target_asset_not_assigned_to_requester(): void
    {
        $requester = User::factory()->create();
        $someoneElse = User::factory()->create();
        $reviewer = User::factory()->superuser()->create();
        $foreignAsset = Asset::factory()->assignedToUser($someoneElse)->create();
        $requestersAsset = Asset::factory()->assignedToUser($requester)->create();
        $component = Component::factory()->create(['requestable' => true]);

        $this->actingAs($requester);
        $request = CreateCheckoutRequestAction::run($component, $requester, 1, null, null, null, $requestersAsset->id);
        \DB::table('checkout_requests')->where('id', $request->id)->update(['target_asset_id' => $foreignAsset->id]);
        $request->refresh();
        $this->actingAs($reviewer);

        $this->expectException(AuthorizationException::class);

        ResolveCheckoutRequestAction::fulfill($request, $reviewer);
    }

    /* ----------------------------------------------------------------
     * reject
     * ---------------------------------------------------------------- */

    public function test_reject_cancels_pending_request_with_reason_and_counter(): void
    {
        $requester = User::factory()->create();
        $reviewer = User::factory()->superuser()->create();
        $asset = Asset::factory()->create(['requestable' => true]);

        $this->actingAs($requester);
        $request = CreateCheckoutRequestAction::run($asset, $requester);
        $counterBefore = $asset->fresh()->requests_counter;
        $this->actingAs($reviewer);

        $resolved = ResolveCheckoutRequestAction::reject($request, $reviewer, '需求不符合');

        $this->assertSame(CheckoutRequestState::Canceled, $resolved->state);
        $this->assertSame('需求不符合', $resolved->resolution_note);
        $this->assertSame($reviewer->id, $resolved->resolved_by);
        $this->assertNotNull($resolved->canceled_at);
        $this->assertSame($counterBefore - 1, (int) $asset->fresh()->requests_counter);
    }

    public function test_reject_non_pending_request_throws(): void
    {
        $requester = User::factory()->create();
        $reviewer = User::factory()->superuser()->create();
        $accessory = Accessory::factory()->create(['requestable' => true]);

        $this->actingAs($requester);
        $request = CreateCheckoutRequestAction::run($accessory, $requester, 1);
        $this->actingAs($reviewer);

        ResolveCheckoutRequestAction::reject($request, $reviewer, 'no');

        $this->expectException(InvalidCheckoutRequestTransition::class);

        ResolveCheckoutRequestAction::reject($request, $reviewer, 'twice');
    }

    public function test_reject_requires_a_non_empty_reason(): void
    {
        $requester = User::factory()->create();
        $reviewer = User::factory()->superuser()->create();
        $accessory = Accessory::factory()->create(['requestable' => true]);

        $this->actingAs($requester);
        $request = CreateCheckoutRequestAction::run($accessory, $requester, 1);

        $this->expectException(InvalidArgumentException::class);

        ResolveCheckoutRequestAction::reject($request, $reviewer, '   ');
    }
}
