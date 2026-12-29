<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 创建耗材采购申请主单与明细表（Web 端采购/入库流程）。
 *
 * 主单 consumable_purchase_orders：一张采购申请单，含覆盖式收货人签名与在途入库快照。
 * 明细 consumable_purchase_order_items：每行一个耗材，记录要货量、累计已入库量与行状态。
 *
 * 幂等：两张表均用 Schema::hasTable 包裹，重复 migrate 不报错；
 *       不建外键约束（与现有表单迁移风格一致，便于软删与历史保留）。
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('consumable_purchase_orders')) {
            Schema::create('consumable_purchase_orders', function (Blueprint $table): void {
                $table->increments('id');
                $table->string('form_no', 32)->unique('uk_cpo_form_no');
                $table->unsignedInteger('company_id')->nullable()->index('idx_cpo_company');
                $table->unsignedInteger('created_by')->index('idx_cpo_created_by');
                $table->string('status', 32)->default('submitted')->index('idx_cpo_status');
                $table->text('applicant_note')->nullable();

                // 主管领导签名
                $table->mediumText('leader_signature_data')->nullable();
                $table->dateTime('leader_signed_at')->nullable();
                $table->unsignedInteger('leader_signed_by')->nullable();

                // 收货人签名（最新一批，审批通过后覆盖前一次）
                $table->mediumText('receiver_signature_data')->nullable();
                $table->dateTime('receiver_signed_at')->nullable();
                $table->unsignedInteger('receiver_signed_by')->nullable();

                // 在途入库申请快照（未审批；新提交覆盖）
                $table->text('pending_stockin')->nullable();
                $table->mediumText('pending_receiver_signature_data')->nullable();
                $table->dateTime('pending_receiver_signed_at')->nullable();
                $table->unsignedInteger('pending_receiver_signed_by')->nullable();

                $table->string('leader_review_note', 500)->nullable();
                $table->dateTime('submitted_at')->nullable();
                $table->dateTime('approved_at')->nullable();
                $table->dateTime('stockin_completed_at')->nullable();

                $table->timestamps();
                $table->softDeletes();

                $table->index(['status', 'created_at'], 'idx_cpo_status_created');
            });
        }

        if (! Schema::hasTable('consumable_purchase_order_items')) {
            Schema::create('consumable_purchase_order_items', function (Blueprint $table): void {
                $table->increments('id');
                $table->unsignedInteger('purchase_order_id')->index('idx_cpoi_order');
                $table->unsignedInteger('consumable_id')->index('idx_cpoi_consumable');
                $table->string('consumable_name');
                $table->string('category_name')->nullable();
                $table->unsignedSmallInteger('requested_qty');
                $table->unsignedSmallInteger('stocked_qty')->default(0);
                $table->string('row_status', 32)->default('pending');
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('consumable_purchase_order_items');
        Schema::dropIfExists('consumable_purchase_orders');
    }
};
