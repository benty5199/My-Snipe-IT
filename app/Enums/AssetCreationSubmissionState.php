<?php

namespace App\Enums;

/**
 * Lifecycle for an AssetCreationSubmission (the "scan miss" drafting flow).
 *
 *   pending   Submitted by a scan that didn't match an existing asset, awaiting review.
 *   approved  Reviewer re-checked uniqueness and created a real Asset from it.
 *   rejected  Reviewer declined the draft; a review_note may explain why.
 *
 * Terminal states are approved / rejected. Once reviewed the draft is not
 * re-opened; every review path guards transitions against this.
 *
 * The status column is a varchar(16) so further states (e.g. `expired`) can be
 * added later without a schema migration - only the enum needs a new case and
 * the review action needs the transition wiring.
 */
enum AssetCreationSubmissionState: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';

    /**
     * "Awaiting review" - only pending drafts are shown to reviewers and may
     * still be acted on by a review action.
     */
    public function isOpen(): bool
    {
        return $this === self::Pending;
    }

    /**
     * Terminal states are irreversible; a reviewed draft can't be re-opened.
     */
    public function isTerminal(): bool
    {
        return in_array($this, [self::Approved, self::Rejected], true);
    }
}
