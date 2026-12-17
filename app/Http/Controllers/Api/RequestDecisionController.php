<?php

namespace App\Http\Controllers\Api;

use App\Actions\CheckoutRequests\ResolveCheckoutRequestAction;
use App\Exceptions\CheckoutNotAllowed;
use App\Exceptions\InvalidCheckoutRequestTransition;
use App\Helpers\Helper;
use App\Http\Controllers\Controller;
use App\Http\Requests\FulfillCheckoutRequestRequest;
use App\Http\Requests\RejectCheckoutRequestRequest;
use App\Models\Accessory;
use App\Models\Asset;
use App\Models\CheckoutRequest;
use App\Models\Component;
use App\Models\Consumable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use InvalidArgumentException;

/**
 * API-3 / API-4 (QUICK_SPEC): whole-order approve + reject decisions
 * against a single CheckoutRequest id. This controller is an HTTP
 * adapter only — every state machine + write concern lives in
 * ResolveCheckoutRequestAction (BIZ-2), which locks the request row,
 * re-checks state under the lock, delivers the entire remaining quantity
 * in one transaction and settles via FulfillCheckoutRequestAction.
 *
 * Exception-to-HTTP mapping (QUICK_SPEC 错误码表):
 *   AuthorizationException            → 403 permission / bad target
 *   InvalidCheckoutRequestTransition  → 409 already processed
 *   CheckoutNotAllowed (inventory,
 *   target gone, legacy no-target)    → 409 stock / flow conflict
 *   Legacy AssetModel / License type  → 422 (pre-checked below so it
 *                                       can't be confused with 409)
 *   InvalidArgumentException           → 422 malformed reason backstop
 *
 * The route's ->missing() callback owns the 404 for an unknown request id.
 */
class RequestDecisionController extends Controller
{
    /**
     * The requestable types whole-order fulfillment supports. Mirrors
     * ResolveCheckoutRequestAction::FULFILLABLE_TYPES; legacy License +
     * AssetModel rows keep flowing through the web checkout screens.
     */
    private const FULFILLABLE_TYPES = [
        Asset::class,
        Accessory::class,
        Consumable::class,
        Component::class,
    ];

    /**
     * Approve a pending request and deliver its whole remaining
     * quantity in one atomic transaction.
     */
    public function fulfill(FulfillCheckoutRequestRequest $request, CheckoutRequest $checkoutRequest): JsonResponse
    {
        // Type pre-check so a legacy AssetModel / License request maps to
        // 422 ("引导现有 Web 选择流程") rather than the 409 the action's
        // generic CheckoutNotAllowed would otherwise produce.
        $requestable = $checkoutRequest->requestable;
        if (! $requestable || ! in_array($requestable::class, self::FULFILLABLE_TYPES, true)) {
            return response()->json(
                Helper::formatStandardApiResponse(
                    'error',
                    null,
                    trans('admin/hardware/message.requests.unfulfillable_type'),
                ),
                422,
            );
        }

        try {
            $resolved = ResolveCheckoutRequestAction::fulfill(
                $checkoutRequest,
                auth()->user(),
                $request->input('note'),
            );
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (InvalidCheckoutRequestTransition $e) {
            return $this->conflict('admin/hardware/message.requests.already_processed');
        } catch (CheckoutNotAllowed $e) {
            // Insufficient stock, target gone / re-assigned, requester
            // deleted, racing delete: all leave the row pending so the
            // admin can retry after replenishing / re-targeting.
            return $this->conflict('admin/hardware/message.requests.fulfillment_conflict');
        }

        return response()->json(Helper::formatStandardApiResponse('success', [
            'request_id' => (int) $resolved->id,
            'state' => $resolved->state->value,
            'fulfilled_quantity' => (int) $resolved->fulfilled_quantity,
            'checkout_actionlog_id' => $resolved->checkout_actionlog_id
                ? (int) $resolved->checkout_actionlog_id
                : null,
        ], trans('admin/hardware/message.requests.fulfilled')));
    }

    /**
     * Cancel a pending request by id with a mandatory reason. Asset rows
     * get their requests_counter decremented symmetrically (the action
     * owns that; the legacy per-item cancel endpoint can't reach a row
     * by id alone).
     */
    public function reject(RejectCheckoutRequestRequest $request, CheckoutRequest $checkoutRequest): JsonResponse
    {
        try {
            $resolved = ResolveCheckoutRequestAction::reject(
                $checkoutRequest,
                auth()->user(),
                $request->input('reason'),
            );
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (InvalidCheckoutRequestTransition $e) {
            return $this->conflict('admin/hardware/message.requests.already_processed');
        } catch (CheckoutNotAllowed $e) {
            return $this->conflict('admin/hardware/message.requests.fulfillment_conflict');
        } catch (InvalidArgumentException $e) {
            // Backstop: the FormRequest already validates reason length.
            return response()->json(
                Helper::formatStandardApiResponse('error', null, $e->getMessage()),
                422,
            );
        }

        return response()->json(Helper::formatStandardApiResponse('success', [
            'request_id' => (int) $resolved->id,
            'state' => $resolved->state->value,
        ], trans('admin/hardware/message.requests.rejected')));
    }

    private function forbidden(): JsonResponse
    {
        return response()->json(
            Helper::formatStandardApiResponse('error', null, trans('general.insufficient_permissions')),
            403,
        );
    }

    private function conflict(string $messageKey): JsonResponse
    {
        return response()->json(
            Helper::formatStandardApiResponse('error', null, trans($messageKey)),
            409,
        );
    }
}
