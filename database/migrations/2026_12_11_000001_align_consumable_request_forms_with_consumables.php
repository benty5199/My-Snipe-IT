<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 耗材申请表单字段对齐耗材表（consumables）数据源：
 *  - 申请人不再填写型号，删除 requested_model_* 列；
 *  - 管理员分配的「耗材型号」选项来自 consumables.name，assigned_model_* 重命名为 assigned_consumable_*。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('consumable_request_forms', function (Blueprint $table): void {
            if (Schema::hasColumn('consumable_request_forms', 'requested_model_id')) {
                $table->dropColumn('requested_model_id');
            }
            if (Schema::hasColumn('consumable_request_forms', 'requested_model_name')) {
                $table->dropColumn('requested_model_name');
            }
        });

        Schema::table('consumable_request_forms', function (Blueprint $table): void {
            if (Schema::hasColumn('consumable_request_forms', 'assigned_model_id')) {
                $table->renameColumn('assigned_model_id', 'assigned_consumable_id');
            }
            if (Schema::hasColumn('consumable_request_forms', 'assigned_model_name')) {
                $table->renameColumn('assigned_model_name', 'assigned_consumable_name');
            }
        });
    }

    public function down(): void
    {
        Schema::table('consumable_request_forms', function (Blueprint $table): void {
            if (Schema::hasColumn('consumable_request_forms', 'assigned_consumable_id')) {
                $table->renameColumn('assigned_consumable_id', 'assigned_model_id');
            }
            if (Schema::hasColumn('consumable_request_forms', 'assigned_consumable_name')) {
                $table->renameColumn('assigned_consumable_name', 'assigned_model_name');
            }
        });

        Schema::table('consumable_request_forms', function (Blueprint $table): void {
            if (! Schema::hasColumn('consumable_request_forms', 'requested_model_id')) {
                $table->unsignedInteger('requested_model_id')->nullable()->after('requested_category_name');
            }
            if (! Schema::hasColumn('consumable_request_forms', 'requested_model_name')) {
                $table->string('requested_model_name', 191)->nullable()->after('requested_model_id');
            }
        });
    }
};
