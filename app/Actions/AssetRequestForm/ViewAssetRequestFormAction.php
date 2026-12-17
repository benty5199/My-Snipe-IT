<?php

namespace App\Actions\AssetRequestForm;

use App\Enums\AssetRequestFormState;
use App\Models\AssetRequestForm;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * 管理员查看资产领用申请单（已提交 → 已查看，待分配）。
 */
class ViewAssetRequestFormAction
{
    public static function run(AssetRequestForm $form, User $reviewer): AssetRequestForm
    {
        $form->assertCanTransitionTo(AssetRequestFormState::Viewed);

        return DB::transaction(function () use ($form, $reviewer): AssetRequestForm {
            $form->status = AssetRequestFormState::Viewed;
            $form->reviewed_by = $reviewer->id;
            $form->reviewed_at = now();
            $form->save();

            return $form;
        });
    }
}
