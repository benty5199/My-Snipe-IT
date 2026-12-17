<?php

namespace App\Actions\ConsumableRequestForm;

use App\Enums\ConsumableRequestFormState;
use App\Models\ConsumableRequestForm;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * 管理员退回耗材申请单，理由必填。
 *
 * 退回目标取决于当前环节：
 *  - 已签字（signed）后退回 → 回到「待签字」（assigned），并清空原签名，申请人只需重新签字；
 *  - 其余非终态退回 → 「已退回」（returned），申请人修改申请内容后重新提交。
 */
class ReturnConsumableRequestFormAction
{
    public static function run(ConsumableRequestForm $form, User $reviewer, string $reviewNote): ConsumableRequestForm
    {
        if (trim($reviewNote) === '') {
            throw new InvalidArgumentException('退回必须填写理由。');
        }

        $returnToSigning = $form->status === ConsumableRequestFormState::Signed;
        $target = $returnToSigning
            ? ConsumableRequestFormState::Assigned
            : ConsumableRequestFormState::Returned;

        $form->assertCanTransitionTo($target);

        return DB::transaction(function () use ($form, $reviewer, $reviewNote, $target, $returnToSigning): ConsumableRequestForm {
            $form->status = $target;
            $form->review_note = $reviewNote;
            $form->reviewed_by = $reviewer->id;
            $form->reviewed_at = now();

            if ($returnToSigning) {
                // 清空签名，让申请人可以重新签字（否则详情会一直显示旧签名且无法重签）。
                $form->signature_data = null;
                $form->signed_at = null;
            }

            $form->save();

            return $form;
        });
    }
}
