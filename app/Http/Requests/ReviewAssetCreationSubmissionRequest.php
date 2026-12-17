<?php

namespace App\Http\Requests;

use App\Helpers\Helper;
use App\Models\Asset;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;

class ReviewAssetCreationSubmissionRequest extends Request
{
    /**
     * @var array<string, ValidationRule|array<mixed>|string>
     */
    protected $rules = [
        'decision' => ['required', 'string', 'in:approve,reject'],
        'review_note' => ['nullable', 'string', 'max:1000', 'required_if:decision,reject'],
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
