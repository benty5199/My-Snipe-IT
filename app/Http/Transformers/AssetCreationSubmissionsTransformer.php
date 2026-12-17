<?php

namespace App\Http\Transformers;

use App\Helpers\Helper;
use App\Models\AssetCreationSubmission;
use Illuminate\Support\Collection;

class AssetCreationSubmissionsTransformer
{
    public function transformSubmissions(Collection $rows, int $total): array
    {
        $payloadRows = [];
        foreach ($rows as $row) {
            $payloadRows[] = $this->transformSubmission($row);
        }

        return [
            'total' => $total,
            'rows' => $payloadRows,
        ];
    }

    public function transformSubmission(AssetCreationSubmission $submission): array
    {
        $submitter = $submission->submitter;
        $reviewer = $submission->reviewer;
        $model = $submission->assetModel;
        $statuslabel = $submission->statuslabel;
        $company = $submission->company;
        $location = $submission->location;
        $createdAsset = $submission->createdAsset;

        return [
            'id' => (int) $submission->id,
            'status' => $submission->status->value,
            'scan' => [
                'kind' => e($submission->scan_kind),
                'value' => e($submission->scan_value),
            ],
            'asset_tag' => e($submission->asset_tag),
            'serial' => $submission->serial !== null ? e($submission->serial) : null,
            'proposed_fields' => $submission->proposed_fields,
            'review_note' => $submission->review_note !== null ? e($submission->review_note) : null,
            'created_at' => Helper::getFormattedDateObject($submission->created_at, 'datetime'),
            'reviewed_at' => $submission->reviewed_at
                ? Helper::getFormattedDateObject($submission->reviewed_at, 'datetime')
                : null,
            'submitter' => $submitter ? [
                'id' => (int) $submitter->id,
                'name' => e($submitter->display_name),
                'url' => route('users.show', $submitter->id),
            ] : null,
            'reviewer' => $reviewer ? [
                'id' => (int) $reviewer->id,
                'name' => e($reviewer->display_name),
                'url' => route('users.show', $reviewer->id),
            ] : null,
            'model' => $model ? [
                'id' => (int) $model->id,
                'name' => e($model->name),
                'url' => route('models.show', $model->id),
            ] : null,
            'statuslabel' => $statuslabel ? [
                'id' => (int) $statuslabel->id,
                'name' => e($statuslabel->name),
            ] : null,
            'company' => $company ? [
                'id' => (int) $company->id,
                'name' => e($company->name),
            ] : null,
            'location' => $location ? [
                'id' => (int) $location->id,
                'name' => e($location->name),
            ] : null,
            'created_asset' => $createdAsset ? [
                'id' => (int) $createdAsset->id,
                'name' => e($createdAsset->display_name),
                'asset_tag' => e($createdAsset->asset_tag),
                'url' => $createdAsset->present()->viewUrl(),
            ] : null,
        ];
    }
}
