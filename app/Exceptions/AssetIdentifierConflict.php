<?php

namespace App\Exceptions;

use Exception;

/**
 * Thrown when an asset creation draft's proposed asset_tag or non-empty
 * serial collides with ANY existing assets row - including soft-deleted
 * rows (DB-1's full-table unique indices), so a deleted asset's tag can
 * never be resurrected. Raised by CreateAssetCreationSubmissionAction
 * (submission time) and AssetSubmissionReviewAction (review time re-check,
 * QUICK_SPEC: "通过审核时必须锁定草稿、重新查找 Asset、再依 DB 唯一约束
 * 创建；冲突返回 409，草稿仍 pending"). API consumers map this to 409.
 */
class AssetIdentifierConflict extends Exception {}
