<?php

namespace App\Http\Requests;

use App\Helpers\Helper;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/**
 * API-1: request body for POST /api/v1/account/request/accessory/{accessory}
 * (QUICK_SPEC: {quantity, notes}, gated on app.login).
 *
 * The new App endpoints return real HTTP status codes (QUICK_SPEC 错误码表)
 * instead of Snipe-IT's legacy HTTP-200 error envelope, so both failure
 * hooks are overridden: failedValidation answers 422 and
 * failedAuthorization answers 403, each wrapped in the standard
 * status/messages/payload envelope the App compat layer expects.
 */
class StoreAccessoryRequest extends FormRequest
{
    /**
     * Admit only callers holding the mobile app entry permission.
     * BIZ-4 defined the app.login gate; this is the first request-submit
     * endpoint wired to it.
     */
    public function authorize(): bool
    {
        return Gate::allows('app.login');
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            // Quantity is a request-time intent only — stock is judged at
            // approval, never reserved here (QUICK_SPEC API1).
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

    protected function failedAuthorization(): void
    {
        throw new HttpResponseException($this->forbiddenResponse());
    }

    private function forbiddenResponse(): JsonResponse
    {
        return response()->json(
            Helper::formatStandardApiResponse('error', null, trans('general.insufficient_permissions')),
            403,
        );
    }
}
