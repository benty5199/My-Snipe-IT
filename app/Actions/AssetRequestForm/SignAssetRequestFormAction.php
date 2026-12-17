<?php

namespace App\Actions\AssetRequestForm;

use App\Enums\AssetRequestFormState;
use App\Models\AssetRequestForm;
use Illuminate\Support\Facades\DB;

/**
 * 申请人签字确认（已分配 → 已签字，待终审）。
 * 保存压缩后的电子签名与可选补充说明。
 */
class SignAssetRequestFormAction
{
    public static function run(AssetRequestForm $form, string $signatureData, ?string $extraNote = null): AssetRequestForm
    {
        $form->assertCanTransitionTo(AssetRequestFormState::Signed);

        return DB::transaction(function () use ($form, $signatureData, $extraNote): AssetRequestForm {
            $form->signature_data = $signatureData;
            $form->signed_at = now();
            if (! is_null($extraNote)) {
                $form->extra_note = $extraNote;
            }
            $form->status = AssetRequestFormState::Signed;
            $form->save();

            return $form;
        });
    }
}
