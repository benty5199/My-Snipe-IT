<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ARF DB-1: 资产领用申请表单（表单式申请，与现有 checkout_requests 快速申请并存）。
 *
 * 状态 status：draft / submitted / viewed / assigned / signed / approved / returned / rejected。
 * 个人信息与分配信息均存快照，避免用户资料/资产归属变更后历史失真。
 * 电子签名 signature_data 为压缩图 base64，存 mediumText。
 *
 * 无外键约束（遵循项目迁移规范），关联完整性由应用层保证。
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('asset_request_forms')) {
            Schema::create('asset_request_forms', function (Blueprint $table): void {
                $table->bigIncrements('id');
                $table->unsignedInteger('user_id');
                $table->unsignedInteger('company_id')->nullable();

                // 申请人信息快照（默认从 users/departments/locations 带出，可修改）
                $table->string('department', 191)->nullable();
                $table->string('applicant_name', 191);
                $table->string('employee_number', 191)->nullable();
                $table->string('phone', 50)->nullable();
                $table->string('office_location', 191)->nullable();

                // 申请设备类型（下拉自 models）
                $table->unsignedInteger('requested_model_id');
                $table->string('requested_model_name', 191)->nullable();

                $table->string('status', 32)->default('draft');

                // 管理员分配结果快照
                $table->unsignedInteger('assigned_asset_id')->nullable();
                $table->unsignedInteger('assigned_model_id')->nullable();
                $table->string('assigned_asset_tag', 191)->nullable();
                $table->string('assigned_serial', 191)->nullable();

                // 电子签名（压缩后 base64）与签字时间
                $table->mediumText('signature_data')->nullable();
                $table->dateTime('signed_at')->nullable();

                // 补充说明（申请人）与管理员意见/退回理由
                $table->text('extra_note')->nullable();
                $table->text('review_note')->nullable();
                $table->unsignedInteger('reviewed_by')->nullable();
                $table->dateTime('reviewed_at')->nullable();

                $table->timestamps();
                $table->softDeletes();

                $table->index('user_id', 'idx_arf_user');
                $table->index('company_id', 'idx_arf_company');
                $table->index(['user_id', 'status'], 'idx_arf_user_status');
                $table->index(['status', 'created_at'], 'idx_arf_status_created');
                $table->index('assigned_asset_id', 'idx_arf_assigned_asset');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('asset_request_forms')) {
            Schema::drop('asset_request_forms');
        }
    }
};
