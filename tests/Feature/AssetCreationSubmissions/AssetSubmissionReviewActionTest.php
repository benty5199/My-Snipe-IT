<?php

namespace Tests\Feature\AssetCreationSubmissions;

use App\Actions\AssetCreationSubmissions\AssetSubmissionReviewAction;
use App\Actions\AssetCreationSubmissions\CreateAssetCreationSubmissionAction;
use App\Exceptions\AssetIdentifierConflict;
use App\Exceptions\AssetSubmissionAlreadyReviewed;
use App\Models\Actionlog;
use App\Models\Asset;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * BIZ-3: AssetSubmissionReviewAction implements the reviewer-side half
 * of the draft pipeline (QUICK_SPEC F6 / class contract at ~line 368).
 *
 * approve(): only assets.create holders may review; the draft row is
 * locked inside the transaction and its pending state re-checked, the
 * proposed asset_tag / non-empty serial are re-checked against ALL
 * asset rows (DB-1 full-table unique semantics - soft-deleted rows
 * included, so a deleted asset's tag cannot be resurrected), and only
 * then is a real Asset created via model-level validation (the same
 * Watson rules StoreAssetRequest derives from); the standard 'create'
 * actionlog is written by AssetObserver::created. A
 * conflicting draft stays pending for re-submission.
 *
 * reject(): closes the draft with a mandatory reason; no asset is
 * ever created by a rejection.
 */
class AssetSubmissionReviewActionTest extends TestCase
{
    public function test_approve_creates_the_asset_and_closes_the_draft(): void
    {
        [$auditor, $reviewer, $submission] = $this->pendingDraft('BIZ3-APP-TAG', 'BIZ3-APP-SN');

        $this->actingAs($reviewer);
        $asset = AssetSubmissionReviewAction::approve($submission, $reviewer, 'looks legit');

        $this->assertTrue($asset->exists);
        $this->assertSame('BIZ3-APP-TAG', $asset->asset_tag);
        $this->assertSame('BIZ3-APP-SN', $asset->serial);
        $this->assertSame((int) $submission->model_id, (int) $asset->model_id);
        $this->assertSame((int) $submission->status_id, (int) $asset->status_id);
        $this->assertSame('Draft Name', $asset->name);
        $this->assertSame('Draft Notes', $asset->notes);

        $closed = $submission->fresh();
        $this->assertSame('approved', $closed->status->value);
        $this->assertSame((int) $reviewer->id, (int) $closed->reviewed_by);
        $this->assertNotNull($closed->reviewed_at);
        $this->assertSame('looks legit', $closed->review_note);
        $this->assertSame((int) $asset->id, (int) $closed->created_asset_id);

        // Asset creation leaves the standard 'create' actionlog row,
        // written by AssetObserver::created under the reviewer's session.
        $this->assertDatabaseHas('action_logs', [
            'item_type' => Asset::class,
            'item_id' => $asset->id,
            'action_type' => 'create',
            'created_by' => $reviewer->id,
        ]);
    }

    public function test_approve_rechecks_tag_uniqueness_and_keeps_draft_pending_on_conflict(): void
    {
        [$auditor, $reviewer, $submission] = $this->pendingDraft('BIZ3-RACE-TAG', null);

        // Another reviewer wins the race between draft submission and
        // review: an asset with the same tag now exists.
        Asset::factory()->create(['asset_tag' => 'BIZ3-RACE-TAG']);
        $assetsBefore = Asset::count();

        $this->actingAs($reviewer);
        try {
            AssetSubmissionReviewAction::approve($submission, $reviewer);
            $this->fail('A conflicting draft was approved.');
        } catch (AssetIdentifierConflict) {
            $this->assertSame($assetsBefore, Asset::count(), 'no asset must be created');
        }

        $this->assertSame('pending', $submission->fresh()->status->value);
        $this->assertNull($submission->fresh()->created_asset_id);
    }

    public function test_approve_rechecks_serial_uniqueness_too(): void
    {
        [$auditor, $reviewer, $submission] = $this->pendingDraft('BIZ3-SN-TAG', 'BIZ3-RACE-SN');

        Asset::factory()->create(['serial' => 'BIZ3-RACE-SN']);

        $this->actingAs($reviewer);
        $this->expectException(AssetIdentifierConflict::class);

        AssetSubmissionReviewAction::approve($submission, $reviewer);
    }

    public function test_soft_deleted_tag_still_conflicts_at_review_time(): void
    {
        [$auditor, $reviewer, $submission] = $this->pendingDraft('BIZ3-GHOST-TAG', null);

        // A soft-deleted asset still owns its tag (DB-1 full-table
        // unique); the draft cannot resurrect it.
        Asset::factory()->create(['asset_tag' => 'BIZ3-GHOST-TAG'])->delete();

        $this->actingAs($reviewer);
        $this->expectException(AssetIdentifierConflict::class);

        AssetSubmissionReviewAction::approve($submission, $reviewer);
    }

    public function test_reviewing_twice_throws_and_does_not_double_create(): void
    {
        [$auditor, $reviewer, $submission] = $this->pendingDraft('BIZ3-ONCE-TAG', null);

        $this->actingAs($reviewer);
        AssetSubmissionReviewAction::approve($submission, $reviewer);
        $assetsAfterFirst = Asset::count();

        try {
            AssetSubmissionReviewAction::approve($submission->fresh(), $reviewer);
            $this->fail('A closed draft was re-approved.');
        } catch (AssetSubmissionAlreadyReviewed) {
            $this->assertSame($assetsAfterFirst, Asset::count());
        }
    }

    public function test_reviewer_without_create_permission_is_rejected(): void
    {
        [$auditor, $reviewer, $submission] = $this->pendingDraft('BIZ3-NOPERM-TAG', null);
        $plain = User::factory()->create();

        $this->expectException(AuthorizationException::class);

        AssetSubmissionReviewAction::approve($submission, $plain);
    }

    public function test_reject_closes_the_draft_with_a_reason_and_creates_no_asset(): void
    {
        [$auditor, $reviewer, $submission] = $this->pendingDraft('BIZ3-REJ-TAG', 'BIZ3-REJ-SN');
        $assetsBefore = Asset::count();

        $closed = AssetSubmissionReviewAction::reject($submission, $reviewer, '型号不存在');

        $this->assertSame('rejected', $closed->fresh()->status->value);
        $this->assertSame('型号不存在', $closed->fresh()->review_note);
        $this->assertSame((int) $reviewer->id, (int) $closed->fresh()->reviewed_by);
        $this->assertNotNull($closed->fresh()->reviewed_at);
        $this->assertSame($assetsBefore, Asset::count(), 'a rejection must never create an asset');
        $this->assertNull($closed->fresh()->created_asset_id);
    }

    public function test_rejecting_twice_throws(): void
    {
        [$auditor, $reviewer, $submission] = $this->pendingDraft('BIZ3-REJ2-TAG', null);

        AssetSubmissionReviewAction::reject($submission, $reviewer, 'no');

        $this->expectException(AssetSubmissionAlreadyReviewed::class);

        AssetSubmissionReviewAction::reject($submission->fresh(), $reviewer, 'twice');
    }

    public function test_reject_requires_a_non_empty_reason(): void
    {
        [$auditor, $reviewer, $submission] = $this->pendingDraft('BIZ3-EMPTY-TAG', null);

        $this->expectException(InvalidArgumentException::class);

        AssetSubmissionReviewAction::reject($submission, $reviewer, '   ');
    }

    /**
     * Creates an auditor (assets.audit), a reviewer (assets.create) and
     * one pending draft with a whitelisted proposed_fields payload.
     *
     * @return array{0: User, 1: User, 2: \App\Models\AssetCreationSubmission}
     */
    private function pendingDraft(string $assetTag, ?string $serial): array
    {
        $auditor = User::factory()->create();
        $auditor->forceFill(['permissions' => '{"assets.audit":"1"}'])->save();
        $reviewer = User::factory()->create();
        $reviewer->forceFill(['permissions' => '{"assets.create":"1"}'])->save();

        $submission = CreateAssetCreationSubmissionAction::run(
            $auditor,
            'asset_tag',
            'BIZ3-SCAN-'.uniqid(),
            $assetTag,
            $serial,
            \App\Models\AssetModel::factory()->create()->id,
            \App\Models\Statuslabel::factory()->create()->id,
            ['name' => 'Draft Name', 'notes' => 'Draft Notes'],
        );

        return [$auditor, $reviewer, $submission];
    }
}
