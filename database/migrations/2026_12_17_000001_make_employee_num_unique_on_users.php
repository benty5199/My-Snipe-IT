<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 将 users.employee_num 由 TEXT 改为 VARCHAR(50) 并加唯一索引，
 * 保证员工号在业务数据中唯一（NULL 允许多个，空串会被模型归一化为 NULL）。
 */
return new class extends Migration
{
    public function up(): void
    {
        // TEXT 列无法直接建立唯一索引，先收窄为 varchar(50)（现有最长 17 字符）。
        Schema::table('users', function (Blueprint $table) {
            $table->string('employee_num', 50)->nullable()->change();
        });

        if (! Schema::hasIndex('users', 'users_employee_num_unique')) {
            Schema::table('users', function (Blueprint $table) {
                $table->unique('employee_num');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasIndex('users', 'users_employee_num_unique')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropUnique('users_employee_num_unique');
            });
        }

        Schema::table('users', function (Blueprint $table) {
            $table->text('employee_num')->nullable()->change();
        });
    }
};
