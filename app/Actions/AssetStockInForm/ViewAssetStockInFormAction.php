<?php

namespace App\Actions\AssetStockInForm;

use App\Enums\AssetStockInFormState;
use App\Models\AssetStockInForm;
use App\Models\User;

/**
 * 审批人查看入库申请单：已提交 → 已查看。
 *
 * 仅在 submitted 状态推进；其余状态（含已被他人推进）忽略，
 * 保证重复打开详情页幂等。
 */
class ViewAssetStockInFormAction
{
    public static function run(AssetStockInForm $form, User $reviewer): AssetStockInForm
    {
        if ($form->status !== AssetStockInFormState::Submitted) {
            return $form;
        }

        $form->assertCanTransitionTo(AssetStockInFormState::Viewed);

        $form->status = AssetStockInFormState::Viewed;
        $form->save();

        return $form;
    }
}
