<?php

namespace App\Actions\AssetReturnForm;

use App\Enums\AssetReturnFormState;
use App\Models\AssetReturnForm;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * 管理员退回资产退还单让申请人修改（任意非终态 → 已退回）。
 * 退回理由必填。
 */
class ReturnAssetReturnFormAction
{
    public static function run(AssetReturnForm $form, User $reviewer, string $reviewNote): AssetReturnForm
    {
        if (trim($reviewNote) === '') {
            throw new InvalidArgumentException('退回必须填写理由。');
        }

        $form->assertCanTransitionTo(AssetReturnFormState::Returned);

        return DB::transaction(function () use ($form, $reviewer, $reviewNote): AssetReturnForm {
            $form->status = AssetReturnFormState::Returned;
            $form->review_note = $reviewNote;
            $form->reviewed_by = $reviewer->id;
            $form->reviewed_at = now();
            $form->save();

            return $form;
        });
    }
}
