<?php

namespace App\Actions\AssetCreationSubmissions;

use App\Exceptions\AssetIdentifierConflict;
use App\Models\Asset;
use App\Models\AssetCreationSubmission;
use App\Models\AssetModel;
use App\Models\Statuslabel;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * BIZ-3: the mobile "scan-miss -> submit a draft" entry (QUICK_SPEC
 * F6/API6). Guards the audit-vs-create field-permission split at the
 * business layer: submitters only need assets.audit (they may submit
 * Audit + draft data, never a direct asset), reviewers need
 * assets.create (see AssetSubmissionReviewAction).
 *
 * Validation mirrors the DB-2 draft-table contract:
 * - scan_kind is whitelist-shaped: 'asset_tag' or 'serial' - a scanned
 *   QR's URL is never trusted as a value (QUICK_SPEC 盘点设计).
 * - scan_value is trimmed and must be a bare code, never a URL.
 * - The proposed asset_tag / non-empty serial must not collide with ANY
 *   assets row INCLUDING soft-deleted ones (DB-1 full-table unique
 *   semantics; a deleted asset's tag cannot be reused).
 * - model_id / status_id must reference real rows.
 * - proposed_fields is whitelisted down to name/notes; assigned_to,
 *   purchase data and custom fields are silently stripped (DB-2 column
 *   contract: "禁止 assigned_to、采购金额、加密 Custom Fields").
 *
 * Drafts sharing the same code MAY stack up for concurrent review
 * (QUICK_SPEC: "草稿允许同码多次提交以便并发审核"); uniqueness is only
 * re-enforced inside the review transaction.
 */
class CreateAssetCreationSubmissionAction
{
    /** Allowed scan kinds - anything else (e.g. 'url') is rejected. */
    private const SCAN_KINDS = ['asset_tag', 'serial'];

    /** Whitelist of fields a draft may propose for the future asset. */
    private const PROPOSED_FIELD_WHITELIST = ['name', 'notes'];

    /**
     * Validate and persist a new pending asset-creation draft.
     *
     * @param  User  $submitter  Must hold assets.audit
     * @param  string  $scanKind  'asset_tag' or 'serial'
     * @param  string  $scanValue  The trimmed raw code the scan missed on
     * @param  string  $assetTag  The asset tag the new asset should get
     * @param  string|null  $serial  Optional serial (nullable, empty = null)
     * @param  int  $modelId  Existing AssetModel id
     * @param  int  $statusId  Existing Statuslabel id
     * @param  array<string, mixed>|null  $proposedFields  Extra proposed fields;
     *                                                     reduced to the name/notes whitelist
     * @return AssetCreationSubmission the created pending draft
     *
     * @throws AuthorizationException when the submitter lacks assets.audit
     * @throws InvalidArgumentException on malformed scan payload or missing
     *                                  model/status references
     * @throws AssetIdentifierConflict when the proposed tag/serial is
     *                                 already owned by any asset row
     */
    public static function run(
        User $submitter,
        string $scanKind,
        string $scanValue,
        string $assetTag,
        ?string $serial = null,
        ?int $modelId = null,
        ?int $statusId = null,
        ?array $proposedFields = null,
        ?int $companyId = null,
        ?int $locationId = null,
    ): AssetCreationSubmission {
        if (! $submitter->can('audit', Asset::class)) {
            throw new AuthorizationException;
        }

        $scanKind = trim($scanKind);
        if (! in_array($scanKind, self::SCAN_KINDS, true)) {
            throw new InvalidArgumentException(
                'scan_kind must be one of: '.implode(', ', self::SCAN_KINDS).'.'
            );
        }

        // A scanned QR may carry a URL; the value stored here is the raw
        // code, never a server address we would later treat as trusted.
        $scanValue = trim($scanValue);
        if ($scanValue === '' || str_contains($scanValue, '://')) {
            throw new InvalidArgumentException(
                'scan_value must be a trimmed bare code, not a URL or blank value.'
            );
        }

        $assetTag = trim($assetTag);
        if ($assetTag === '' || strlen($assetTag) > 255) {
            throw new InvalidArgumentException('asset_tag is required (1-255 chars).');
        }

        $serial = ($serial !== null) ? trim($serial) : null;
        if ($serial === '') {
            $serial = null;
        }

        if ($modelId === null || ! AssetModel::find($modelId)) {
            throw new InvalidArgumentException('model_id must reference an existing asset model.');
        }
        if ($statusId === null || ! Statuslabel::find($statusId)) {
            throw new InvalidArgumentException('status_id must reference an existing status label.');
        }

        // Submission-time uniqueness check against ALL asset rows
        // (soft-deleted included - matches DB-1's full-table unique
        // indices). Drafts themselves may share a code; the review-time
        // re-check is what ultimately enforces one winner.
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

        return DB::transaction(function () use (
            $submitter, $scanKind, $scanValue, $assetTag, $serial,
            $modelId, $statusId, $proposedFields, $companyId, $locationId,
        ): AssetCreationSubmission {
            return AssetCreationSubmission::create([
                'submitted_by' => $submitter->id,
                'status' => 'pending',
                'scan_kind' => $scanKind,
                'scan_value' => $scanValue,
                'asset_tag' => $assetTag,
                'serial' => $serial,
                'model_id' => $modelId,
                'status_id' => $statusId,
                'company_id' => $companyId,
                'location_id' => $locationId,
                'proposed_fields' => self::sanitizeProposedFields($proposedFields),
            ]);
        });
    }

    /**
     * Reduce the proposed payload to the whitelisted fields. Anything a
     * mobile client tries to smuggle through (assigned_to, purchase cost,
     * custom fields...) is dropped before it ever reaches the database.
     *
     * @param  array<string, mixed>|null  $proposedFields
     * @return array<string, mixed>|null
     */
    private static function sanitizeProposedFields(?array $proposedFields): ?array
    {
        if ($proposedFields === null) {
            return null;
        }

        return array_intersect_key($proposedFields, array_flip(self::PROPOSED_FIELD_WHITELIST));
    }
}
