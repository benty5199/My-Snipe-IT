<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * DB-2: navigation visibility + asset creation submissions.
 *
 * 1. settings.navigation_visibility JSON (nullable) -- stable menu-key => bool
 *    allowlist; empty keeps legacy full display.
 * 2. checkout_requests: target_asset_id (Component request target),
 *    resolution_note, resolved_by. Does not alter the existing
 *    pending/fulfilled/canceled state machine.
 * 3. asset_creation_submissions: draft when a scan misses an asset; status is
 *    pending/approved/rejected; review re-checks uniqueness then creates Asset.
 *
 * Idempotent guards follow existing project migration style.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('settings', 'navigation_visibility')) {
            Schema::table('settings', function (Blueprint $table): void {
                $table->json('navigation_visibility')->nullable();
            });
        }

        Schema::table('checkout_requests', function (Blueprint $table): void {
            if (! Schema::hasColumn('checkout_requests', 'target_asset_id')) {
                $table->unsignedInteger('target_asset_id')->nullable();
            }
            if (! Schema::hasColumn('checkout_requests', 'resolution_note')) {
                $table->text('resolution_note')->nullable();
            }
            if (! Schema::hasColumn('checkout_requests', 'resolved_by')) {
                $table->unsignedInteger('resolved_by')->nullable();
            }
        });

        $crIndexes = collect(Schema::getIndexes('checkout_requests'))->pluck('name');
        Schema::table('checkout_requests', function (Blueprint $table) use ($crIndexes): void {
            if ($crIndexes->doesntContain('idx_checkout_requests_target_asset_id')) {
                $table->index('target_asset_id', 'idx_checkout_requests_target_asset_id');
            }
            if ($crIndexes->doesntContain('idx_checkout_requests_resolved_by')) {
                $table->index('resolved_by', 'idx_checkout_requests_resolved_by');
            }
        });

        if (! Schema::hasTable('asset_creation_submissions')) {
            Schema::create('asset_creation_submissions', function (Blueprint $table): void {
                $table->bigIncrements('id');
                $table->unsignedInteger('submitted_by');
                $table->unsignedInteger('reviewed_by')->nullable();
                $table->dateTime('reviewed_at')->nullable();
                $table->string('status', 16)->default('pending');
                $table->string('scan_kind', 16);
                $table->string('scan_value', 255);
                $table->string('asset_tag', 255);
                $table->string('serial', 255)->nullable();
                $table->unsignedInteger('model_id');
                $table->unsignedInteger('status_id');
                $table->unsignedInteger('company_id')->nullable();
                $table->unsignedInteger('location_id')->nullable();
                $table->json('proposed_fields')->nullable();
                $table->text('review_note')->nullable();
                $table->unsignedInteger('created_asset_id')->nullable();
                $table->timestamps();

                $table->index('submitted_by', 'idx_asset_submissions_submitter');
                $table->index('reviewed_by', 'idx_asset_submissions_reviewer');
                $table->index(['status', 'created_at'], 'idx_asset_submissions_status_created');
                $table->index('asset_tag', 'idx_asset_submissions_asset_tag');
                $table->index('serial', 'idx_asset_submissions_serial');
                $table->index(['company_id', 'status'], 'idx_asset_submissions_company_status');
                $table->unique('created_asset_id', 'asset_creation_submissions_created_asset_id_unique');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('asset_creation_submissions')) {
            Schema::drop('asset_creation_submissions');
        }

        if (Schema::hasColumn('settings', 'navigation_visibility')) {
            Schema::table('settings', function (Blueprint $table): void {
                $table->dropColumn('navigation_visibility');
            });
        }

        $crIndexes = collect(Schema::getIndexes('checkout_requests'))->pluck('name');
        Schema::table('checkout_requests', function (Blueprint $table) use ($crIndexes): void {
            if ($crIndexes->contains('idx_checkout_requests_target_asset_id')) {
                $table->dropIndex('idx_checkout_requests_target_asset_id');
            }
            if ($crIndexes->contains('idx_checkout_requests_resolved_by')) {
                $table->dropIndex('idx_checkout_requests_resolved_by');
            }
        });

        foreach (['target_asset_id', 'resolution_note', 'resolved_by'] as $column) {
            if (Schema::hasColumn('checkout_requests', $column)) {
                Schema::table('checkout_requests', function (Blueprint $table) use ($column): void {
                    $table->dropColumn($column);
                });
            }
        }
    }
};
