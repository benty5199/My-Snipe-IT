<?php

namespace App\Actions\ConsumableRequestForm;

use App\Enums\ConsumableRequestFormState;
use App\Models\ConsumableRequestForm;
use Illuminate\Support\Facades\DB;

/**
 * 提交耗材申请单（草稿/被退回 → 已提交），并清空上次退回理由。
 */
class SubmitConsumableRequestFormAction
{
    public static function run(ConsumableRequestForm $form): ConsumableRequestForm
    {
        $form->assertCanTransitionTo(ConsumableRequestFormState::Submitted);

        return DB::transaction(function () use ($form): ConsumableRequestForm {
            $form->status = ConsumableRequestFormState::Submitted;
            $form->review_note = null;
            $form->save();

            return $form;
        });
    }
}
