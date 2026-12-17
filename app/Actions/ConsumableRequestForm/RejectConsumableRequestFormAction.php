<?php

namespace App\Actions\ConsumableRequestForm;

use App\Enums\ConsumableRequestFormState;
use App\Models\ConsumableRequestForm;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * 管理员拒绝耗材申请单（任意非终态 → 已拒绝），理由必填。
 */
class RejectConsumableRequestFormAction
{
    public static function run(ConsumableRequestForm $form, User $reviewer, string $reviewNote): ConsumableRequestForm
    {
        if (trim($reviewNote) === '') {
            throw new InvalidArgumentException('拒绝必须填写理由。');
        }

        $form->assertCanTransitionTo(ConsumableRequestFormState::Rejected);

        return DB::transaction(function () use ($form, $reviewer, $reviewNote): ConsumableRequestForm {
            $form->status = ConsumableRequestFormState::Rejected;
            $form->review_note = $reviewNote;
            $form->reviewed_by = $reviewer->id;
            $form->reviewed_at = now();
            $form->save();

            return $form;
        });
    }
}
