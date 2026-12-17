<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ARF DB-3: 申请单的「申请设备类型」改取资产分类（categories，category_type=asset）。
 *
 * 新增 requested_category_id / requested_category_name 存分类快照；
 * 原 requested_model_id 保留用于历史记录，改为可空。
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('asset_request_forms')) {
            return;
        }

        if (! Schema::hasColumn('asset_request_forms', 'requested_category_id')) {
            Schema::table('asset_request_forms', function (Blueprint $table): void {
                $table->unsignedInteger('requested_category_id')->nullable()->after('office_location');
                $table->string('requested_category_name', 191)->nullable()->after('requested_category_id');
            });
        }

        Schema::table('asset_request_forms', function (Blueprint $table): void {
            $table->unsignedInteger('requested_model_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('asset_request_forms')) {
            return;
        }

        if (Schema::hasColumn('asset_request_forms', 'requested_category_id')) {
            Schema::table('asset_request_forms', function (Blueprint $table): void {
                $table->dropColumn(['requested_category_id', 'requested_category_name']);
            });
        }
    }
};
