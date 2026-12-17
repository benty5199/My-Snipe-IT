<?php

namespace App\Http\Requests;

use App\Helpers\Helper;
use App\Models\Asset;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class StoreAssetCreationSubmissionRequest extends Request
{
    /**
     * @var array<string, ValidationRule|array<mixed>|string>
     */
    protected $rules = [
        'scan_kind' => ['required', 'string', 'in:asset_tag,serial'],
        'scan_value' => ['required', 'string', 'max:255'],
        'asset_tag' => ['required', 'string', 'max:255'],
        'serial' => ['nullable', 'string', 'max:255'],
        'model_id' => ['required', 'integer', 'exists:models,id'],
        'status_id' => ['required', 'integer', 'exists:status_labels,id'],
        'company_id' => ['nullable', 'integer', 'exists:companies,id'],
        'location_id' => ['nullable', 'integer', 'exists:locations,id'],
        'proposed_fields' => ['nullable', 'array'],
        'proposed_fields.name' => ['nullable', 'string', 'max:255'],
        'proposed_fields.notes' => ['nullable', 'string', 'max:5000'],
        'review_note' => ['prohibited'],
        'created_asset_id' => ['prohibited'],
    ];

    public function authorize(): bool
    {
        if (! Gate::allows('app.login')) {
            return false;
        }

        return $this->user()?->can('audit', Asset::class) ?? false;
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
