<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ARF DB-3: 退还单支持「代填」。
 *
 * user_id 保持为被退还员工（单据归属人），
 * created_by 记录实际提交账号（代填人），便于代填人回看自己提交的单据。
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('asset_return_forms') && ! Schema::hasColumn('asset_return_forms', 'created_by')) {
            Schema::table('asset_return_forms', function (Blueprint $table): void {
                $table->unsignedInteger('created_by')->nullable()->after('user_id');
                $table->index('created_by', 'idx_arret_created_by');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('asset_return_forms') && Schema::hasColumn('asset_return_forms', 'created_by')) {
            Schema::table('asset_return_forms', function (Blueprint $table): void {
                $table->dropIndex('idx_arret_created_by');
                $table->dropColumn('created_by');
            });
        }
    }
};
