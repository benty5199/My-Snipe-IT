<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 入库明细扩展：支持单个入库表单的全部可选字段。
 *
 * 设备类型（分类）作为独立必填项存入快照；其余可选字段与 assets 表同名，
 * 审批通过时按名写入资产。custom_fields 以 JSON 保存型号字段集的值。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('asset_stock_in_form_items', function (Blueprint $table): void {
            if (! Schema::hasColumn('asset_stock_in_form_items', 'category_id')) {
                $table->unsignedInteger('category_id')->nullable()->after('model_name');
                $table->string('category_name', 191)->nullable()->after('category_id');
            }

            if (! Schema::hasColumn('asset_stock_in_form_items', 'location_id')) {
                $table->unsignedInteger('location_id')->nullable()->after('location_name');
                $table->string('current_location_name', 191)->nullable()->after('location_id');
            }

            if (! Schema::hasColumn('asset_stock_in_form_items', 'order_number')) {
                $table->string('order_number', 191)->nullable();
                $table->unsignedInteger('warranty_months')->nullable();
                $table->date('asset_eol_date')->nullable();
                $table->date('expected_checkin')->nullable();
                $table->date('next_audit_date')->nullable();
                $table->boolean('requestable')->default(0);
                $table->boolean('byod')->default(0);
                $table->string('image', 191)->nullable();
                $table->text('custom_fields')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('asset_stock_in_form_items', function (Blueprint $table): void {
            $table->dropColumn([
                'category_id',
                'category_name',
                'location_id',
                'current_location_name',
                'order_number',
                'warranty_months',
                'asset_eol_date',
                'expected_checkin',
                'next_audit_date',
                'requestable',
                'byod',
                'image',
                'custom_fields',
            ]);
        });
    }
};
