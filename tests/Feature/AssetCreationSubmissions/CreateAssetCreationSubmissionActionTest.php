<?php

namespace Tests\Feature\AssetCreationSubmissions;

use App\Actions\AssetCreationSubmissions\CreateAssetCreationSubmissionAction;
use App\Exceptions\AssetIdentifierConflict;
use App\Models\Asset;
use App\Models\AssetCreationSubmission;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * BIZ-3: CreateAssetCreationSubmissionAction guards the mobile
 * "scan-miss -> submit a draft" entry (QUICK_SPEC API6/F6). Submitters
 * must hold assets.audit (NOT create/edit - that separation is the
 * whole point of the field-permission split), the scan payload is
 * whitelist-shaped (kind: asset_tag|serial, value: trimmed raw code,
 * never a URL), required fields are validated, and the proposed
 * asset_tag / non-empty serial must not collide with ANY existing
 * asset row (DB-1's full-table unique indices include soft-deleted
 * rows, so a deleted asset's tag cannot be reused either). Drafts
 * with the same code may stack up for concurrent review - uniqueness
 * is only re-enforced at review time.
 */
class CreateAssetCreationSubmissionActionTest extends TestCase
{
    public function test_auditor_can_submit_a_draft_and_it_persists(): void
    {
        $auditor = User::factory()->create();
        $auditor->forceFill(['permissions' => '{"assets.audit":"1"}'])->save();

        $submission = CreateAssetCreationSubmissionAction::run(
            $auditor,
            'asset_tag',
            'BIZ3-SCAN-TAG',
            'BIZ3-NEW-TAG',
            null,
            $this->assetModelId(),
            $this->statuslabelId(),
            ['name' => 'BIZ3 Draft', 'notes' => 'from scan'],
        );

        $this->assertTrue($submission->exists);
        $this->assertSame((int) $auditor->id, (int) $submission->submitted_by);
        $this->assertSame('pending', $submission->status->value);
        $this->assertSame('asset_tag', $submission->scan_kind);
        $this->assertSame('BIZ3-NEW-TAG', $submission->asset_tag);
        $this->assertNull($submission->serial);

        $this->assertDatabaseHas('asset_creation_submissions', [
            'id' => $submission->id,
            'scan_kind' => 'asset_tag',
            'scan_value' => 'BIZ3-SCAN-TAG',
        ]);
    }

    public function test_proposed_fields_are_whitelisted_to_name_and_notes(): void
    {
        $auditor = User::factory()->create();
        $auditor->forceFill(['permissions' => '{"assets.audit":"1"}'])->save();

        $submission = CreateAssetCreationSubmissionAction::run(
            $auditor,
            'serial',
            'BIZ3-SCAN-SN',
            'BIZ3-TAG-WHITELIST',
            'BIZ3-SN-1',
            $this->assetModelId(),
            $this->statuslabelId(),
            [
                'name' => 'keep me',
                'notes' => 'keep me too',
                'assigned_to' => 1,          // forbidden
                'purchase_cost' => 999,      // forbidden
                'model_id' => 42,            // forbidden (goes in its own column)
            ],
        );

        $this->assertSame(
            ['name' => 'keep me', 'notes' => 'keep me too'],
            $submission->proposed_fields,
        );
    }

    public function test_user_without_audit_permission_cannot_submit(): void
    {
        $plain = User::factory()->create();

        $this->expectException(AuthorizationException::class);

        CreateAssetCreationSubmissionAction::run(
            $plain,
            'asset_tag',
            'BIZ3-SCAN-TAG',
            'BIZ3-NEW-TAG',
            null,
            $this->assetModelId(),
            $this->statuslabelId(),
        );
    }

    public function test_scan_kind_must_be_whitelisted(): void
    {
        $auditor = User::factory()->create();
        $auditor->forceFill(['permissions' => '{"assets.audit":"1"}'])->save();

        $this->expectException(InvalidArgumentException::class);

        CreateAssetCreationSubmissionAction::run(
            $auditor,
            'url',
            'https://evil.example/q?d=1',
            'BIZ3-NEW-TAG',
            null,
            $this->assetModelId(),
            $this->statuslabelId(),
        );
    }

    public function test_scan_value_rejects_urls_and_blank_values(): void
    {
        $auditor = User::factory()->create();
        $auditor->forceFill(['permissions' => '{"assets.audit":"1"}'])->save();

        try {
            CreateAssetCreationSubmissionAction::run(
                $auditor,
                'asset_tag',
                'https://snipe.example/hardware/bytag/1',
                'BIZ3-TAG-A',
                null,
                $this->assetModelId(),
                $this->statuslabelId(),
            );
            $this->fail('A URL scan value was accepted.');
        } catch (InvalidArgumentException) {
            $this->assertDatabaseMissing('asset_creation_submissions', ['asset_tag' => 'BIZ3-TAG-A']);
        }

        $this->expectException(InvalidArgumentException::class);

        CreateAssetCreationSubmissionAction::run(
            $auditor,
            'asset_tag',
            '   ',
            'BIZ3-TAG-B',
            null,
            $this->assetModelId(),
            $this->statuslabelId(),
        );
    }

    public function test_existing_asset_tag_conflict_is_rejected(): void
    {
        $auditor = User::factory()->create();
        $auditor->forceFill(['permissions' => '{"assets.audit":"1"}'])->save();
        Asset::factory()->create(['asset_tag' => 'BIZ3-TAKEN-TAG']);

        $this->expectException(AssetIdentifierConflict::class);

        CreateAssetCreationSubmissionAction::run(
            $auditor,
            'asset_tag',
            'BIZ3-SCAN-X',
            'BIZ3-TAKEN-TAG',
            null,
            $this->assetModelId(),
            $this->statuslabelId(),
        );
    }

    public function test_soft_deleted_asset_tag_still_conflicts(): void
    {
        $auditor = User::factory()->create();
        $auditor->forceFill(['permissions' => '{"assets.audit":"1"}'])->save();
        Asset::factory()->create(['asset_tag' => 'BIZ3-DELETED-TAG'])->delete();

        $this->expectException(AssetIdentifierConflict::class);

        CreateAssetCreationSubmissionAction::run(
            $auditor,
            'asset_tag',
            'BIZ3-SCAN-Y',
            'BIZ3-DELETED-TAG',
            null,
            $this->assetModelId(),
            $this->statuslabelId(),
        );
    }

    public function test_existing_serial_conflict_is_rejected(): void
    {
        $auditor = User::factory()->create();
        $auditor->forceFill(['permissions' => '{"assets.audit":"1"}'])->save();
        Asset::factory()->create(['serial' => 'BIZ3-TAKEN-SN']);

        $this->expectException(AssetIdentifierConflict::class);

        CreateAssetCreationSubmissionAction::run(
            $auditor,
            'serial',
            'BIZ3-TAKEN-SN',
            'BIZ3-TAG-OK-1',
            'BIZ3-TAKEN-SN',
            $this->assetModelId(),
            $this->statuslabelId(),
        );
    }

    public function test_same_code_drafts_may_stack_for_concurrent_review(): void
    {
        $auditor = User::factory()->create();
        $auditor->forceFill(['permissions' => '{"assets.audit":"1"}'])->save();

        $first = CreateAssetCreationSubmissionAction::run(
            $auditor, 'asset_tag', 'BIZ3-STACK', 'BIZ3-STACK-TAG', null,
            $this->assetModelId(), $this->statuslabelId(),
        );
        $second = CreateAssetCreationSubmissionAction::run(
            $auditor, 'asset_tag', 'BIZ3-STACK', 'BIZ3-STACK-TAG', null,
            $this->assetModelId(), $this->statuslabelId(),
        );

        $this->assertNotSame((int) $first->id, (int) $second->id);
        $this->assertSame(2, AssetCreationSubmission::where('scan_value', 'BIZ3-STACK')->pending()->count());
    }

    public function test_missing_model_or_status_is_rejected(): void
    {
        $auditor = User::factory()->create();
        $auditor->forceFill(['permissions' => '{"assets.audit":"1"}'])->save();

        try {
            CreateAssetCreationSubmissionAction::run(
                $auditor, 'asset_tag', 'BIZ3-SCAN-Z', 'BIZ3-TAG-Z', null,
                999999, $this->statuslabelId(),
            );
            $this->fail('A missing model_id was accepted.');
        } catch (InvalidArgumentException) {
            $this->assertDatabaseMissing('asset_creation_submissions', ['asset_tag' => 'BIZ3-TAG-Z']);
        }

        $this->expectException(InvalidArgumentException::class);

        CreateAssetCreationSubmissionAction::run(
            $auditor, 'asset_tag', 'BIZ3-SCAN-W', 'BIZ3-TAG-W', null,
            $this->assetModelId(), 999999,
        );
    }

    /**
     * Shared fixtures for the draft flow tests.
     */
    private function assetModelId(): int
    {
        return \App\Models\AssetModel::factory()->create()->id;
    }

    private function statuslabelId(): int
    {
        return \App\Models\Statuslabel::factory()->create()->id;
    }
}
