<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 为耗材申请单增加「管理员审批签字」字段（镜像采购单 leader_signature_*）：
 *   - reviewer_signature_data：管理员电子签字 base64（PNG，不含 data:image 前缀）
 *   - reviewer_signed_by：签字管理员（users.id）
 *   - reviewer_signed_at：签字时间
 *
 * 签字在 signed（待终审）状态完成，approve 时强制校验存在；
 * 不新增状态，与采购主管签字同构。
 *
 * 幂等：用 hasColumn 包裹，重复 migrate 不报错。
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('consumable_request_forms')) {
            return;
        }

        Schema::table('consumable_request_forms', function (Blueprint $table): void {
            if (! Schema::hasColumn('consumable_request_forms', 'reviewer_signature_data')) {
                $table->mediumText('reviewer_signature_data')->nullable()->after('reviewed_at');
            }
            if (! Schema::hasColumn('consumable_request_forms', 'reviewer_signed_by')) {
                $table->unsignedInteger('reviewer_signed_by')->nullable()->after('reviewer_signature_data');
                $table->index('reviewer_signed_by');
            }
            if (! Schema::hasColumn('consumable_request_forms', 'reviewer_signed_at')) {
                $table->dateTime('reviewer_signed_at')->nullable()->after('reviewer_signed_by');
                $table->index('reviewer_signed_at');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('consumable_request_forms')) {
            return;
        }

        Schema::table('consumable_request_forms', function (Blueprint $table): void {
            foreach (['reviewer_signature_data', 'reviewer_signed_by', 'reviewer_signed_at'] as $column) {
                if (Schema::hasColumn('consumable_request_forms', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
