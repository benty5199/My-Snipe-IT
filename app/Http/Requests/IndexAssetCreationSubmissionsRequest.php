<?php

namespace App\Http\Requests;

use App\Helpers\Helper;
use App\Models\Asset;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;

class IndexAssetCreationSubmissionsRequest extends Request
{
    /**
     * @var array<string, ValidationRule|array<mixed>|string>
     */
    protected $rules = [
        'offset' => ['nullable', 'integer', 'min:0'],
        'limit' => ['nullable', 'integer', 'min:1', 'max:500'],
        'status' => ['nullable', 'string', 'in:pending,approved,rejected'],
    ];

    public function authorize(): bool
    {
        return $this->user()?->can('create', Asset::class) ?? false;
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
