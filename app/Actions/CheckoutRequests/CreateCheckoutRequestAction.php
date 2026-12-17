<?php

namespace App\Actions\CheckoutRequests;

use App\Exceptions\DuplicateCheckoutRequest;
use App\Exceptions\ItemNotRequestable;
use App\Models\Accessory;
use App\Models\Actionlog;
use App\Models\Asset;
use App\Models\AssetModel;
use App\Models\Company;
use App\Models\Component;
use App\Models\Consumable;
use App\Models\CheckoutRequest;
use App\Models\License;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\RequestAssetNotification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Log;

class CreateCheckoutRequestAction
{
    /**
     * Polymorphic request-submit path for every requestable type
     * (Asset, AssetModel, Accessory, Consumable, Component, License).
     *
     * Consolidates the three previous submit paths (this action, the
     * web-side ViewAssetsController::handleSubmitRequest, and the API-
     * side Api\CheckoutRequest::createRequestFor) into a single flow
     * that:
     *   - validates $requestable is flagged requestable AND FMCS-reachable
     *   - rejects duplicate open requests from the same (user, item) pair
     *   - writes a single actionlog row (uniform across all six types)
     *   - persists the request via the trait's request() method
     *   - bumps assets.requests_counter (Asset only - the counter is
     *     an Asset-specific denormalization; other types don't have one)
     *   - fires the admin-alert notification
     *
     * Returns the created (pending) CheckoutRequest row. Existing callers
     * ignore the return value and rely on exceptions for failure
     * signaling, so they stay source-compatible; the upcoming App-side
     * request flows read ->id / ->state off it to build their payloads.
     *
     * @param  Accessory|Asset|AssetModel|Component|Consumable|License  $requestable
     * @param  int|null  $qty  Quantity for qty-tracked types (defaults to 1)
     * @param  string|null  $startDate  Optional reservation window start
     * @param  string|null  $endDate  Optional reservation window end
     * @param  string|null  $notes  Optional requester note
     * @param  int|null  $targetAssetId  For Component requests, the requester's
     *      held Asset the component is intended for. Null for the other types.
     *      Must exist, be checked out to this user, and be FMCS-reachable or
     *      an AuthorizationException is thrown.
     *
     * @throws ItemNotRequestable
     * @throws AuthorizationException
     * @throws DuplicateCheckoutRequest
     */
    public static function run(
        Model $requestable,
        User $user,
        ?int $qty = 1,
        ?string $startDate = null,
        ?string $endDate = null,
        ?string $notes = null,
        ?int $targetAssetId = null,
    ): CheckoutRequest {
        if (! $requestable->isFlaggedRequestable()) {
            throw new ItemNotRequestable;
        }
        if (! Company::isCurrentUserHasAccess($requestable)) {
            throw new AuthorizationException;
        }

        // Enforce single-active-request-per-user-per-item. Without this
        // gate the same POST fires repeatedly, adding duplicate pending
        // rows for the same (user, item) pair. Downstream aggregators
        // (open_requests count, admin queue, requester tab) all reason
        // in terms of "one open row per pair" so duplicates would
        // double-count everywhere.
        if ($requestable->isRequestedBy($user)) {
            throw new DuplicateCheckoutRequest;
        }

        // Component requests may target a specific Asset the requester
        // currently holds. Enforce the same requester-scoping guard the
        // fulfilment flow applies: the asset must exist, be checked out
        // to the requester as a User target, and be reachable under the
        // company/FMCS rules. A hand-crafted request that points at a
        // stranger's (or cross-company) asset is rejected up front so the
        // eventual approval can't offboard into the wrong asset.
        if ($requestable instanceof Component && $targetAssetId !== null) {
            $targetAsset = Asset::find($targetAssetId);
            if (
                ! $targetAsset
                || (int) $targetAsset->assigned_to !== (int) $user->id
                || $targetAsset->assigned_type !== User::class
                || ! $requestable->canCheckoutTo($targetAsset)
            ) {
                throw new AuthorizationException;
            }
        }

        $now = date('Y-m-d H:i:s');
        $data = [
            'item' => $requestable,
            'item_type' => strtolower(class_basename($requestable)),
            'item_quantity' => $qty ?? 1,
            'target' => $user,
            'requested_by' => $user->display_name,
            'user_id' => $user->id,
            'asset_id' => $requestable->getKey(),
            'requested_date' => $now,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'note' => $notes,
            'target_asset_id' => $targetAssetId,
        ];

        $logaction = new Actionlog;
        $logaction->item_id = $requestable->getKey();
        $logaction->item_type = $requestable::class;
        $logaction->created_at = $now;
        $logaction->created_by = $user->id;
        $logaction->target_id = $user->id;
        $logaction->target_type = User::class;
        $logaction->location_id = $user->location_id ?? null;
        $logaction->logaction('requested');

        // Row write + counter increment share one transaction so a
        // partial failure can't leave the counter incremented without a
        // matching row (or vice versa). Counter is the denormalized
        // fast-path for open-request reads on the assets list; state
        // on the row is the source of truth, counter is a materialized
        // view kept in sync at write time. Only Asset carries the
        // counter column, so the increment is guarded on type.
        $createdRequest = DB::transaction(function () use ($requestable, $user, $qty, $startDate, $endDate, $notes, $targetAssetId) {
            $request = $requestable->request($qty ?? 1, $startDate, $endDate, $notes, $targetAssetId, $user);
            if ($requestable instanceof Asset) {
                $requestable->increment('requests_counter', 1);
            }

            return $request;
        });

        $settings = Setting::getSettings();
        if ($settings->alert_email != '' && $settings->alerts_enabled == '1' && ! config('app.lock_passwords')) {
            try {
                $settings->notify((new RequestAssetNotification($data))->locale($settings->locale));
            } catch (\Throwable $e) {
                // Best-effort only: a misconfigured mail transport (TypeError
                // from a bad Dsn, connection failure, ...) must never break
                // the request submission itself - the row is already saved.
                Log::warning('Could not send asset request notification: ' . $e->getMessage());
            }
        }

        return $createdRequest;
    }
}
