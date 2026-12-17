<?php

namespace Tests\Unit\Models;

use App\Enums\AssetCreationSubmissionState;
use App\Models\Asset;
use App\Models\AssetCreationSubmission;
use App\Models\AssetModel;
use App\Models\Statuslabel;
use App\Models\User;
use Tests\TestCase;

/**
 * DAO-1: AssetCreationSubmission model (scan-miss drafts) — fillable,
 * casts, relations and the pending/approved/rejected scopes.
 */
class AssetCreationSubmissionTest extends TestCase
{
    public function test_pending_status_defaults_and_enum_cast(): void
    {
        $submission = AssetCreationSubmission::factory()->create();

        $this->assertInstanceOf(AssetCreationSubmissionState::class, $submission->status);
        $this->assertSame(AssetCreationSubmissionState::Pending, $submission->status);
        $this->assertTrue($submission->status->isOpen());
        $this->assertFalse($submission->status->isTerminal());
    }

    public function test_fillable_fields_are_mass_assignable()
    {
        $submission = AssetCreationSubmission::factory()->create([
            'scan_kind' => 'serial',
            'scan_value' => 'SN-MISS-1',
            'asset_tag' => 'TAG-MISS-1',
            'proposed_fields' => ['name' => 'Proposed Unit'],
            'review_note' => 'Pending initial review',
        ]);

        $this->assertSame('SN-MISS-1', $submission->scan_value);
        $this->assertSame(['name' => 'Proposed Unit'], $submission->proposed_fields);
    }

    public function test_submitter_and_reviewer_relations_resolve(): void
    {
        $submitter = User::factory()->create();
        $reviewer = User::factory()->create();

        $submission = AssetCreationSubmission::factory()->approved()->create([
            'submitted_by' => $submitter->id,
            'reviewed_by' => $reviewer->id,
        ]);

        $this->assertTrue($submission->submitter->is($submitter));
        $this->assertTrue($submission->reviewer->is($reviewer));
        $this->assertTrue($submission->reviewed_at !== null);
    }

    public function test_asset_model_and_statuslabel_relations_resolve(): void
    {
        $model = AssetModel::factory()->create();
        $statuslabel = Statuslabel::factory()->create();

        $submission = AssetCreationSubmission::factory()->create([
            'model_id' => $model->id,
            'status_id' => $statuslabel->id,
        ]);

        $this->assertTrue($submission->assetModel->is($model));
        $this->assertTrue($submission->statuslabel->is($statuslabel));
    }

    public function test_created_asset_relation_resolves_only_when_approved(): void
    {
        $asset = Asset::factory()->create();
        $submission = AssetCreationSubmission::factory()
            ->approved()
            ->create(['created_asset_id' => $asset->id]);

        $this->assertTrue($submission->createdAsset->is($asset));
    }

    public function test_pending_approved_and_rejected_scopes_filter_by_status(): void
    {
        AssetCreationSubmission::factory()->create();                          // pending
        AssetCreationSubmission::factory()->approved()->create();
        AssetCreationSubmission::factory()->rejected()->create();

        $this->assertSame(1, AssetCreationSubmission::pending()->count());
        $this->assertSame(1, AssetCreationSubmission::approved()->count());
        $this->assertSame(1, AssetCreationSubmission::rejected()->count());
    }

    public function test_approved_state_is_terminal_and_not_open(): void
    {
        $submission = AssetCreationSubmission::factory()->approved()->create();

        $this->assertFalse($submission->status->isOpen());
        $this->assertTrue($submission->status->isTerminal());
    }
}