<?php

namespace App\Actions\CheckoutRequests;

use App\Enums\ActionType;
use App\Enums\CheckoutRequestState;
use App\Events\CheckoutableCheckedOut;
use App\Exceptions\CheckoutNotAllowed;
use App\Exceptions\InvalidCheckoutRequestTransition;
use App\Models\Accessory;
use App\Models\AccessoryCheckout;
use App\Models\Actionlog;
use App\Models\Asset;
use App\Models\CheckoutRequest;
use App\Models\Component;
use App\Models\Consumable;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * BIZ-2: server-side "approve = one atomic whole-order fulfillment"
 * / "reject = cancel with reason" decisions against a CheckoutRequest
 * id (QUICK_SPEC 审批设计). The per-type checkout writes mirror the
 * exact in-transaction write cores of the existing web checkout
 * controllers so behavior stays identical to the admin UI flows:
 *
 * - Asset:     locked re-check of availableForCheckout() then
 *              Asset::checkOut() (which dispatches CheckoutableCheckedOut
 *              itself; the FulfillCheckoutRequestListener closes the
 *              request row inside the same transaction).
 * - Accessory: locked numRemaining() re-check then one
 *              AccessoryCheckout row per unit.
 * - Consumable: locked numRemaining() re-check then one
 *              consumables_users pivot row per unit.
 * - Component: target-asset re-validation then locked numRemaining()
 *              re-check and one components_assets pivot row.
 *
 * Concurrency/idempotency: the request row is re-fetched with
 * lockForUpdate INSIDE the transaction and anything other than a
 * pending state throws, so two racing approvers can never double-issue
 * stock. Insufficient inventory throws (whole rollback) and the
 * request stays pending - partial fulfillment is never attempted.
 *
 * Legacy License / AssetModel requests are rejected up front; those
 * keep flowing through the existing web checkout screens.
 *
 * Note on auth(): the Asset branch settles via the event listener,
 * which records fulfilled_by = auth()->id(). Callers must therefore be
 * authenticated as the reviewer (the API controller's Bearer user).
 */
class ResolveCheckoutRequestAction
{
    /**
     * The four requestable types whole-order fulfillment supports.
     * License + AssetModel requests stay on the legacy web flow.
     */
    private const FULFILLABLE_TYPES = [
        Asset::class,
        Accessory::class,
        Consumable::class,
        Component::class,
    ];

    /**
     * Approve a pending request and deliver the whole remaining
     * quantity in one atomic transaction.
     *
     * @param  CheckoutRequest  $request  The pending request to fulfill
     * @param  User  $reviewer  Approving admin; must hold the checkout
     *                          permission for the requested resource type
     * @param  string|null  $note  Optional note stored as resolution_note
     * @return CheckoutRequest the reloaded, fulfilled request row
     *
     * @throws AuthorizationException when the reviewer lacks the
     *                                checkout permission or the component
     *                                target asset is not the requester's
     * @throws CheckoutNotAllowed when the requestable type is
     *                            unsupported, the requester/target is
     *                            gone, inventory is insufficient, or
     *                            the write core fails
     * @throws InvalidCheckoutRequestTransition when the row is no
     *                                          longer pending (already
     *                                          fulfilled / canceled)
     */
    public static function fulfill(CheckoutRequest $request, User $reviewer, ?string $note = null): CheckoutRequest
    {
        $requestable = $request->requestable;

        // Type guard first: legacy License / AssetModel requests keep
        // their existing web flow and are never fulfilled wholesale.
        if (! $requestable || ! in_array($requestable::class, self::FULFILLABLE_TYPES, true)) {
            throw new CheckoutNotAllowed(
                'Whole-order fulfillment only supports Asset, Accessory, Consumable and Component requests.'
            );
        }

        // Per-resource checkout permission (CheckoutablePermissionsPolicy;
        // superusers short-circuit in the Gate).
        if (! $reviewer->can('checkout', $requestable)) {
            throw new AuthorizationException;
        }

        $requester = User::find($request->user_id);
        if (! $requester) {
            throw new CheckoutNotAllowed('The requester no longer exists.');
        }

        // Component requests need a usable target asset up front
        // (same four guards as CreateCheckoutRequestAction). Historical
        // rows with no target can only be fulfilled via the web flow.
        $componentTargetAsset = null;
        if ($requestable instanceof Component) {
            $componentTargetAsset = self::assertValidComponentTarget($request, $requestable, $requester);
        }

        $eventPayload = null;

        /** @var CheckoutRequest $resolved */
        $resolved = DB::transaction(function () use ($request, $requestable, $requester, $reviewer, $note, $componentTargetAsset, &$eventPayload) {
            // 1. Lock the request row and re-check the state under the
            // lock. A second racing approver blocks here until the
            // first commits, then sees a non-pending row and throws -
            // stock can never be issued twice for one request.
            $locked = CheckoutRequest::whereKey($request->id)->lockForUpdate()->first();
            if (! $locked) {
                throw new CheckoutNotAllowed('The request no longer exists.');
            }
            if ($locked->state !== CheckoutRequestState::Pending) {
                throw new InvalidCheckoutRequestTransition(
                    $locked,
                    $locked->state,
                    CheckoutRequestState::Fulfilled,
                );
            }

            // Whole-order semantics: deliver the entire remaining
            // quantity in this one transaction. fulfilled_quantity is
            // normally 0 here; a partially-fulfilled legacy row gets
            // only its remainder.
            $qty = $locked->remainingQuantity();
            if ($qty <= 0) {
                // Defensive reconcile: pending row whose counter is
                // already caught up just settles.
                $locked->resolution_note = $note;
                $locked->save();
                FulfillCheckoutRequestAction::run($locked->fresh(), null, null, $reviewer->id);

                return $locked->fresh();
            }

            // 2. Locked per-type write core (mirrors the web
            // controllers' in-transaction writes exactly).
            match ($requestable::class) {
                Asset::class => self::writeAssetCheckout($requestable, $requester, $reviewer, $note),
                Accessory::class => $eventPayload = self::writeAccessoryCheckout($requestable, $requester, $reviewer, $qty, $note),
                Consumable::class => $eventPayload = self::writeConsumableCheckout($requestable, $requester, $reviewer, $qty, $note),
                Component::class => $eventPayload = self::writeComponentCheckout($requestable, $componentTargetAsset, $requester, $reviewer, $qty, $note),
                default => throw new CheckoutNotAllowed('Unsupported requestable type '.$requestable::class.'.'),
            };

            // 3. Settle inside the same transaction (contract:
            // "由既有 FulfillCheckoutRequestAction 结算，必须在同一事务").
            // The Asset branch was already settled by the event
            // listener that Asset::checkOut() dispatched, so the
            // settlement below is a state-aware no-op for it.
            $locked->resolution_note = $note;
            $locked->save();

            $fresh = $locked->fresh();
            if ($fresh->state !== CheckoutRequestState::Fulfilled) {
                FulfillCheckoutRequestAction::run($fresh, null, $qty, $reviewer->id);
            }

            return $fresh->fresh();
        });

        // 4. Post-transaction event for the non-asset types:
        // notification mail + checkout Actionlog. The request row is
        // already fulfilled, so FulfillCheckoutRequestListener's
        // pending-only lookup finds nothing and cannot double-settle.
        if ($eventPayload !== null) {
            try {
                event(new CheckoutableCheckedOut(
                    $eventPayload['checkoutable'],
                    $eventPayload['target'],
                    $reviewer,
                    $note,
                    [],
                    $eventPayload['qty'],
                ));
            } catch (\Throwable $e) {
                Log::warning('Post-fulfillment event dispatch failed for request #'
                    .$request->id.': '.$e->getMessage());
            }

            // Link the checkout Actionlog LogListener just wrote back
            // onto the request row. In-transaction settlement ran with a
            // null actionlog (the row didn't exist yet), and the listener
            // only touches pending rows so it can't backfill this one.
            // Mirrors the lookup FulfillCheckoutRequestListener uses; no
            // second log row is written — only the existing one is
            // linked so the API payload can surface
            // checkout_actionlog_id for every fulfilled type.
            $eventTarget = $eventPayload['target'];
            $actionlog = Actionlog::where('item_type', $requestable::class)
                ->where('item_id', $requestable->id)
                ->where('target_type', $eventTarget::class)
                ->where('target_id', $eventTarget->id)
                ->where('action_type', ActionType::Checkout->value)
                ->latest('id')
                ->first();
            if ($actionlog) {
                $resolved->checkout_actionlog_id = $actionlog->id;
                $resolved->save();
                $resolved = $resolved->fresh();
            }
        }

        return $resolved;
    }

    /**
     * Reject a pending request: lock it, flip to canceled, and record
     * who rejected it and why. Asset requests also get their
     * requests_counter decremented to stay symmetric with the
     * increment CreateCheckoutRequestAction performed.
     *
     * @param  CheckoutRequest  $request  The pending request to reject
     * @param  User  $reviewer  Rejecting admin; must hold the checkout
     *                          permission for the requested resource type
     * @param  string  $reason  Mandatory rejection reason (1-1000 chars)
     *
     * @throws InvalidArgumentException when the reason is empty or
     *                                  longer than 1000 characters
     * @throws AuthorizationException when the reviewer lacks the
     *                                checkout permission
     * @throws InvalidCheckoutRequestTransition when the row is no
     *                                          longer pending
     */
    public static function reject(CheckoutRequest $request, User $reviewer, string $reason): CheckoutRequest
    {
        $reason = trim($reason);
        if ($reason === '' || strlen($reason) > 1000) {
            throw new InvalidArgumentException('The rejection reason must be between 1 and 1000 characters.');
        }

        $requestable = $request->requestable;
        if (! $requestable) {
            throw new CheckoutNotAllowed('The requested item no longer exists.');
        }

        if (! $reviewer->can('checkout', $requestable)) {
            throw new AuthorizationException;
        }

        return DB::transaction(function () use ($request, $reviewer, $reason, $requestable) {
            $locked = CheckoutRequest::whereKey($request->id)->lockForUpdate()->first();
            if (! $locked) {
                throw new CheckoutNotAllowed('The request no longer exists.');
            }
            if ($locked->state !== CheckoutRequestState::Pending) {
                throw new InvalidCheckoutRequestTransition(
                    $locked,
                    $locked->state,
                    CheckoutRequestState::Canceled,
                );
            }

            $locked->state = CheckoutRequestState::Canceled;
            $locked->canceled_at = now();
            $locked->resolved_by = $reviewer->id;
            $locked->resolution_note = $reason;
            $locked->save();

            if ($requestable instanceof Asset) {
                $requestable->decrement('requests_counter', 1);
            }

            return $locked->fresh();
        });
    }

    /**
     * Validate the component request's target asset before entering
     * the transaction (fail fast). The same guards are re-checked on
     * the locked rows inside writeComponentCheckout().
     *
     * @throws CheckoutNotAllowed when the target is missing or the
     *                            company scope forbids the checkout
     * @throws AuthorizationException when the target asset is not
     *                                assigned to the requester
     */
    private static function assertValidComponentTarget(
        CheckoutRequest $request,
        Component $component,
        User $requester,
    ): Asset {
        $targetAssetId = $request->target_asset_id;
        if (! $targetAssetId) {
            throw new CheckoutNotAllowed(
                'Legacy component requests without a target asset cannot be fulfilled whole-order.'
            );
        }

        $targetAsset = Asset::find($targetAssetId);
        if (! $targetAsset) {
            throw new CheckoutNotAllowed('The target asset no longer exists.');
        }

        if ((int) $targetAsset->assigned_to !== (int) $requester->id
            || $targetAsset->assigned_type !== User::class
        ) {
            // Same semantics as CreateCheckoutRequestAction: a target
            // that belongs to someone else is an authorization issue.
            throw new AuthorizationException;
        }

        if (! $component->canCheckoutTo($targetAsset)) {
            throw new CheckoutNotAllowed(
                'The component and the target asset belong to different companies.'
            );
        }

        return $targetAsset;
    }

    /**
     * Asset write core: mirrors AssetCheckoutController::store() - lock
     * the asset row, re-check availability under the lock, then call
     * Asset::checkOut(), which also dispatches CheckoutableCheckedOut
     * (actionlog + notification + request settlement all happen off
     * that event, inside this transaction).
     *
     * @throws CheckoutNotAllowed when the asset is unavailable,
     *                            cross-company for the requester, or
     *                            checkOut() fails its model validation
     */
    private static function writeAssetCheckout(Asset $asset, User $requester, User $reviewer, ?string $note): void
    {
        $lockedAsset = Asset::whereKey($asset->id)->lockForUpdate()->first();
        if (! $lockedAsset || ! $lockedAsset->availableForCheckout()) {
            throw new CheckoutNotAllowed('The asset is not available for checkout.');
        }

        if (! $lockedAsset->canCheckoutTo($requester)) {
            throw new CheckoutNotAllowed(
                'The asset and the requester belong to different companies.'
            );
        }

        $ok = $lockedAsset->checkOut(
            $requester,
            $reviewer,
            now()->format('Y-m-d H:i:s'),
            null,
            $note,
        );

        if (! $ok) {
            throw new CheckoutNotAllowed(
                'Asset checkout failed: '.implode(' ', $lockedAsset->getErrors()->all() ?: ['unknown error'])
            );
        }
    }

    /**
     * Accessory write core: mirrors AccessoryCheckoutController - lock
     * the accessory row, re-check stock under the lock, then create
     * one AccessoryCheckout row per requested unit.
     *
     * @return array<string, mixed> the post-transaction event payload
     *
     * @throws CheckoutNotAllowed on insufficient stock or company mismatch
     */
    private static function writeAccessoryCheckout(
        Accessory $accessory,
        User $requester,
        User $reviewer,
        int $qty,
        ?string $note,
    ): array {
        $locked = Accessory::whereKey($accessory->id)->lockForUpdate()->first();
        if (! $locked || $locked->numRemaining() < $qty) {
            throw new CheckoutNotAllowed(
                'Insufficient accessory stock: requested '.$qty.', remaining '.($locked?->numRemaining() ?? 0).'.'
            );
        }

        if (! $locked->canCheckoutTo($requester)) {
            throw new CheckoutNotAllowed(
                'The accessory and the requester belong to different companies.'
            );
        }

        for ($i = 0; $i < $qty; $i++) {
            $accessoryCheckout = new AccessoryCheckout([
                'accessory_id' => $locked->id,
                'created_at' => now(),
                'assigned_to' => $requester->id,
                'assigned_type' => User::class,
                'note' => $note,
            ]);
            $accessoryCheckout->created_by = $reviewer->id;
            $accessoryCheckout->save();
        }

        return ['checkoutable' => $locked, 'target' => $requester, 'qty' => $qty];
    }

    /**
     * Consumable write core: mirrors ConsumableCheckoutController - lock
     * the consumable row, re-check stock under the lock, then attach
     * one consumables_users pivot row per requested unit.
     *
     * @return array<string, mixed> the post-transaction event payload
     *
     * @throws CheckoutNotAllowed on insufficient stock or company mismatch
     */
    private static function writeConsumableCheckout(
        Consumable $consumable,
        User $requester,
        User $reviewer,
        int $qty,
        ?string $note,
    ): array {
        $locked = Consumable::whereKey($consumable->id)->lockForUpdate()->first();
        if (! $locked || $locked->numRemaining() < $qty) {
            throw new CheckoutNotAllowed(
                'Insufficient consumable stock: requested '.$qty.', remaining '.($locked?->numRemaining() ?? 0).'.'
            );
        }

        if (! $locked->canCheckoutTo($requester)) {
            throw new CheckoutNotAllowed(
                'The consumable and the requester belong to different companies.'
            );
        }

        for ($i = 0; $i < $qty; $i++) {
            $locked->users()->attach($locked->id, [
                'consumable_id' => $locked->id,
                'created_by' => $reviewer->id,
                'assigned_to' => $requester->id,
                'note' => $note,
            ]);
        }

        return ['checkoutable' => $locked, 'target' => $requester, 'qty' => $qty];
    }

    /**
     * Component write core: mirrors ComponentCheckoutController - re-read
     * the target asset (must still be the requester's), lock the
     * component row, re-check stock under the lock, then attach one
     * components_assets pivot row for the whole quantity.
     *
     * @return array<string, mixed> the post-transaction event payload
     *                              (target is the ASSET, matching the
     *                              web component checkout semantics)
     *
     * @throws CheckoutNotAllowed when the target changed hands, stock
     *                            is insufficient, or company mismatch
     */
    private static function writeComponentCheckout(
        Component $component,
        Asset $targetAsset,
        User $requester,
        User $reviewer,
        int $qty,
        ?string $note,
    ): array {
        // Re-read the target under this transaction; it may have been
        // deleted or re-assigned since the pre-transaction guard.
        $target = Asset::whereKey($targetAsset->id)->first();
        if (! $target
            || (int) $target->assigned_to !== (int) $requester->id
            || $target->assigned_type !== User::class
        ) {
            throw new CheckoutNotAllowed('The target asset is no longer assigned to the requester.');
        }

        $locked = Component::whereKey($component->id)->lockForUpdate()->first();
        if (! $locked || $locked->numRemaining() < $qty) {
            throw new CheckoutNotAllowed(
                'Insufficient component stock: requested '.$qty.', remaining '.($locked?->numRemaining() ?? 0).'.'
            );
        }

        if (! $locked->canCheckoutTo($target)) {
            throw new CheckoutNotAllowed(
                'The component and the target asset belong to different companies.'
            );
        }

        $locked->assets()->attach($locked->id, [
            'component_id' => $locked->id,
            'created_by' => $reviewer->id,
            'created_at' => now(),
            'assigned_qty' => $qty,
            'asset_id' => $target->id,
            'note' => $note,
        ]);

        return ['checkoutable' => $locked, 'target' => $target, 'qty' => $qty];
    }
}
