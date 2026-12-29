<?php

namespace App\Http\Transformers;

use App\Models\ConsumableRequestForm;

/**
 * 耗材申请单 API Transformer。
 *
 * 列表不含签名 base64（体积大），仅返回 has_signature；详情才返回完整 signature_data。
 */
class ConsumableRequestFormsTransformer
{
    public function transformForms($forms, int $total): array
    {
        return [
            'total' => $total,
            'rows' => collect($forms)->map(fn (ConsumableRequestForm $f): array => $this->transformForm($f))->all(),
        ];
    }

    public function transformForm(ConsumableRequestForm $form): array
    {
        return array_merge($this->baseFields($form), [
            'has_signature' => ! empty($form->signature_data),
        ]);
    }

    public function transformFormDetail(ConsumableRequestForm $form): array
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
    private function baseFields(ConsumableRequestForm $form): array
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
            'requested_category' => [
                'id' => $form->requested_category_id,
                'name' => $form->requested_category_name,
            ],
            'requested_quantity' => (int) $form->requested_quantity,
            'recycle_quantity' => (int) $form->recycle_quantity,
            'assigned' => $form->assigned_consumable_id ? [
                'consumable_id' => (int) $form->assigned_consumable_id,
                'consumable_name' => $form->assigned_consumable_name,
                'quantity' => (int) $form->assigned_quantity,
            ] : null,
            'signed_at' => optional($form->signed_at)->toDateTimeString(),
            'reviewer_has_signature' => $form->hasReviewerSignature(),
            'extra_note' => $form->extra_note,
            'review_note' => $form->review_note,
            'created_at' => optional($form->created_at)->toDateTimeString(),
            'updated_at' => optional($form->updated_at)->toDateTimeString(),
        ];
    }
}
