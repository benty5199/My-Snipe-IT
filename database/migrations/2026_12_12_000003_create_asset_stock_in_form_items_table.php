<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 资产入库申请单明细（单个入库为 1 条，CSV 批量导入为 N 条）。
 *
 * 型号 / 状态 / 供应商 / 位置 同时存 id 与名称快照，避免字典改名后
 * 历史入库记录失真。asset_id 在审批通过生成资产后回写。
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('asset_stock_in_form_items')) {
            Schema::create('asset_stock_in_form_items', function (Blueprint $table): void {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('asset_stock_in_form_id');
                $table->unsignedInteger('row_number')->nullable();

                $table->string('asset_tag', 191);
                $table->string('name', 191)->nullable();
                $table->unsignedInteger('model_id')->nullable();
                $table->string('model_name', 191)->nullable();
                $table->unsignedInteger('status_id')->nullable();
                $table->string('status_name', 191)->nullable();
                $table->string('serial', 191)->nullable();
                $table->decimal('purchase_cost', 20, 2)->nullable();
                $table->date('purchase_date')->nullable();
                $table->unsignedInteger('supplier_id')->nullable();
                $table->string('supplier_name', 191)->nullable();
                $table->unsignedInteger('rtd_location_id')->nullable();
                $table->string('location_name', 191)->nullable();
                $table->text('notes')->nullable();

                $table->unsignedInteger('asset_id')->nullable();
                $table->text('error_message')->nullable();

                $table->timestamps();

                $table->index('asset_stock_in_form_id', 'idx_asii_form');
                $table->index('asset_tag', 'idx_asii_asset_tag');
                $table->index('asset_id', 'idx_asii_asset');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('asset_stock_in_form_items')) {
            Schema::drop('asset_stock_in_form_items');
        }
    }
};
