<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ARF DB-4: 申请单编号 form_no，格式 ZCSQ + yyyymmdd + 3 位当日顺序号。
 *
 * 作为申请记录的业务索引（App 历史列表、Web 待办/历史展示）。
 * 历史数据按 created_at 日期顺序补号。
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('asset_request_forms')) {
            return;
        }

        if (! Schema::hasColumn('asset_request_forms', 'form_no')) {
            Schema::table('asset_request_forms', function (Blueprint $table): void {
                $table->string('form_no', 32)->nullable()->after('id');
            });
        }

        $this->backfill();

        Schema::table('asset_request_forms', function (Blueprint $table): void {
            $table->unique('form_no', 'uniq_arf_form_no');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('asset_request_forms')) {
            return;
        }

        if (Schema::hasColumn('asset_request_forms', 'form_no')) {
            Schema::table('asset_request_forms', function (Blueprint $table): void {
                $table->dropUnique('uniq_arf_form_no');
                $table->dropColumn('form_no');
            });
        }
    }

    /**
     * 为存量申请单按创建日期补编号（同日按 id 顺序递增）。
     */
    private function backfill(): void
    {
        $rows = DB::table('asset_request_forms')
            ->whereNull('form_no')
            ->orderBy('id')
            ->get(['id', 'created_at']);

        $counters = [];

        foreach ($rows as $row) {
            $day = $row->created_at
                ? date('Ymd', strtotime((string) $row->created_at))
                : now()->format('Ymd');

            $counters[$day] = ($counters[$day] ?? 0) + 1;

            DB::table('asset_request_forms')
                ->where('id', $row->id)
                ->update([
                    'form_no' => 'ZCSQ'.$day.str_pad((string) $counters[$day], 3, '0', STR_PAD_LEFT),
                ]);
        }
    }
};
