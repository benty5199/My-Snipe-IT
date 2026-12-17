<?php

namespace App\Actions\AssetReturnForm;

use App\Enums\AssetReturnFormState;
use App\Models\AssetReturnForm;
use Illuminate\Support\Facades\DB;

/**
 * 提交资产退还单（草稿/被退回 → 已提交）。
 */
class SubmitAssetReturnFormAction
{
    public static function run(AssetReturnForm $form): AssetReturnForm
    {
        $form->assertCanTransitionTo(AssetReturnFormState::Submitted);

        return DB::transaction(function () use ($form): AssetReturnForm {
            $form->status = AssetReturnFormState::Submitted;
            $form->review_note = null;
            $form->save();

            return $form;
        });
    }
}
