<?php

namespace App\Http\Requests;

use App\Helpers\Helper;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * API-3: request body for POST /api/v1/requests/{request}/fulfill
 * (QUICK_SPEC: {note}).
 *
 * Deliberately carries no quantity field — the whole remaining quantity
 * (remainingQuantity()) is delivered, the client cannot reduce it.
 * The note is stored as the request's resolution_note by
 * ResolveCheckoutRequestAction.
 */
class FulfillCheckoutRequestRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'note' => ['nullable', 'string', 'max:1000'],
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
