<?php

namespace App\Actions\AssetReturnForm;

use App\Enums\AssetReturnFormState;
use App\Models\AssetReturnForm;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * 管理员拒绝资产退还单（任意非终态 → 已拒绝）。
 * 拒绝理由必填。
 */
class RejectAssetReturnFormAction
{
    public static function run(AssetReturnForm $form, User $reviewer, string $reviewNote): AssetReturnForm
    {
        if (trim($reviewNote) === '') {
            throw new InvalidArgumentException('拒绝必须填写理由。');
        }

        $form->assertCanTransitionTo(AssetReturnFormState::Rejected);

        return DB::transaction(function () use ($form, $reviewer, $reviewNote): AssetReturnForm {
            $form->status = AssetReturnFormState::Rejected;
            $form->review_note = $reviewNote;
            $form->reviewed_by = $reviewer->id;
            $form->reviewed_at = now();
            $form->save();

            return $form;
        });
    }
}
