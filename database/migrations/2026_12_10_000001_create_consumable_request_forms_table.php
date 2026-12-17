<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 耗材申请表单（CRF）建表。
 *
 * 与资产领用申请单（asset_request_forms）结构对齐：
 * 申请人信息与分配结果均存快照；回收数量仅作记录字段，不影响库存。
 * 无外键约束（遵循项目迁移规范），关联完整性由应用层保证。
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('consumable_request_forms')) {
            Schema::create('consumable_request_forms', function (Blueprint $table): void {
                $table->bigIncrements('id');
                $table->string('form_no', 32)->unique();
                $table->unsignedInteger('user_id');
                $table->unsignedInteger('company_id')->nullable();

                // 申请人信息快照（默认从 users/departments/locations 带出，可修改）
                $table->string('department', 191);
                $table->string('applicant_name', 191);
                $table->string('employee_number', 191);
                $table->string('phone', 50);
                $table->string('office_location', 191);

                // 申请内容：耗材类型（consumables.category_id 对应分类）、数量
                $table->unsignedInteger('requested_category_id');
                $table->string('requested_category_name', 191)->nullable();
                $table->unsignedInteger('requested_model_id')->nullable();
                $table->string('requested_model_name', 191)->nullable();
                $table->unsignedSmallInteger('requested_quantity')->default(1);
                // 回收数量：回收的旧耗材数量，仅记录，不回补库存
                $table->unsignedSmallInteger('recycle_quantity')->default(0);

                $table->string('status', 32)->default('draft');

                // 管理员分配结果快照
                $table->unsignedInteger('assigned_model_id')->nullable();
                $table->string('assigned_model_name', 191)->nullable();
                $table->unsignedSmallInteger('assigned_quantity')->nullable();

                // 补充说明（非标准信息，耗材管理员填写）
                $table->text('extra_note')->nullable();

                // 电子签名（压缩后 base64）与签字时间
                $table->mediumText('signature_data')->nullable();
                $table->dateTime('signed_at')->nullable();

                // 审批意见/退回理由
                $table->text('review_note')->nullable();
                $table->unsignedInteger('reviewed_by')->nullable();
                $table->dateTime('reviewed_at')->nullable();

                $table->timestamps();
                $table->softDeletes();

                $table->index('user_id', 'idx_crf_user');
                $table->index('company_id', 'idx_crf_company');
                $table->index(['user_id', 'status'], 'idx_crf_user_status');
                $table->index(['status', 'created_at'], 'idx_crf_status_created');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('consumable_request_forms')) {
            Schema::drop('consumable_request_forms');
        }
    }
};
