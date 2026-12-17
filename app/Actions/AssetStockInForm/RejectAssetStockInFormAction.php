<?php

namespace App\Actions\AssetStockInForm;

use App\Enums\AssetStockInFormState;
use App\Models\AssetStockInForm;
use App\Models\User;

/**
 * 拒绝入库申请单（终态，不生成任何资产）。
 */
class RejectAssetStockInFormAction
{
    public static function run(AssetStockInForm $form, User $reviewer, string $note): AssetStockInForm
    {
        $form->assertCanTransitionTo(AssetStockInFormState::Rejected);

        $form->status = AssetStockInFormState::Rejected;
        $form->review_note = $note;
        $form->reviewed_by = $reviewer->id;
        $form->reviewed_at = now();
        $form->save();

        return $form;
    }
}
