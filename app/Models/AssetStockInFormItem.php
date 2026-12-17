<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 资产入库明细。
 *
 * 单个入库只有 1 条；CSV 批量导入为 N 条。型号 / 状态 / 供应商 / 位置
 * 存 id + 名称快照，历史记录不随字典改名而变化。
 */
class AssetStockInFormItem extends Model
{
    use HasFactory;

    protected $table = 'asset_stock_in_form_items';

    protected $fillable = [
        'asset_stock_in_form_id',
        'row_number',
        'asset_tag',
        'name',
        'model_id',
        'model_name',
        'category_id',
        'category_name',
        'status_id',
        'status_name',
        'serial',
        'purchase_cost',
        'purchase_date',
        'supplier_id',
        'supplier_name',
        'rtd_location_id',
        'location_name',
        'location_id',
        'current_location_name',
        'order_number',
        'warranty_months',
        'asset_eol_date',
        'expected_checkin',
        'next_audit_date',
        'requestable',
        'byod',
        'assigned_to',
        'assigned_user_name',
        'image',
        'custom_fields',
        'notes',
        'asset_id',
        'error_message',
    ];

    protected $casts = [
        'asset_stock_in_form_id' => 'int',
        'row_number' => 'int',
        'model_id' => 'int',
        'category_id' => 'int',
        'status_id' => 'int',
        'supplier_id' => 'int',
        'rtd_location_id' => 'int',
        'location_id' => 'int',
        'asset_id' => 'int',
        'warranty_months' => 'int',
        'requestable' => 'bool',
        'byod' => 'bool',
        'assigned_to' => 'int',
        'purchase_cost' => 'decimal:2',
        'purchase_date' => 'date',
        'asset_eol_date' => 'date',
        'expected_checkin' => 'date',
        'next_audit_date' => 'date',
        'custom_fields' => 'array',
    ];

    /**
     * 所属入库申请单。
     *
     * @return BelongsTo<AssetStockInForm, $this>
     */
    public function form(): BelongsTo
    {
        return $this->belongsTo(AssetStockInForm::class, 'asset_stock_in_form_id');
    }

    /**
     * 审批通过后生成的资产。
     *
     * @return BelongsTo<Asset, $this>
     */
    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'asset_id');
    }

    /**
     * 是否已生成资产。
     */
    public function isCreated(): bool
    {
        return ! is_null($this->asset_id);
    }
}
