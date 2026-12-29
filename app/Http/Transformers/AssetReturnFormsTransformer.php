<?php

namespace App\Http\Transformers;

use App\Models\AssetReturnForm;

/**
 * 资产退还单 API Transformer。
 *
 * 列表视图不含签名 base64，仅返回 has_signature；详情才返回完整 signature_data。
 */
class AssetReturnFormsTransformer
{
    public function transformForms($forms, int $total): array
    {
        return [
            'total' => $total,
            'rows' => collect($forms)->map(fn (AssetReturnForm $f): array => $this->transformForm($f))->all(),
        ];
    }

    public function transformForm(AssetReturnForm $form): array
    {
        return array_merge($this->baseFields($form), [
            'has_signature' => ! empty($form->signature_data),
        ]);
    }

    public function transformFormDetail(AssetReturnForm $form): array
    {
        $signer = $form->relationLoaded('reviewerSigner') ? $form->reviewerSigner : null;

        return array_merge($this->baseFields($form), [
            'has_signature' => ! empty($form->signature_data),
            'signature_data' => $form->signature_data,
            'reviewer_has_signature' => $form->hasReviewerSignature(),
            'reviewer_signature_data' => $form->reviewer_signature_data,
            'reviewer_signed_at' => optional($form->reviewer_signed_at)->toDateTimeString(),
            'reviewer_signer' => $signer ? [
                'name' => trim(($signer->first_name ?? '').' '.($signer->last_name ?? '')),
            ] : null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function baseFields(AssetReturnForm $form): array
    {
        return [
            'id' => (int) $form->id,
            'form_no' => $form->form_no,
            'status' => $form->status->value,
            'status_label' => $form->status->label(),
            'status_color' => $form->status->color(),
            'applicant' => [
                'name' => $form->applicant_name,
                'department' => $form->department,
                'employee_number' => $form->employee_number,
                'phone' => $form->phone,
                'office_location' => $form->office_location,
            ],
            'asset' => [
                'asset_id' => (int) $form->asset_id,
                'asset_tag' => $form->asset_tag,
                'serial' => $form->serial,
                'device_model' => $form->device_model,
            ],
            'signed_at' => optional($form->signed_at)->toDateTimeString(),
            'extra_note' => $form->extra_note,
            'review_note' => $form->review_note,
            'returned_at' => optional($form->returned_at)->toDateTimeString(),
            'created_at' => optional($form->created_at)->toDateTimeString(),
            'updated_at' => optional($form->updated_at)->toDateTimeString(),
        ];
    }
}
