<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 访客扫码表单 G-1：4 个通道开关。
 *
 * 关闭只拦截「新提交」，在途单据的刷新与签字不受影响（见 EnsureGuestFormToken）。
 * 默认全部关闭，由管理员在「访客申请权限管理」中按需开启。
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('settings')) {
            return;
        }

        $columns = [
            'guest_asset_form_enabled',
            'guest_accessory_form_enabled',
            'guest_consumable_form_enabled',
            'guest_component_form_enabled',
        ];

        Schema::table('settings', function (Blueprint $table) use ($columns): void {
            foreach ($columns as $column) {
                if (! Schema::hasColumn('settings', $column)) {
                    $table->boolean($column)->default(0);
                }
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('settings')) {
            return;
        }

        Schema::table('settings', function (Blueprint $table): void {
            foreach ([
                'guest_asset_form_enabled',
                'guest_accessory_form_enabled',
                'guest_consumable_form_enabled',
                'guest_component_form_enabled',
            ] as $column) {
                if (Schema::hasColumn('settings', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
