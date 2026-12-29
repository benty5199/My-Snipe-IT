<?php

namespace App\Http\Controllers\Api;

use App\Actions\AssetReturnForm\ApproveAssetReturnFormAction;
use App\Actions\AssetReturnForm\RejectAssetReturnFormAction;
use App\Actions\AssetReturnForm\ReturnAssetReturnFormAction;
use App\Actions\AssetReturnForm\SubmitAssetReturnFormAction;
use App\Actions\AssetReturnForm\ViewAssetReturnFormAction;
use App\Enums\AssetReturnFormState;
use App\Exceptions\InvalidAssetFormTransition;
use App\Helpers\Helper;
use App\Http\Controllers\Controller;
use App\Http\Transformers\AssetReturnFormsTransformer;
use App\Models\Asset;
use App\Models\AssetReturnForm;
use App\Models\Company;
use App\Models\User;
use App\Support\SignatureNormalizer;
use App\Support\SignatureValidator;
use Exception;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * 资产退还单 API（App 端表单式退还）。
 *
 * 申请人：创建草稿、修改、提交；管理员：查看、核准回收、退回、拒绝。
 * 退还资产限本人已领用资产。权限：申请人 app.login；管理员复用 assets.create。
 */
class AssetReturnFormController extends Controller
{
    /**
     * 管理员待办：退还单列表（待查看/待核准）。
     */
    public function pending(): JsonResponse
    {
        if (! auth()->user()->can('create', Asset::class)) {
            return $this->forbidden();
        }

        $query = AssetReturnForm::query()
            ->with(['asset'])
            ->whereIn('status', [
                AssetReturnFormState::Submitted->value,
                AssetReturnFormState::Viewed->value,
            ])
            ->orderBy('created_at');

        $total = (clone $query)->count();
        $rows = $query->limit(100)->get();

        return response()->json(
            Helper::formatStandardApiResponse(
                'success',
                (new AssetReturnFormsTransformer)->transformForms($rows, $total),
                null,
            ),
        );
    }

    /**
     * 我的退还列表。
     */
    public function index(Request $request): JsonResponse
    {
        $query = AssetReturnForm::query()
            ->with(['asset'])
            ->where(function ($builder): void {
                $builder->where('user_id', auth()->id())
                    ->orWhere('created_by', auth()->id());
            })
            ->orderByDesc('created_at');

        if ($request->filled('status')) {
            $query->where('status', (string) $request->input('status'));
        }

        $total = (clone $query)->count();
        $rows = $query->limit(100)->get();

        return response()->json(
            Helper::formatStandardApiResponse(
                'success',
                (new AssetReturnFormsTransformer)->transformForms($rows, $total),
                null,
            ),
        );
    }

    /**
     * 可选退还资产：仅本人当前已领用的资产。
     */
    public function returnableAssets(): JsonResponse
    {
        $assets = Asset::query()
            ->with(['model'])
            ->where('assigned_to', auth()->id())
            ->where('assigned_type', User::class)
            ->orderBy('asset_tag')
            ->limit(500)
            ->get();

        $rows = $assets->map(fn (Asset $a): array => [
            'asset_id' => (int) $a->id,
            'asset_tag' => (string) $a->asset_tag,
            'serial' => $a->serial,
            'device_model' => optional($a->model)->name,
        ])->all();

        return response()->json(
            Helper::formatStandardApiResponse('success', ['total' => count($rows), 'rows' => $rows], null),
        );
    }

    /**
     * 创建草稿。
     */
    public function store(Request $request): JsonResponse
    {
        $data = $this->validatedPayload($request);
        $actor = auth()->user();
        $targetUser = $this->resolveTargetUser($data, (int) $actor->id);

        if (! $targetUser) {
            return $this->unprocessable('被退还人不存在。');
        }

        if (! $this->assetBelongsToUser((int) $data['asset_id'], (int) $targetUser->id)) {
            return $this->unprocessable('所选资产不属于该员工的已领用资产。');
        }

        $form = DB::transaction(fn (): AssetReturnForm => AssetReturnForm::create(array_merge($data, [
            'form_no' => $this->nextFormNumber(),
            'user_id' => $targetUser->id,
            'created_by' => $actor->id,
            'company_id' => $targetUser->company_id ?: $actor->company_id,
            'status' => AssetReturnFormState::Draft->value,
        ])));

        return response()->json(
            Helper::formatStandardApiResponse(
                'success',
                (new AssetReturnFormsTransformer)->transformFormDetail($form),
                null,
            ),
            201,
        );
    }

