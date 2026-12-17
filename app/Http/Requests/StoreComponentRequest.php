<?php

namespace App\Http\Requests;

use App\Helpers\Helper;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * API-2: request body for the extended
 * POST /api/v1/account/request/component/{component} endpoint
 * (QUICK_SPEC: {target_asset_id, quantity, notes}).
 *
 * Deliberately NOT gated on app.login: this is an existing endpoint that
 * third-party API consumers already call without the mobile permission.
 * The target-asset ownership / company checks stay in
 * CreateCheckoutRequestAction, which throws AuthorizationException for a
 * target that is missing or not the requester's (mapped to 403 by the
 * controller). Historical callers that post no target keep working; the
 * App shows those requests as "需 Web 完成" since they can't be
 * fulfilled whole-order.
 *
 * Only the validation-failure hook is overridden (422 envelope);
 * authorization is left at the FormRequest default (true) because the
 * requestable + FMCS checks live in the action.
 */
class StoreComponentRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'target_asset_id' => ['nullable', 'integer'],
            'quantity' => ['nullable', 'integer', 'min:1'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(
            response()->json(
                Helper::formatStandardApiResponse('error', null, $validator->errors()->all()),
                422,
            ),
        );
    }
}
