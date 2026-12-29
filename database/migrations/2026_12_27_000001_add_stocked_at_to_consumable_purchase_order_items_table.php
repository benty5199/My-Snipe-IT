<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 为耗材采购明细行增加行级入库时间 stocked_at：
 *   - 入库记录页按耗材拆行展示时，每行显示各自的入库时间（而非主单汇总时间）。
 *   - 新数据由 ApproveStockInAction 在每行入库审批通过时写入。
 *   - 历史完结行（row_status=completed）回填：优先主单 stockin_completed_at，
 *     其次 receiver_signed_at，最后 updated_at；非完结行保持 null。
 *
 * 幂等：用 hasColumn 包裹，重复 migrate 不报错。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('consumable_purchase_order_items', function (Blueprint $table): void {
            if (! Schema::hasColumn('consumable_purchase_order_items', 'stocked_at')) {
                $table->dateTime('stocked_at')->nullable()->after('stocked_qty');
                $table->index('stocked_at');
            }
        });

        // 回填历史完结行：用主单时间近似行级入库时间。
        // 用 COALESCE 取第一个非空值；updated_at 兜底保证完结行必有值。
        DB::statement('
            UPDATE consumable_purchase_order_items i
            INNER JOIN consumable_purchase_orders o ON o.id = i.purchase_order_id
            SET i.stocked_at = COALESCE(o.stockin_completed_at, o.receiver_signed_at, o.updated_at)
            WHERE i.row_status = ? AND i.stocked_at IS NULL
        ', ['completed']);
    }

    public function down(): void
    {
        Schema::table('consumable_purchase_order_items', function (Blueprint $table): void {
            if (Schema::hasColumn('consumable_purchase_order_items', 'stocked_at')) {
                $table->dropIndex(['stocked_at']);
                $table->dropColumn('stocked_at');
            }
        });
    }
};
