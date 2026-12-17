<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 访客扫码表单 G-1：二维码批次表。
 *
 * 每个批次对应一个可打印/张贴的二维码，令牌本身放在 token 列，
 * 作废通过 revoked_at 标记（保留历史以便审计）。
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('guest_form_tokens')) {
            return;
        }

        Schema::create('guest_form_tokens', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('batch_name', 100)->nullable();
            $table->string('form_type', 32);
            $table->string('token', 255);
            $table->dateTime('expires_at')->nullable();
            $table->dateTime('revoked_at')->nullable();
            $table->unsignedInteger('created_by')->nullable();
            $table->timestamps();

            $table->unique('token', 'idx_gft_token');
            $table->index(['form_type', 'created_at'], 'idx_gft_type_created');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guest_form_tokens');
    }
};
