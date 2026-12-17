<?php

namespace App\Actions\AssetReturnForm;

use App\Enums\AssetReturnFormState;
use App\Models\AssetReturnForm;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * 管理员查看资产退还单（已提交 → 已查看，待核准回收）。
 */
class ViewAssetReturnFormAction
{
    public static function run(AssetReturnForm $form, User $reviewer): AssetReturnForm
    {
        $form->assertCanTransitionTo(AssetReturnFormState::Viewed);

        return DB::transaction(function () use ($form, $reviewer): AssetReturnForm {
            $form->status = AssetReturnFormState::Viewed;
            $form->reviewed_by = $reviewer->id;
            $form->reviewed_at = now();
            $form->save();

            return $form;
        });
    }
}
