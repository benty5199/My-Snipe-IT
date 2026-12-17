<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 访客扫码表单 G-1：退还单补充扫码来源字段（与申请单口径一致）。
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('asset_return_forms')) {
            return;
        }

        Schema::table('asset_return_forms', function (Blueprint $table): void {
            if (! Schema::hasColumn('asset_return_forms', 'source')) {
                $table->string('source', 16)->default('app')->after('status');
            }

            if (! Schema::hasColumn('asset_return_forms', 'token_batch')) {
                $table->unsignedBigInteger('token_batch')->nullable()->after('source');
            }

            if (! Schema::hasColumn('asset_return_forms', 'client_ip')) {
                $table->string('client_ip', 45)->nullable()->after('token_batch');
            }

            if (! Schema::hasColumn('asset_return_forms', 'form_token')) {
                $table->string('form_token', 64)->nullable()->after('client_ip');
            }
        });

        Schema::table('asset_return_forms', function (Blueprint $table): void {
            $table->unique('form_token', 'idx_arret_form_token');
            $table->index('token_batch', 'idx_arret_token_batch');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('asset_return_forms')) {
            return;
        }

        Schema::table('asset_return_forms', function (Blueprint $table): void {
            $table->dropUnique('idx_arret_form_token');
            $table->dropIndex('idx_arret_token_batch');
        });

        Schema::table('asset_return_forms', function (Blueprint $table): void {
            foreach (['form_token', 'client_ip', 'token_batch', 'source'] as $column) {
                if (Schema::hasColumn('asset_return_forms', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