    public function show(AssetReturnForm $asset_return_form): JsonResponse
    {
        // 本人/代填人，或具备资产审批权限的管理员（审批详情需要读取签名）
        if (! $this->canManage($asset_return_form) && ! auth()->user()->can('create', Asset::class)) {
            return $this->forbidden();
        }

        $asset_return_form->loadMissing('reviewerSigner:id,first_name,last_name');

        return response()->json(
            Helper::formatStandardApiResponse(
                'success',
                (new AssetReturnFormsTransformer)->transformFormDetail($asset_return_form),
                null,
            ),
        );
    }

    /**
     * 修改草稿或被退回的退还单。
     */
    public function update(Request $request, AssetReturnForm $asset_return_form): JsonResponse
    {
        if (! $this->canManage($asset_return_form)) {
            return $this->forbidden();
        }

        if (! $asset_return_form->status->isEditableByApplicant()) {
            return $this->conflict('当前状态不可修改。');
        }

        $data = $this->validatedPayload($request);
        $actor = auth()->user();
        $targetUser = $this->resolveTargetUser($data, (int) $asset_return_form->user_id);

        if (! $targetUser) {
            return $this->unprocessable('被退还人不存在。');
        }

        if (! $this->assetBelongsToUser((int) $data['asset_id'], (int) $targetUser->id)) {
            return $this->unprocessable('所选资产不属于该员工的已领用资产。');
        }

        $asset_return_form->update(array_merge($data, [
            'user_id' => $targetUser->id,
            'company_id' => $targetUser->company_id ?: $asset_return_form->company_id,
        ]));

        return response()->json(
            Helper::formatStandardApiResponse(
                'success',
                (new AssetReturnFormsTransformer)->transformFormDetail($asset_return_form->fresh()),
                null,
            ),
        );
    }

    /**
     * 提交退还单（含签名校验）。
     */
    public function submit(Request $request, AssetReturnForm $asset_return_form): JsonResponse
    {
        if (! $this->canManage($asset_return_form)) {
            return $this->forbidden();
        }

        $request->validate([
            'signature_data' => ['required', 'string'],
            'extra_note' => ['nullable', 'string', 'max:2000'],
        ]);

        // 统一压缩入库：签名体积上限由 SignatureNormalizer 统一控制（≤15KB）。
        $signature = SignatureNormalizer::normalize((string) $request->input('signature_data'));

        if (! SignatureValidator::isValid($signature)) {
            return response()->json(
                Helper::formatStandardApiResponse('error', null, '签名格式非法或文件过大（上限 200KB，需 PNG/WEBP）。'),
                422,
            );
        }

        try {
            $asset_return_form->signature_data = (string) $signature;
            $asset_return_form->signed_at = now();
            if ($request->filled('extra_note')) {
                $asset_return_form->extra_note = (string) $request->input('extra_note');
            }
            $asset_return_form->save();

            SubmitAssetReturnFormAction::run($asset_return_form);
        } catch (InvalidAssetFormTransition $e) {
            return $this->conflict($e->getMessage());
        }

        return response()->json(
            Helper::formatStandardApiResponse(
                'success',
                (new AssetReturnFormsTransformer)->transformFormDetail($asset_return_form->fresh()),
                null,
            ),
        );
    }

