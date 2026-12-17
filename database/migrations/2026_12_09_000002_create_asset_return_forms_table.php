<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ARF DB-2: 资产退还表单（表单式退还，与现有快速申请流程并存）。
 *
 * 状态 status：draft / submitted / viewed / approved / returned / rejected。
 * 退还资产限本人已领用资产（应用层校验）。
 * 电子签名 signature_data 为压缩图 base64，存 mediumText。
 *
 * 无外键约束（遵循项目迁移规范），关联完整性由应用层保证。
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('asset_return_forms')) {
            Schema::create('asset_return_forms', function (Blueprint $table): void {
                $table->bigIncrements('id');
                $table->unsignedInteger('user_id');
                $table->unsignedInteger('company_id')->nullable();

                // 申请人信息快照（默认从 users/departments/locations 带出，可修改）
                $table->string('department', 191)->nullable();
                $table->string('applicant_name', 191);
                $table->string('employee_number', 191)->nullable();
                $table->string('phone', 50)->nullable();
                $table->string('office_location', 191)->nullable();

                // 退还资产信息（从本人已领用资产带出）
                $table->unsignedInteger('asset_id');
                $table->string('device_model', 191)->nullable();
                $table->string('asset_tag', 191);
                $table->string('serial', 191)->nullable();

                // 电子签名（压缩后 base64）与签字时间
                $table->mediumText('signature_data')->nullable();
                $table->dateTime('signed_at')->nullable();

                // 补充说明（申请人）与管理员意见/退回理由
                $table->text('extra_note')->nullable();
                $table->text('review_note')->nullable();
                $table->unsignedInteger('reviewed_by')->nullable();
                $table->dateTime('reviewed_at')->nullable();
                $table->dateTime('returned_at')->nullable();

                $table->string('status', 32)->default('draft');

                $table->timestamps();
                $table->softDeletes();

                $table->index('user_id', 'idx_arret_user');
                $table->index('company_id', 'idx_arret_company');
                $table->index(['user_id', 'status'], 'idx_arret_user_status');
                $table->index(['status', 'created_at'], 'idx_arret_status_created');
                $table->index('asset_id', 'idx_arret_asset');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('asset_return_forms')) {
            Schema::drop('asset_return_forms');
        }
    }
};
