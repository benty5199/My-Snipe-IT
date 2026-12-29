<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 耗材档案增加税率字段（百分比数值，13 表示 13%）。
 *
 * 用途：耗材报表的成本统计支持「含税 / 不含税」两种口径。
 * 含税成本 = 不含税成本 × (1 + tax_rate / 100)；留空视为 0。
 *
 * 幂等：hasTable + hasColumn 包裹，重复 migrate 不报错。
 * 不建索引：该列只参与应用层成本换算，不参与筛选或排序。
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('consumables')) {
            return;
        }

        Schema::table('consumables', function (Blueprint $table): void {
            if (! Schema::hasColumn('consumables', 'tax_rate')) {
                $table->decimal('tax_rate', 5, 2)->nullable()->after('default_purchase_cost');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('consumables') || ! Schema::hasColumn('consumables', 'tax_rate')) {
            return;
        }

        Schema::table('consumables', function (Blueprint $table): void {
            $table->dropColumn('tax_rate');
        });
    }
};
