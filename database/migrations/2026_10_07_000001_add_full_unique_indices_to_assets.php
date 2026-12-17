<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * DB-1: 为 assets 表建立跨全表（含软删除）的唯一约束。
 *
 * 依据 DB-0 只读审计（MariaDB 11.4.13，utf8mb4_uca1400_ai_ci）：
 * - 空库，无重复 Asset Tag / Serial；
 * - asset_tag 与 serial 均为 varchar(191)，可空。
 *
 * 设计要点：
 * - UNIQUE 索引天然覆盖软删除行（deleted_at 不参与键），满足"全表含软删除唯一"；
 * - 唯一索引允许多个 NULL 共存（其中 serial 为空时允许多条记录）；
 * - serial 已有单列普通索引 assets_serial_index，升级为唯一索引后它冗余，故删除替换；
 * - asset_tag 仅保留用于软删除查询的复合索引 assets_deleted_at_asset_tag_index（不删除）。
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('assets', function (Blueprint $table) {
            $table->unique('asset_tag', 'uq_assets_asset_tag_all');

            $table->dropIndex('assets_serial_index');
            $table->unique('serial', 'uq_assets_serial_all');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('assets', function (Blueprint $table) {
            $table->dropUnique('uq_assets_asset_tag_all');
            $table->dropUnique('uq_assets_serial_all');
            $table->index('serial', 'assets_serial_index');
        });
    }
};
