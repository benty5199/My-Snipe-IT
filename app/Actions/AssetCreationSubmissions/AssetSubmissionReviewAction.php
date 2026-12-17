<?php

namespace App\Actions\AssetCreationSubmissions;

use App\Enums\AssetCreationSubmissionState;
use App\Exceptions\AssetIdentifierConflict;
use App\Exceptions\AssetSubmissionAlreadyReviewed;
use App\Models\Asset;
use App\Models\AssetCreationSubmission;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * BIZ-3: the reviewer-side half of the scan-miss draft pipeline
 * (QUICK_SPEC F6 / class contract: "锁草稿、校验资产全表唯一、创建
 * Asset 或拒绝，保留操作者").
 *
 * approve(): a reviewer holding assets.create locks the draft row,
 * re-checks it is still pending, re-checks the proposed asset_tag /
 * non-empty serial against ALL asset rows (DB-1 full-table unique
 * semantics - soft-deleted rows included, so a deleted asset's tag
 * cannot be resurrected), and only then creates the real Asset with
 * model-level validation (the same Watson rules StoreAssetRequest
 * derives from) plus the standard 'create' Actionlog. A conflicting
 * draft stays pending so the submitter can fix it; no asset is left
 * behind. The lock + state re-check make double-approval impossible
 * even under racing reviewers.
 *
 * reject(): closes the draft with a mandatory reason; a rejection never
 * creates an asset (QUICK_SPEC: "资产不因拒绝被创建").
 */
class AssetSubmissionReviewAction
{
    /**
     * Approve a pending draft and create its real asset.
     *
     * @param  AssetCreationSubmission  $submission  The pending draft
     * @param  User  $reviewer  Must hold assets.create
     * @param  string|null  $note  Optional approval note (review_note)
     * @return Asset the newly created asset
     *
     * @throws AuthorizationException when the reviewer lacks assets.create
     * @throws AssetSubmissionAlreadyReviewed when the draft is no longer pending
     * @throws AssetIdentifierConflict when the tag/serial got claimed between
     *                                 submission and review (draft stays pending)
     */
    public static function approve(AssetCreationSubmission $submission, User $reviewer, ?string $note = null): Asset
    {
        if (! $reviewer->can('create', Asset::class)) {
            throw new AuthorizationException;
        }

        return DB::transaction(function () use ($submission, $reviewer, $note): Asset {
            // 1. Lock the draft row and re-check pending state under the
            // lock: a racing reviewer blocks here until the first one
            // commits, then sees a terminal row and bails out - so only
            // one asset can ever be created per draft.
            $locked = AssetCreationSubmission::whereKey($submission->id)->lockForUpdate()->first();
            if (! $locked) {
                throw new AssetSubmissionAlreadyReviewed('The submission no longer exists.');
            }
            if (! $locked->status->isOpen()) {
                throw new AssetSubmissionAlreadyReviewed(
                    "Submission #{$locked->id} has already been {$locked->status->value}."
                );
            }

            $assetTag = trim((string) $locked->asset_tag);
            $serial = $locked->serial !== null ? trim((string) $locked->serial) : null;

            // 2. Review-time uniqueness re-check (QUICK_SPEC: "审前再查
            // 重"). Soft-deleted rows included: full-table unique.
            if (Asset::withTrashed()->where('asset_tag', $assetTag)->exists()) {
                throw new AssetIdentifierConflict(
                    "Asset tag '{$assetTag}' is already owned by an existing asset."
                );
            }
            if ($serial !== null && Asset::withTrashed()->where('serial', $serial)->exists()) {
                throw new AssetIdentifierConflict(
                    "Serial '{$serial}' is already owned by an existing asset."
                );
            }

            // 3. Create the real asset. Asset's Watson rules (the same
            // ones StoreAssetRequest derives from) validate on save();
            // assigned_to/assigned_type are deliberately never written -
            // assignment only happens through the checkout flow.
            $proposed = $locked->proposed_fields ?? [];
            $asset = new Asset;
            $asset->asset_tag = $assetTag;
            $asset->serial = $serial;
            $asset->model_id = $locked->model_id;
            $asset->status_id = $locked->status_id;
            $asset->company_id = $locked->company_id;
            $asset->location_id = $locked->location_id;
            $asset->name = $proposed['name'] ?? null;
            $asset->notes = $proposed['notes'] ?? null;

            if (! $asset->save()) {
                throw new AssetIdentifierConflict(
                    'Asset creation failed validation: '
                    .implode(' ', $asset->getErrors()->all() ?: ['unknown error'])
                );
            }

            // 4. The standard 'create' Actionlog row is written by
            // AssetObserver::created on save(), attributed to the
            // reviewer's auth session. Writing logCreate() here as well
            // would duplicate that row, so we deliberately don't; the
            // review note is preserved on the draft's review_note.
            //
            // Close the draft and link the created asset
            // (created_asset_id is UNIQUE - at most one asset per draft
            // even if the guard above ever regressed).
            $locked->status = AssetCreationSubmissionState::Approved;
            $locked->reviewed_by = $reviewer->id;
            $locked->reviewed_at = now();
            $locked->review_note = $note;
            $locked->created_asset_id = $asset->id;
            $locked->save();

            return $asset;
        });
    }

    /**
     * Reject a pending draft with a mandatory reason. Never creates an
     * asset.
     *
     * @param  AssetCreationSubmission  $submission  The pending draft
     * @param  User  $reviewer  Must hold assets.create
     * @param  string  $reason  Mandatory rejection reason (1-1000 chars)
     * @return AssetCreationSubmission the reloaded, rejected draft
     *
     * @throws AuthorizationException when the reviewer lacks assets.create
     * @throws InvalidArgumentException when the reason is empty/too long
     * @throws AssetSubmissionAlreadyReviewed when the draft is no longer pending
     */
    public static function reject(AssetCreationSubmission $submission, User $reviewer, string $reason): AssetCreationSubmission
    {
        $reason = trim($reason);
        if ($reason === '' || strlen($reason) > 1000) {
            throw new InvalidArgumentException('The rejection reason must be between 1 and 1000 characters.');
        }

        if (! $reviewer->can('create', Asset::class)) {
            throw new AuthorizationException;
        }

        return DB::transaction(function () use ($submission, $reviewer, $reason): AssetCreationSubmission {
            $locked = AssetCreationSubmission::whereKey($submission->id)->lockForUpdate()->first();
            if (! $locked) {
                throw new AssetSubmissionAlreadyReviewed('The submission no longer exists.');
            }
            if (! $locked->status->isOpen()) {
                throw new AssetSubmissionAlreadyReviewed(
                    "Submission #{$locked->id} has already been {$locked->status->value}."
                );
            }

            $locked->status = AssetCreationSubmissionState::Rejected;
            $locked->reviewed_by = $reviewer->id;
            $locked->reviewed_at = now();
            $locked->review_note = $reason;
            $locked->save();

            return $locked->fresh();
        });
    }
}
