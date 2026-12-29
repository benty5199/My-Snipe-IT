<?php

namespace App\Actions\AssetStockInForm;

use App\Enums\AssetStockInFormState;
use App\Models\Asset;
use App\Models\AssetStockInForm;
use App\Models\AssetStockInFormItem;
use App\Models\Setting;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * 审批通过入库申请单：逐条明细生成正式资产。
 *
 * 全部明细在同一事务内生成，任一条校验失败（资产标签重复等）整体回滚，
 * 单据状态不变，避免出现「一半入库」的脏数据。
 */
class ApproveAssetStockInFormAction
{
    public static function run(AssetStockInForm $form, User $reviewer, string $note = ''): AssetStockInForm
    {
        $form->assertCanTransitionTo(AssetStockInFormState::Approved);

        return DB::transaction(function () use ($form, $reviewer, $note): AssetStockInForm {
            $form->loadMissing('items');

            if ($form->items->isEmpty()) {
                throw new InvalidArgumentException('入库单没有明细，无法通过审批。');
            }

            $created = 0;

            foreach ($form->items as $item) {
                if ($item->isCreated()) {
                    continue;
                }

                $asset = self::createAsset($item, $form, $reviewer);

                $item->asset_id = $asset->id;
                $item->error_message = null;
                $item->save();

                $created++;
            }

            $form->status = AssetStockInFormState::Approved;
            $form->reviewed_by = $reviewer->id;
            $form->reviewed_at = now();
            $form->review_note = $note !== '' ? $note : $form->review_note;
            $form->created_asset_count = (int) $form->created_asset_count + $created;
            $form->save();

            return $form;
        });
    }

    /**
     * 按明细生成单个资产并写入创建审计日志。
     *
     * @throws InvalidArgumentException 资产标签/序列号已存在或资产字段校验失败
     */
    private static function createAsset(AssetStockInFormItem $item, AssetStockInForm $form, User $reviewer): Asset
    {
        $assetTag = trim((string) $item->asset_tag);

        $conflict = Asset::query()->where('asset_tag', $assetTag)->exists();

        if ($conflict) {
            throw new InvalidArgumentException(sprintf(
                '资产标签「%s」已存在，请修改后重新提交。',
                $assetTag,
            ));
        }

        $asset = new Asset;
        $asset->asset_tag = $assetTag;
        $asset->name = $item->name;
        $asset->model_id = $item->model_id;
        $asset->status_id = $item->status_id;
        $asset->serial = filled($item->serial) ? $item->serial : null;
        $asset->purchase_cost = $item->purchase_cost;
        // 资产校验规则为 date_format:Y-m-d，必须传字符串，Carbon 会被判为格式不合法
        $asset->purchase_date = $item->purchase_date?->format('Y-m-d');
        $asset->supplier_id = $item->supplier_id;
        $asset->rtd_location_id = $item->rtd_location_id;
        // 未填当前位置时回退为默认位置（未签出资产的当前位置即默认位置）
        $asset->location_id = $item->location_id ?: $item->rtd_location_id;
        $asset->order_number = $item->order_number;
        $asset->warranty_months = $item->warranty_months;
        $asset->asset_eol_date = $item->asset_eol_date?->format('Y-m-d');
        $asset->expected_checkin = $item->expected_checkin?->format('Y-m-d');
        $asset->requestable = (int) $item->requestable;
        $asset->byod = (int) $item->byod;
        $asset->notes = $item->notes;
        $asset->company_id = $form->company_id ?: $reviewer->company_id;
        $asset->created_by = $reviewer->id;

        // 型号字段集里的自定义字段（键名即 assets 表的 _snipeit_xxx 列）
        foreach ((array) ($item->custom_fields ?? []) as $field => $value) {
            if (is_string($field) && str_starts_with($field, '_snipeit_')) {
                $asset->{$field} = $value;
            }
        }

        if ($item->next_audit_date) {
            $asset->next_audit_date = $item->next_audit_date->format('Y-m-d');
        } else {
            $auditInterval = Setting::getSettings()->audit_interval;

            if (! empty($auditInterval)) {
                $asset->next_audit_date = Carbon::now()->addMonths((int) $auditInterval)->toDateString();
            }
        }

        if (! $asset->isValid()) {
            throw new InvalidArgumentException(sprintf(
                '资产「%s」校验失败：%s',
                $assetTag,
                implode(' ', $asset->getErrors()->all()),
            ));
        }

        $asset->save();

        // 图片在提交时暂存于 storage，审批通过后才移动到资产图片目录
        if ($item->image) {
            $asset->image = self::publishImage($item, $asset);
            $asset->save();
        }

        $asset->logCreate('资产入库单 '.$form->form_no);

        // 指定了领用人时，入库即签出（直接写签出关系与审计，不触发通知事件）
        if ($item->assigned_to && ($assignee = \App\Models\User::query()->find($item->assigned_to))) {
            $asset->assignedTo()->associate($assignee);
            $asset->last_checkout = now();
            $asset->save();
            $asset->logCheckout('资产入库单 '.$form->form_no.'，入库即签出', $assignee);
        }

        return $asset;
    }

    /**
     * 将暂存的入库图片发布到资产图片目录，返回资产图片文件名。
     */
    private static function publishImage(AssetStockInFormItem $item, Asset $asset): ?string
    {
        $source = \Illuminate\Support\Facades\Storage::path($item->image);

        if (! is_file($source)) {
            return null;
        }

        $filename = 'asset-stockin-'.$asset->id.'-'.basename($source);
        $destination = public_path('uploads/assets/'.$filename);

        if (! is_dir(dirname($destination))) {
            mkdir(dirname($destination), 0755, true);
        }

        if (! @copy($source, $destination)) {
            return null;
        }

        return $filename;
    }
}
