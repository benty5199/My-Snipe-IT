<?php

namespace App\Actions\AssetRequestForm;

use App\Enums\AssetRequestFormState;
use App\Models\Asset;
use App\Models\AssetRequestForm;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * 管理员为申请单分配设备（已查看 → 已分配，待申请人签字）。
 *
 * 从库存选择具体资产，型号/资产号/序列号写入快照。
 * 校验该资产当前未被签出（assigned_to 为空），避免重复分配。
 */
class AssignAssetRequestFormAction
{
    public static function run(AssetRequestForm $form, Asset $asset, User $reviewer): AssetRequestForm
    {
        $form->assertCanTransitionTo(AssetRequestFormState::Assigned);

        $asset->loadMissing('model:id,category_id');
        $assetCategoryId = $asset->model?->category_id;

        if (! is_null($form->requested_category_id) && (int) $assetCategoryId !== (int) $form->requested_category_id) {
            throw new InvalidArgumentException('所选资产不属于申请设备类型，无法分配。');
        }

        if (! is_null($asset->assigned_to) || ! is_null($asset->assigned_type)) {
            throw new InvalidArgumentException('所选资产已被签出，无法分配。');
        }

        if (! $asset->availableForCheckout()) {
            throw new InvalidArgumentException('所选资产当前状态不可领用，无法分配。');
        }

        return DB::transaction(function () use ($form, $asset, $reviewer): AssetRequestForm {
            $form->assigned_asset_id = $asset->id;
            $form->assigned_model_id = $asset->model_id;
            $form->assigned_asset_tag = $asset->asset_tag;
            $form->assigned_serial = $asset->serial;
            $form->status = AssetRequestFormState::Assigned;
            $form->reviewed_by = $reviewer->id;
            $form->reviewed_at = now();
            // 每次分配都要求重新签字，避免待签字状态残留历史签名。
            $form->signature_data = null;
            $form->signed_at = null;
            $form->save();

            return $form;
        });
    }
}
