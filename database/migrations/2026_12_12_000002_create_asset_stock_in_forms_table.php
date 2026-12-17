<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 资产入库申请单。
 *
 * 所有资产新增（单个录入 / CSV 批量导入）先落为入库申请单，经审批中心
 * 「资产入库」审批通过后才真正写入 assets 表，保证入库动作留痕可追溯。
 *
 * status：submitted / viewed / approved / returned / rejected。
 * 无外键约束（遵循项目迁移规范），关联完整性由应用层保证。
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('asset_stock_in_forms')) {
            Schema::create('asset_stock_in_forms', function (Blueprint $table): void {
                $table->bigIncrements('id');
                $table->string('form_no', 32)->unique();
                $table->string('type', 16)->default('single');
                $table->string('status', 32)->default('submitted');
                $table->unsignedInteger('company_id')->nullable();
                $table->unsignedInteger('created_by');
                $table->dateTime('submitted_at')->nullable();
                $table->unsignedInteger('reviewed_by')->nullable();
                $table->dateTime('reviewed_at')->nullable();
                $table->text('review_note')->nullable();
                $table->text('note')->nullable();
                $table->string('source_file_name', 191)->nullable();
                $table->unsignedInteger('item_count')->default(0);
                $table->unsignedInteger('created_asset_count')->default(0);
                $table->timestamps();
                $table->softDeletes();

                $table->index('created_by', 'idx_asi_created_by');
                $table->index('company_id', 'idx_asi_company');
                $table->index(['status', 'created_at'], 'idx_asi_status_created');
                $table->index('type', 'idx_asi_type');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('asset_stock_in_forms')) {
            Schema::drop('asset_stock_in_forms');
        }
    }
};