    /**
     * 管理员动作：view / approve / return / reject。
     */
    public function review(Request $request, AssetReturnForm $asset_return_form): JsonResponse
    {
        if (! auth()->user()->can('create', Asset::class)) {
            return $this->forbidden();
        }

        if (! Company::isCurrentUserHasAccess($asset_return_form)) {
            return $this->forbidden();
        }

        $action = (string) $request->input('action');
        $reviewer = auth()->user();

        try {
            switch ($action) {
                case 'view':
                    ViewAssetReturnFormAction::run($asset_return_form, $reviewer);
                    break;

                case 'approve':
                    // App 端原生画板签字随 approve 提交；Web 端已扫码预存则传空，Action 校验已存在。
                    $sig = $request->input('reviewer_signature_data');
                    ApproveAssetReturnFormAction::run(
                        $asset_return_form,
                        $reviewer,
                        is_string($sig) ? $sig : null,
                    );
                    break;

                case 'return':
                    ReturnAssetReturnFormAction::run($asset_return_form, $reviewer, (string) $request->input('review_note'));
                    break;

                case 'reject':
                    RejectAssetReturnFormAction::run($asset_return_form, $reviewer, (string) $request->input('review_note'));
                    break;

                default:
                    return $this->unprocessable('未知操作。');
            }
        } catch (InvalidAssetFormTransition $e) {
            return $this->conflict($e->getMessage());
        } catch (InvalidArgumentException $e) {
            return $this->unprocessable($e->getMessage());
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (Exception $e) {
            report($e);

            return response()->json(
                Helper::formatStandardApiResponse('error', null, trans('general.something_went_wrong')),
                500,
            );
        }

        return response()->json(
            Helper::formatStandardApiResponse(
                'success',
                (new AssetReturnFormsTransformer)->transformFormDetail($asset_return_form->fresh()),
                null,
            ),
        );
    }

    /**
     * 指定员工当前已领用的资产（代填退还单时按工号/姓名查询后使用）。
     */
    public function userAssets(Request $request): JsonResponse
    {
        $userId = (int) $request->input('user_id');

        if ($userId <= 0 || ! User::query()->whereKey($userId)->exists()) {
            return $this->unprocessable('用户不存在。');
        }

        $assets = Asset::query()
            ->with(['model'])
            ->where('assigned_to', $userId)
            ->where('assigned_type', User::class)
            ->orderBy('asset_tag')
            ->limit(500)
            ->get();

        $rows = $assets->map(fn (Asset $a): array => [
            'asset_id' => (int) $a->id,
            'asset_tag' => (string) $a->asset_tag,
            'serial' => $a->serial,
            'device_model' => optional($a->model)->name,
        ])->all();

        return response()->json(
            Helper::formatStandardApiResponse('success', ['total' => count($rows), 'rows' => $rows], null),
        );
    }

    /**
     * 当前账号是否可以操作该单据：被退还员工本人，或代填人。
     */
    private function canManage(AssetReturnForm $form): bool
    {
        $userId = (int) auth()->id();

        return (int) $form->user_id === $userId || (int) $form->created_by === $userId;
    }

    /**
     * 解析被退还员工：优先取表单传入的 target_user_id，未传则沿用默认值。
     *
     * @param  array<string, mixed>  $data
     */
    private function resolveTargetUser(array $data, int $fallbackUserId): ?User
    {
        $targetUserId = (int) ($data['target_user_id'] ?? 0);

        if ($targetUserId <= 0) {
            $targetUserId = $fallbackUserId;
        }

        return User::query()->find($targetUserId);
    }

    private function assetBelongsToUser(int $assetId, int $userId): bool
    {
        return Asset::query()
            ->where('id', $assetId)
            ->where('assigned_to', $userId)
            ->where('assigned_type', User::class)
            ->exists();
    }

    /**
     * 生成退还单编号：ZCTH + yyyymmdd + 3 位当日顺序号（含已软删记录，避免重号）。
     */
    private function nextFormNumber(): string
    {
        $prefix = 'ZCTH'.now()->format('Ymd');

        $latest = AssetReturnForm::withTrashed()
            ->where('form_no', 'like', $prefix.'%')
            ->lockForUpdate()
            ->orderByDesc('form_no')
            ->value('form_no');

        $sequence = $latest ? ((int) substr((string) $latest, -3)) + 1 : 1;

        return $prefix.str_pad((string) $sequence, 3, '0', STR_PAD_LEFT);
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedPayload(Request $request): array
    {
        return $request->validate([
            'department' => ['required', 'string', 'max:191'],
            'applicant_name' => ['required', 'string', 'max:191'],
            'employee_number' => ['required', 'string', 'max:191'],
            'phone' => ['required', 'string', 'digits:11'],
            'office_location' => ['required', 'string', 'max:191'],
            'asset_id' => ['required', 'integer', 'exists:assets,id'],
            'target_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'device_model' => ['nullable', 'string', 'max:191'],
            'asset_tag' => ['required', 'string', 'max:191'],
            'serial' => ['nullable', 'string', 'max:191'],
            'extra_note' => ['nullable', 'string', 'max:2000'],
        ]);
    }

    private function forbidden(): JsonResponse
    {
        return response()->json(
            Helper::formatStandardApiResponse('error', null, trans('general.insufficient_permissions')),
            403,
        );
    }

    private function conflict(string $message): JsonResponse
    {
        return response()->json(Helper::formatStandardApiResponse('error', null, $message), 409);
    }

    private function unprocessable(string $message): JsonResponse
    {
        return response()->json(Helper::formatStandardApiResponse('error', null, $message), 422);
    }
}
