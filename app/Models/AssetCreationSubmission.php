<?php

namespace App\Models;

use App\Enums\AssetCreationSubmissionState;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A draft created when a scan (SN / Asset Tag) misses an existing asset.
 *
 * A pending draft is re-checked for uniqueness by a reviewer holding
 * `assets.create`; on approval a real Asset replaces it, on rejection the draft
 * is closed with an optional review_note. The status column is a varchar and
 * maps to {@see AssetCreationSubmissionState}.
 *
 * This model deliberately carries no presenter: it is consumed through the API
 * transformer / review action rather than rendered in Blade directly.
 */
class AssetCreationSubmission extends Model
{
    use HasFactory;

    protected $table = 'asset_creation_submissions';

    protected $fillable = [
        'submitted_by',
        'reviewed_by',
        'reviewed_at',
        'status',
        'scan_kind',
        'scan_value',
        'asset_tag',
        'serial',
        'model_id',
        'status_id',
        'company_id',
        'location_id',
        'proposed_fields',
        'review_note',
        'created_asset_id',
    ];

    protected $casts = [
        'status' => AssetCreationSubmissionState::class,
        'submitted_by' => 'int',
        'model_id' => 'int',
        'status_id' => 'int',
        'company_id' => 'int',
        'location_id' => 'int',
        'reviewed_by' => 'int',
        'reviewed_at' => 'datetime',
        'proposed_fields' => 'array',
        'created_asset_id' => 'int',
    ];

    protected $attributes = [
        'status' => 'pending',
    ];

    /**
     * The user who submitted the draft (id `submitted_by`).
     *
     * @return BelongsTo<User, $this>
     */
    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by', 'id');
    }

    /**
     * The user who reviewed the draft (id `reviewed_by`); null while pending.
     *
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by', 'id');
    }

    /**
     * The Asset created when this draft was approved; null until approved.
     *
     * @return BelongsTo<Asset, $this>
     */
    public function createdAsset(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'created_asset_id', 'id');
    }

    /**
     * The AssetModel the draft proposes for the new asset.
     *
     * @return BelongsTo<AssetModel, $this>
     */
    public function assetModel(): BelongsTo
    {
        return $this->belongsTo(AssetModel::class, 'model_id', 'id');
    }

    /**
     * The Statuslabel the draft proposes for the new asset.
     *
     * @return BelongsTo<Statuslabel, $this>
     */
    public function statuslabel(): BelongsTo
    {
        return $this->belongsTo(Statuslabel::class, 'status_id', 'id');
    }

    /**
     * The Company scoping the draft (FMCS-aware when enabled).
     *
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id', 'id');
    }

    /**
     * The Location the draft proposes for the new asset; optional.
     *
     * @return BelongsTo<Location, $this>
     */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'location_id', 'id');
    }

    /**
     * Drafts still awaiting review.
     */
    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', AssetCreationSubmissionState::Pending->value);
    }

    /**
     * Drafts that were approved (an Asset exists for them).
     */
    public function scopeApproved(Builder $query): Builder
    {
        return $query->where('status', AssetCreationSubmissionState::Approved->value);
    }

    /**
     * Drafts that were rejected.
     */
    public function scopeRejected(Builder $query): Builder
    {
        return $query->where('status', AssetCreationSubmissionState::Rejected->value);
    }
}
