<?php

namespace App\Actions\ConsumableRequestForm;

use App\Enums\ConsumableRequestFormState;
use App\Models\ConsumableRequestForm;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * 管理员查看耗材申请单（已提交 → 已查看，待分配）。
 */
class ViewConsumableRequestFormAction
{
    public static function run(ConsumableRequestForm $form, User $reviewer): ConsumableRequestForm
    {
        $form->assertCanTransitionTo(ConsumableRequestFormState::Viewed);

        return DB::transaction(function () use ($form, $reviewer): ConsumableRequestForm {
            $form->status = ConsumableRequestFormState::Viewed;
            $form->reviewed_by = $reviewer->id;
            $form->reviewed_at = now();
            $form->save();

            return $form;
        });
    }
}
