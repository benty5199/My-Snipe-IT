<?php

namespace App\Http\Controllers\Api;

use App\Actions\AssetCreationSubmissions\AssetSubmissionReviewAction;
use App\Actions\AssetCreationSubmissions\CreateAssetCreationSubmissionAction;
use App\Exceptions\AssetIdentifierConflict;
use App\Exceptions\AssetSubmissionAlreadyReviewed;
use App\Helpers\Helper;
use App\Http\Controllers\Controller;
use App\Http\Requests\IndexAssetCreationSubmissionsRequest;
use App\Http\Requests\ReviewAssetCreationSubmissionRequest;
use App\Http\Requests\StoreAssetCreationSubmissionRequest;
use App\Http\Transformers\AssetCreationSubmissionsTransformer;
use App\Models\AssetCreationSubmission;
use App\Models\Company;
use Exception;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use InvalidArgumentException;

class AssetCreationSubmissionsController extends Controller
{
    public function index(IndexAssetCreationSubmissionsRequest $request): JsonResponse
    {
        $query = AssetCreationSubmission::query()
            ->with([
                'submitter',
                'reviewer',
                'assetModel',
                'statuslabel',
                'company',
                'location',
                'createdAsset',
            ])
            ->orderByDesc('created_at');

        Company::scopeCompanyables($query, 'company_id');

        if ($request->filled('status')) {
            $status = $request->input('status');
            if ($status === 'pending') {
                $query->pending();
            } elseif ($status === 'approved') {
                $query->approved();
            } elseif ($status === 'rejected') {
                $query->rejected();
            }
        } else {
            $query->pending();
        }

        $total = $query->count();
        $offset = ($request->input('offset') > $total) ? $total : app('api_offset_value');
        $limit = app('api_limit_value');

        $rows = $query->skip($offset)->take($limit)->get();

        return response()->json(
            Helper::formatStandardApiResponse(
                'success',
                (new AssetCreationSubmissionsTransformer)->transformSubmissions($rows, $total),
                null,
            ),
        );
    }

    public function store(StoreAssetCreationSubmissionRequest $request): JsonResponse
    {
        try {
            $companyId = $request->input('company_id');
            if ($companyId !== null) {
                $company = Company::find($companyId);
                if (! $company || ! Company::isCurrentUserHasAccess($company)) {
                    throw new AuthorizationException;
                }
            }

            $locationId = $request->input('location_id');

            $submission = CreateAssetCreationSubmissionAction::run(
                auth()->user(),
                (string) $request->input('scan_kind'),
                (string) $request->input('scan_value'),
                (string) $request->input('asset_tag'),
                $request->input('serial'),
                $request->input('model_id') !== null ? (int) $request->input('model_id') : null,
                $request->input('status_id') !== null ? (int) $request->input('status_id') : null,
                $request->input('proposed_fields'),
                $companyId !== null ? (int) $companyId : null,
                $locationId !== null ? (int) $locationId : null,
            );
        } catch (AuthorizationException $e) {
            return response()->json(
                Helper::formatStandardApiResponse('error', null, trans('general.insufficient_permissions')),
                403,
            );
        } catch (AssetIdentifierConflict $e) {
            return response()->json(
                Helper::formatStandardApiResponse('error', null, $e->getMessage()),
                409,
            );
        } catch (InvalidArgumentException $e) {
            return response()->json(
                Helper::formatStandardApiResponse('error', null, $e->getMessage()),
                422,
            );
        } catch (Exception $e) {
            report($e);

            return response()->json(
                Helper::formatStandardApiResponse('error', null, trans('general.something_went_wrong')),
                500,
            );
        }

        return response()->json(
            Helper::formatStandardApiResponse('success', [
                'submission_id' => (int) $submission->id,
                'status' => $submission->status->value,
            ], null),
            201,
        );
    }

    public function review(
        ReviewAssetCreationSubmissionRequest $request,
        AssetCreationSubmission $assetCreationSubmission
    ): JsonResponse {
        try {
            if (! Company::isCurrentUserHasAccess($assetCreationSubmission)) {
                throw new AuthorizationException;
            }

            $decision = (string) $request->input('decision');
            $note = $request->input('review_note');

            $assetId = null;
            if ($decision === 'approve') {
                $asset = AssetSubmissionReviewAction::approve($assetCreationSubmission, auth()->user(), $note);
                $assetId = (int) $asset->id;
            } else {
                $assetCreationSubmission = AssetSubmissionReviewAction::reject($assetCreationSubmission, auth()->user(), (string) $note);
            }
        } catch (AuthorizationException $e) {
            return response()->json(
                Helper::formatStandardApiResponse('error', null, trans('general.insufficient_permissions')),
                403,
            );
        } catch (AssetSubmissionAlreadyReviewed $e) {
            return response()->json(
                Helper::formatStandardApiResponse('error', null, $e->getMessage()),
                409,
            );
        } catch (AssetIdentifierConflict $e) {
            return response()->json(
                Helper::formatStandardApiResponse('error', null, $e->getMessage()),
                409,
            );
        } catch (InvalidArgumentException $e) {
            return response()->json(
                Helper::formatStandardApiResponse('error', null, $e->getMessage()),
                422,
            );
        } catch (Exception $e) {
            report($e);

            return response()->json(
                Helper::formatStandardApiResponse('error', null, trans('general.something_went_wrong')),
                500,
            );
        }

        $fresh = $assetCreationSubmission->fresh();

        return response()->json(
            Helper::formatStandardApiResponse('success', [
                'submission_id' => (int) $fresh->id,
                'status' => $fresh->status->value,
                'asset_id' => $assetId,
            ], null),
        );
    }
}
