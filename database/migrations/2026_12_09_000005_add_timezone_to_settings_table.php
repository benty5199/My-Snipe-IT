<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 本地化设置新增时区选项：管理员可在「更新本地化设置」中选择系统时区。
 *
 * 为空时沿用 .env 的 APP_TIMEZONE。
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('settings', 'timezone')) {
            return;
        }

        Schema::table('settings', function (Blueprint $table): void {
            $table->string('timezone', 64)->nullable()->after('week_start');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('settings', 'timezone')) {
            return;
        }

        Schema::table('settings', function (Blueprint $table): void {
            $table->dropColumn('timezone');
        });
    }
};
