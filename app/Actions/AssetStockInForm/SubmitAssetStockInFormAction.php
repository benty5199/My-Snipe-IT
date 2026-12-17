<?php

namespace App\Actions\AssetStockInForm;

use App\Enums\AssetStockInFormState;
use App\Models\AssetStockInForm;
use App\Models\User;

/**
 * 提交 / 重新提交入库申请单。
 *
 * 新建单据由控制器直接以 submitted 状态落库；本 Action 负责
 * 「已退回 → 重新提交」，刷新提交时间供审批人重新排序处理。
 */
class SubmitAssetStockInFormAction
{
    public static function run(AssetStockInForm $form, User $submitter): AssetStockInForm
    {
        $form->assertCanTransitionTo(AssetStockInFormState::Submitted);

        $form->status = AssetStockInFormState::Submitted;
        $form->submitted_at = now();
        $form->save();

        return $form;
    }
}
