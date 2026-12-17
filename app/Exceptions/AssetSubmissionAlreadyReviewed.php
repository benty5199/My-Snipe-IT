<?php

namespace App\Exceptions;

use Exception;

/**
 * Thrown by AssetSubmissionReviewAction when the draft it was asked to
 * approve or reject is no longer pending (already approved/rejected).
 * The row lock inside the review transaction plus this exception make
 * double-review impossible: a racing reviewer sees the committed
 * terminal state and bails out without creating a second asset.
 * API consumers map this to 409.
 */
class AssetSubmissionAlreadyReviewed extends Exception {}
