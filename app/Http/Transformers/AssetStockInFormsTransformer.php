<?php

namespace App\Http\Transformers;

use App\Models\AssetStockInForm;
use App\Models\AssetStockInFormItem;

/**
 * 资产入库申请单 API Transformer。
 *
 * 列表视图 transformForms() / transformForm() 返回摘要；
 * 详情视图 transformFormDetail() 额外返回明细 items。
 */
class AssetStockInFormsTransformer
{
    /**
     * @param  iterable<AssetStockInForm>  $forms
     * @return array<string, mixed>
     */
    public function transformForms(iterable $forms, int $total): array
    {
        return [
            'total' => $total,
            'rows' => collect($forms)->map(fn (AssetStockInForm $f): array => $this->transformForm($f))->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function transformForm(AssetStockInForm $form): array
    {
        return $this->baseFields($form);
    }

    /**
     * @return array<string, mixed>
     */
    public function transformFormDetail(AssetStockInForm $form): array
    {
        return array_merge($this->baseFields($form), [
            'items' => $form->items->map(fn (AssetStockInFormItem $item): array => $this->transformItem($item))->all(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function baseFields(AssetStockInForm $form): array
    {
        return [
            'id' => (int) $form->id,
            'form_no' => $form->form_no,
            'type' => $form->type,
            'type_label' => $form->isImport() ? '批量导入' : '单个录入',
            'status' => $form->status->value,
            'status_label' => $form->status->label(),
            'status_color' => $form->status->color(),
            'item_count' => (int) $form->item_count,
            'created_asset_count' => (int) $form->created_asset_count,
            'creator' => $form->creator ? [
                'id' => (int) $form->creator->id,
                'name' => $form->creator->getFullNameAttribute(),
            ] : null,
            'reviewer' => $form->reviewer ? [
                'id' => (int) $form->reviewer->id,
                'name' => $form->reviewer->getFullNameAttribute(),
            ] : null,
            'is_owner' => $form->isCreatedBy(auth()->user()),
            'submitted_at' => optional($form->submitted_at)->toDateTimeString(),
            'reviewed_at' => optional($form->reviewed_at)->toDateTimeString(),
            'review_note' => $form->review_note,
            'note' => $form->note,
            'source_file_name' => $form->source_file_name,
            'created_at' => optional($form->created_at)->toDateTimeString(),
            'updated_at' => optional($form->updated_at)->toDateTimeString(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function transformItem(AssetStockInFormItem $item): array
    {
        return [
            'id' => (int) $item->id,
            'row_number' => (int) $item->row_number,
            'asset_tag' => $item->asset_tag,
            'name' => $item->name,
            'model_name' => $item->model_name,
            'category_name' => $item->category_name,
            'status_name' => $item->status_name,
            'serial' => $item->serial,
            'asset_id' => $item->asset_id ? (int) $item->asset_id : null,
            'error_message' => $item->error_message,
        ];
    }
}
