<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 入库明细增加「领用人」：CSV 模板在状态列后新增领用人、位置两列，
 * 审批通过生成资产后，若指定了领用人则自动签出给该用户。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('asset_stock_in_form_items', function (Blueprint $table): void {
            if (! Schema::hasColumn('asset_stock_in_form_items', 'assigned_to')) {
                $table->unsignedInteger('assigned_to')->nullable()->after('byod');
                $table->string('assigned_user_name', 191)->nullable()->after('assigned_to');
            }
        });
    }

    public function down(): void
    {
        Schema::table('asset_stock_in_form_items', function (Blueprint $table): void {
            $table->dropColumn(['assigned_to', 'assigned_user_name']);
        });
    }
};
