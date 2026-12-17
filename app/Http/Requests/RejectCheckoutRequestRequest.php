<?php

namespace App\Http\Requests;

use App\Helpers\Helper;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * API-4: request body for POST /api/v1/requests/{request}/reject
 * (QUICK_SPEC: {reason 必填 1-1000, note}).
 *
 * `reason` is mandatory (stored as resolution_note by
 * ResolveCheckoutRequestAction). The historical `note` key from the
 * QUICK_SPEC example is accepted but ignored — the action's contract
 * only takes a reason.
 */
class RejectCheckoutRequestRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:1', 'max:1000'],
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
