<?php

namespace App\Actions\AssetRequestForm;

use App\Enums\AssetRequestFormState;
use App\Models\AssetRequestForm;
use Illuminate\Support\Facades\DB;

/**
 * 提交资产领用申请单（草稿/被退回 → 已提交）。
 * 提交时清空上次退回理由，等待管理员查看。
 */
class SubmitAssetRequestFormAction
{
    public static function run(AssetRequestForm $form): AssetRequestForm
    {
        $form->assertCanTransitionTo(AssetRequestFormState::Submitted);

        return DB::transaction(function () use ($form): AssetRequestForm {
            $form->status = AssetRequestFormState::Submitted;
            $form->review_note = null;
            $form->save();

            return $form;
        });
    }
}
