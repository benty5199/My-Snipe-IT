<?php

namespace App\Actions\AssetRequestForm;

use App\Enums\AssetRequestFormState;
use App\Models\AssetRequestForm;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * 管理员退回资产申请单，理由必填。
 *
 * 已签字后退回 → 回到待签字（assigned）并清空原签名；
 * 其余审批环节退回 → 退回修改（returned），由申请人修改后重新提交。
 */
class ReturnAssetRequestFormAction
{
    public static function run(AssetRequestForm $form, User $reviewer, string $reviewNote): AssetRequestForm
    {
        if (trim($reviewNote) === '') {
            throw new InvalidArgumentException('退回必须填写理由。');
        }

        $returnToSigning = $form->status === AssetRequestFormState::Signed;
        $target = $returnToSigning
            ? AssetRequestFormState::Assigned
            : AssetRequestFormState::Returned;

        $form->assertCanTransitionTo($target);

        return DB::transaction(function () use ($form, $reviewer, $reviewNote, $target, $returnToSigning): AssetRequestForm {
            $form->status = $target;
            $form->review_note = $reviewNote;
            $form->reviewed_by = $reviewer->id;
            $form->reviewed_at = now();

            if ($returnToSigning) {
                $form->signature_data = null;
                $form->signed_at = null;
            }

            $form->save();

            return $form;
        });
    }
}
