<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 为耗材采购主单增加「入库审批退回」留痕字段：
 *   - stockin_return_note    主管退回入库申请时填写的理由（≥5 字）
 *   - stockin_returned_by    退回操作人（主管领导）
 *   - stockin_returned_at    退回时间
 *
 * 与采购审批退回的 leader_review_note 分离，避免覆盖采购阶段意见。
 * 幂等：用 hasColumn 包裹，重复 migrate 不报错。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('consumable_purchase_orders', function (Blueprint $table): void {
            if (! Schema::hasColumn('consumable_purchase_orders', 'stockin_return_note')) {
                $table->string('stockin_return_note', 500)->nullable()->after('leader_review_note');
            }
            if (! Schema::hasColumn('consumable_purchase_orders', 'stockin_returned_by')) {
                $table->unsignedInteger('stockin_returned_by')->nullable()->after('stockin_return_note');
            }
            if (! Schema::hasColumn('consumable_purchase_orders', 'stockin_returned_at')) {
                $table->dateTime('stockin_returned_at')->nullable()->after('stockin_returned_by');
            }
        });
    }

    public function down(): void
    {
        Schema::table('consumable_purchase_orders', function (Blueprint $table): void {
            foreach (['stockin_returned_at', 'stockin_returned_by', 'stockin_return_note'] as $col) {
                if (Schema::hasColumn('consumable_purchase_orders', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
