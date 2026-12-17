<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 访客扫码表单：耗材申请单补充扫码来源字段（与 asset_request_forms 保持一致）。
 *
 * source      : app / web / qr，区分表单入口
 * token_batch : 提交时所用的二维码批次（guest_form_tokens.id）
 * client_ip   : 提交端 IP，用于异常追溯
 * form_token  : 提交后返回给扫码人的表单凭证，凭它刷新状态与签字
 * created_by  : 实际提交账号（扫码场景为 guest）
 * match_status: matched / unmatched，标记申请人是否已匹配到系统用户
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('consumable_request_forms')) {
            return;
        }

        Schema::table('consumable_request_forms', function (Blueprint $table): void {
            if (! Schema::hasColumn('consumable_request_forms', 'source')) {
                $table->string('source', 16)->default('app')->after('status');
            }

            if (! Schema::hasColumn('consumable_request_forms', 'token_batch')) {
                $table->unsignedBigInteger('token_batch')->nullable()->after('source');
            }

            if (! Schema::hasColumn('consumable_request_forms', 'client_ip')) {
                $table->string('client_ip', 45)->nullable()->after('token_batch');
            }

            if (! Schema::hasColumn('consumable_request_forms', 'form_token')) {
                $table->string('form_token', 64)->nullable()->after('client_ip');
            }

            if (! Schema::hasColumn('consumable_request_forms', 'created_by')) {
                $table->unsignedInteger('created_by')->nullable()->after('form_token');
            }

            if (! Schema::hasColumn('consumable_request_forms', 'match_status')) {
                $table->string('match_status', 16)->nullable()->after('created_by');
            }
        });

        if (! $this->hasIndex('consumable_request_forms', 'idx_crf_form_token')) {
            Schema::table('consumable_request_forms', function (Blueprint $table): void {
                $table->unique('form_token', 'idx_crf_form_token');
            });
        }

        if (! $this->hasIndex('consumable_request_forms', 'idx_crf_token_batch')) {
            Schema::table('consumable_request_forms', function (Blueprint $table): void {
                $table->index('token_batch', 'idx_crf_token_batch');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('consumable_request_forms')) {
            return;
        }

        Schema::table('consumable_request_forms', function (Blueprint $table): void {
            if ($this->hasIndex('consumable_request_forms', 'idx_crf_form_token')) {
                $table->dropUnique('idx_crf_form_token');
            }

            if ($this->hasIndex('consumable_request_forms', 'idx_crf_token_batch')) {
                $table->dropIndex('idx_crf_token_batch');
            }
        });

        Schema::table('consumable_request_forms', function (Blueprint $table): void {
            foreach (['match_status', 'created_by', 'form_token', 'client_ip', 'token_batch', 'source'] as $column) {
                if (Schema::hasColumn('consumable_request_forms', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }

    /**
     * 索引是否已存在（避免重复执行时抛错）。
     */
    private function hasIndex(string $table, string $index): bool
    {
        return collect(Schema::getIndexes($table))
            ->contains(fn (array $item): bool => ($item['name'] ?? null) === $index);
    }
};
