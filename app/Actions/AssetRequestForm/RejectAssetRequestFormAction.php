<?php

namespace App\Actions\AssetRequestForm;

use App\Enums\AssetRequestFormState;
use App\Models\AssetRequestForm;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * 管理员拒绝申请单（任意非终态 → 已拒绝）。
 * 拒绝理由必填。
 */
class RejectAssetRequestFormAction
{
    public static function run(AssetRequestForm $form, User $reviewer, string $reviewNote): AssetRequestForm
    {
        if (trim($reviewNote) === '') {
            throw new InvalidArgumentException('拒绝必须填写理由。');
        }

        $form->assertCanTransitionTo(AssetRequestFormState::Rejected);

        return DB::transaction(function () use ($form, $reviewer, $reviewNote): AssetRequestForm {
            $form->status = AssetRequestFormState::Rejected;
            $form->review_note = $reviewNote;
            $form->reviewed_by = $reviewer->id;
            $form->reviewed_at = now();
            $form->save();

            return $form;
        });
    }
}
