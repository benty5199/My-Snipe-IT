<?php

namespace App\Actions\ConsumableRequestForm;

use App\Enums\ConsumableRequestFormState;
use App\Models\Consumable;
use App\Models\ConsumableRequestForm;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * 管理员填写分配信息（已查看 → 已分配，待申请人签字）。
 *
 * 记录分配的型号、数量与补充说明；因耗材不跟踪单件资产，此处不操作库存。
 */
class AssignConsumableRequestFormAction
{
    public static function run(
        ConsumableRequestForm $form,
        Consumable $consumable,
        int $quantity,
        ?string $extraNote,
        User $reviewer,
    ): ConsumableRequestForm {
        $form->assertCanTransitionTo(ConsumableRequestFormState::Assigned);

        if (! is_null($form->requested_category_id) && $consumable->category_id !== $form->requested_category_id) {
            throw new InvalidArgumentException('所选耗材不属于申请耗材类型，无法分配。');
        }

        if ($quantity < 1) {
            throw new InvalidArgumentException('分配数量必须大于 0。');
        }

        return DB::transaction(function () use ($form, $consumable, $quantity, $extraNote, $reviewer): ConsumableRequestForm {
            $form->assigned_consumable_id = $consumable->id;
            $form->assigned_consumable_name = $consumable->name;
            $form->assigned_quantity = $quantity;
            if (! is_null($extraNote)) {
                $form->extra_note = $extraNote;
            }
            $form->status = ConsumableRequestFormState::Assigned;
            $form->reviewed_by = $reviewer->id;
            $form->reviewed_at = now();
            // 每次分配都要求重新签字：清空历史签名，避免「待签字」却显示旧签名而无法重签。
            $form->signature_data = null;
            $form->signed_at = null;
            $form->save();

            return $form;
        });
    }
}
