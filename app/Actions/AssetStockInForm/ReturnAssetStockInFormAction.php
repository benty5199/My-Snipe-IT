<?php

namespace App\Actions\AssetStockInForm;

use App\Enums\AssetStockInFormState;
use App\Models\AssetStockInForm;
use App\Models\User;

/**
 * 退回入库申请单：提交人可修改明细后重新提交。
 */
class ReturnAssetStockInFormAction
{
    public static function run(AssetStockInForm $form, User $reviewer, string $note): AssetStockInForm
    {
        $form->assertCanTransitionTo(AssetStockInFormState::Returned);

        $form->status = AssetStockInFormState::Returned;
        $form->review_note = $note;
        $form->reviewed_by = $reviewer->id;
        $form->reviewed_at = now();
        $form->save();

        return $form;
    }
}
