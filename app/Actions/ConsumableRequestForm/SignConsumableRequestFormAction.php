<?php

namespace App\Actions\ConsumableRequestForm;

use App\Enums\ConsumableRequestFormState;
use App\Models\ConsumableRequestForm;
use Illuminate\Support\Facades\DB;

/**
 * 申请人签字确认（已分配 → 已签字，待终审）。
 */
class SignConsumableRequestFormAction
{
    public static function run(ConsumableRequestForm $form, string $signatureData): ConsumableRequestForm
    {
        $form->assertCanTransitionTo(ConsumableRequestFormState::Signed);

        return DB::transaction(function () use ($form, $signatureData): ConsumableRequestForm {
            $form->signature_data = $signatureData;
            $form->signed_at = now();
            $form->status = ConsumableRequestFormState::Signed;
            $form->save();

            return $form;
        });
    }
}
