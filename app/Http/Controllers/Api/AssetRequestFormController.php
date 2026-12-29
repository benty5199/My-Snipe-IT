<?php

namespace App\Http\Controllers\Api;

use App\Actions\AssetRequestForm\ApproveAssetRequestFormAction;
use App\Actions\AssetRequestForm\AssignAssetRequestFormAction;
use App\Actions\AssetRequestForm\RejectAssetRequestFormAction;
use App\Actions\AssetRequestForm\ReturnAssetRequestFormAction;
use App\Actions\AssetRequestForm\SignAssetRequestFormAction;
use App\Actions\AssetRequestForm\SubmitAssetRequestFormAction;
use App\Actions\AssetRequestForm\ViewAssetRequestFormAction;
use App\Enums\AssetRequestFormState;
use App\Exceptions\InvalidAssetFormTransition;
use App\Helpers\Helper;
use App\Http\Controllers\Controller;
use App\Http\Transformers\AssetRequestFormsTransformer;
use App\Models\Asset;
use App\Models\AssetModel;
use App\Models\AssetRequestForm;
use App\Models\Category;
use App\Models\Company;
use App\Models\User;
use App\Support\SignatureNormalizer;
use App\Support\SignatureValidator;
use Exception;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * 资产领用申请单 API（App 端表单式申请）。
 *
 * 申请人：创建草稿、修改、提交、签字；
 * 管理员：查看、分配设备、终审、退回、拒绝。
 * 权限：申请人 app.login；管理员复用 assets.create。
 */
class AssetRequestFormController extends Controller
{
    /**
     * 当前登录申请人的基础信息（App 表单自动预填）。
     */
    public function myProfile(Request $request): JsonResponse
    {
        $user = $request->user();

        $departmentName = $user->department_id
            ? \App\Models\Department::query()->whereKey($user->department_id)->value('name')
            : null;
        $locationName = $user->location_id
            ? \App\Models\Location::query()->whereKey($user->location_id)->value('name')
            : null;

        $applicantName = $this->displayName($user);

        return response()->json(Helper::formatStandardApiResponse('success', [
            'department' => $departmentName,
            'applicant_name' => $applicantName,
            'employee_number' => $user->employee_num,
            'phone' => $user->mobile ?: $user->phone,
            'office_location' => $locationName,
            'can_approve' => $user->can('create', Asset::class),
            'is_superuser' => $user->isSuperUser(),
        ]));
    }

    /**
     * 按姓名或员工号查询现有用户（申请表单「放大镜」按钮填充用）。
     *
     * 姓名支持中文连写（张三）、西文空格分隔（Smith John）及模糊匹配；
     * 员工号前缀匹配。结果按姓名排序，最多 20 条。
     */
    public function lookupUser(Request $request): JsonResponse
    {
        $keyword = trim((string) $request->input('keyword'));

        if ($keyword === '') {
            return response()->json(
                Helper::formatStandardApiResponse('error', null, '请输入姓名或员工号。'),
                422,
            );
        }

        $users = User::query()
            ->with(['department', 'location'])
            ->where(function ($query) use ($keyword): void {
                $query->where('employee_num', 'like', $keyword.'%')
                    ->orWhere('username', 'like', '%'.$keyword.'%')
                    ->orWhere('first_name', 'like', '%'.$keyword.'%')
                    ->orWhere('last_name', 'like', '%'.$keyword.'%')
                    ->orWhereRaw('CONCAT(last_name, first_name) like ?', ['%'.$keyword.'%'])
                    ->orWhereRaw("CONCAT(last_name, ' ', first_name) like ?", ['%'.$keyword.'%']);
            })
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->limit(20)
            ->get();

        $rows = $users->map(fn (User $user): array => [
            'id' => (int) $user->id,
            'name' => $this->displayName($user),
            'employee_number' => $user->employee_num,
            'phone' => $user->mobile ?: $user->phone,
            'department' => optional($user->department)->name,
            'office_location' => optional($user->location)->name,
        ])->all();

        return response()->json(
            Helper::formatStandardApiResponse('success', ['total' => count($rows), 'rows' => $rows], null),
        );
    }

    /**
     * 中文姓名连写（张三），西文姓名保留空格（Smith John）。
     */
    private function displayName(User $user): string
    {
        $lastName = trim((string) $user->last_name);
        $firstName = trim((string) $user->first_name);

        return match (true) {
            $lastName === '' => $firstName,
            $firstName === '' => $lastName,
            preg_match('/\p{Han}/u', $lastName.$firstName) === 1 => $lastName.$firstName,
            default => $lastName.' '.$firstName,
        };
    }

    /**
     * 管理员待办：申请单列表（待查看/待分配/待签字/待终审）。
     */
    public function pending(): JsonResponse
    {
        if (! auth()->user()->can('create', Asset::class)) {
            return $this->forbidden();
        }

        $query = AssetRequestForm::query()
            ->with(['requestedCategory', 'assignedAsset'])
            ->whereIn('status', [
                AssetRequestFormState::Submitted->value,
                AssetRequestFormState::Viewed->value,
                AssetRequestFormState::Assigned->value,
                AssetRequestFormState::Signed->value,
                // 退回修改中的单据也保留在审批列表，审批员可关闭长期未重提的申请。
                AssetRequestFormState::Returned->value,
            ])
            ->orderBy('created_at');

        $total = (clone $query)->count();
        $rows = $query->limit(100)->get();

        return response()->json(
            Helper::formatStandardApiResponse(
                'success',
                (new AssetRequestFormsTransformer)->transformForms($rows, $total),
                null,
            ),
        );
    }

    /**
     * 待分配申请单的可选资产：同分类且未签出。
     */
    public function assignableAssets(AssetRequestForm $asset_request_form): JsonResponse
    {
        if (! auth()->user()->can('create', Asset::class)) {
            return $this->forbidden();
        }

        $categoryId = $asset_request_form->requested_category_id;

        $assets = Asset::query()
            ->whereNull('assigned_to')
            ->whereNull('assigned_type')
            ->whereHas('status', fn ($query) => $query->where('deployable', 1))
            ->when($categoryId, fn ($query) => $query->whereHas(
                'model',
                fn ($model) => $model->where('category_id', $categoryId),
            ))
            ->with('model:id,name')
            ->orderBy('asset_tag')
            ->limit(100)
            ->get();

        $rows = $assets->map(fn (Asset $asset): array => [
            'id' => (int) $asset->id,
            'asset_tag' => (string) $asset->asset_tag,
            'serial' => $asset->serial,
            'model' => optional($asset->model)->name,
        ])->all();

        return response()->json(
            Helper::formatStandardApiResponse('success', ['total' => count($rows), 'rows' => $rows], null),
        );
    }

    /**
     * 我的申请列表。
     */
    public function index(Request $request): JsonResponse
    {
        $query = AssetRequestForm::query()
            ->with(['requestedCategory', 'assignedAsset'])
            ->where('user_id', auth()->id())
            ->orderByDesc('created_at');

        if ($request->filled('status')) {
            $query->where('status', (string) $request->input('status'));
        }

        $total = (clone $query)->count();
        $rows = $query->limit(100)->get();

        return response()->json(
            Helper::formatStandardApiResponse(
                'success',
                (new AssetRequestFormsTransformer)->transformForms($rows, $total),
                null,
            ),
        );
    }

    /**
     * 申请表单下拉数据：资产分类（设备类型）+ 资产型号（含所属分类，供管理员分配时选型）。
     */
    public function formOptions(): JsonResponse
    {
        $categories = Category::query()
            ->where('category_type', 'asset')
            ->orderBy('name')
            ->limit(500)
            ->get(['id', 'name']);

        $models = AssetModel::query()->orderBy('name')->limit(1000)->get(['id', 'name', 'category_id']);

        return response()->json(
            Helper::formatStandardApiResponse('success', [
                'categories' => $categories->map(fn ($c): array => ['id' => (int) $c->id, 'name' => (string) $c->name])->all(),
                'models' => $models->map(fn ($m): array => [
                    'id' => (int) $m->id,
                    'name' => (string) $m->name,
                    'category_id' => $m->category_id !== null ? (int) $m->category_id : null,
                ])->all(),
            ], null),
        );
    }

    /**
     * 分配可选型号：仅返回申请分类下的型号，并附带可领用资产数量。
     *
     * 该分类下没有可用资产时仍返回分类内型号，由界面提示暂无可领用资产；
     * 不得回退展示其他分类，避免审批员误选。
     */
    public function assignableModels(Request $request): JsonResponse
    {
        if (! auth()->user()->can('create', Asset::class)) {
            return $this->forbidden();
        }

        $categoryId = (int) $request->input('category_id');

        $availableByModel = DB::table('assets')
            ->select('model_id', DB::raw('count(*) as total'))
            ->whereNull('assigned_to')
            ->whereNull('assigned_type')
            ->whereNull('deleted_at')
            ->whereNotNull('model_id')
            ->whereIn('status_id', DB::table('status_labels')->where('deployable', 1)->select('id'))
            ->groupBy('model_id')
            ->pluck('total', 'model_id');

        $categoryModelIds = AssetModel::query()
            ->when($categoryId > 0, fn ($query) => $query->where('category_id', $categoryId))
            ->pluck('id')
            ->all();

        // 无论是否有库存，都只在申请分类内选型；available=0 由界面明确提示。
        $modelIds = $categoryModelIds;

        $models = AssetModel::query()
            ->whereIn('id', $modelIds)
            ->orderBy('name')
            ->limit(1000)
            ->get(['id', 'name', 'category_id']);

        $rows = $models->map(fn (AssetModel $model): array => [
            'id' => (int) $model->id,
            'name' => (string) $model->name,
            'category_id' => $model->category_id !== null ? (int) $model->category_id : null,
            'available' => (int) ($availableByModel[$model->id] ?? 0),
        ])->all();

        $hasAvailable = $models->contains(
            fn (AssetModel $model): bool => (int) ($availableByModel[$model->id] ?? 0) > 0,
        );

        return response()->json(
            Helper::formatStandardApiResponse('success', [
                'total' => count($rows),
                'rows' => $rows,
                'has_available' => $hasAvailable,
            ], null),
        );
    }

    /**
     * 按型号列出可选资产（管理员分配用）：未签出且状态可领用。
     */
    public function assignableAssetsByModel(Request $request): JsonResponse
    {
        if (! auth()->user()->can('create', Asset::class)) {
            return $this->forbidden();
        }

        $modelId = (int) $request->input('model_id');

        $assets = Asset::query()
            ->whereNull('assigned_to')
            ->whereNull('assigned_type')
            ->whereHas('status', fn ($query) => $query->where('deployable', 1))
            ->when($modelId > 0, fn ($query) => $query->where('model_id', $modelId))
            ->with('model:id,name')
            ->orderBy('asset_tag')
            ->limit(200)
            ->get();

        $rows = $assets->map(fn (Asset $asset): array => [
            'id' => (int) $asset->id,
            'asset_tag' => (string) $asset->asset_tag,
            'serial' => $asset->serial,
            'model' => optional($asset->model)->name,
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
        $user = auth()->user();

        $form = DB::transaction(fn (): AssetRequestForm => AssetRequestForm::create(array_merge($data, [
            'form_no' => $this->nextFormNumber(),
            'user_id' => $user->id,
            'company_id' => $user->company_id,
            'status' => AssetRequestFormState::Draft->value,
        ])));

        return response()->json(
            Helper::formatStandardApiResponse(
                'success',
                (new AssetRequestFormsTransformer)->transformFormDetail($form),
                null,
            ),
            201,
        );
    }

    public function show(AssetRequestForm $asset_request_form): JsonResponse
    {
        $user = auth()->user();
        $isOwner = (int) $asset_request_form->user_id === (int) $user->id;
        $isApprover = $user->can('create', Asset::class)
            && Company::isCurrentUserHasAccess($asset_request_form);

        if (! $isOwner && ! $isApprover) {
            return $this->forbidden();
        }

        $asset_request_form->loadMissing('reviewerSigner:id,first_name,last_name');

        return response()->json(
            Helper::formatStandardApiResponse(
                'success',
                (new AssetRequestFormsTransformer)->transformFormDetail($asset_request_form),
                null,
            ),
        );
    }

    /**
     * 修改草稿或被退回的申请单（仅本人、仅可编辑状态）。
     */
    public function update(Request $request, AssetRequestForm $asset_request_form): JsonResponse
    {
        if ((int) $asset_request_form->user_id !== (int) auth()->id()) {
            return $this->forbidden();
        }

        if (! $asset_request_form->status->isEditableByApplicant()) {
            return $this->conflict('当前状态不可修改。');
        }

        $data = $this->validatedPayload($request);
        $asset_request_form->update($data);

        return response()->json(
            Helper::formatStandardApiResponse(
                'success',
                (new AssetRequestFormsTransformer)->transformFormDetail($asset_request_form->fresh()),
                null,
            ),
        );
    }

    /**
     * 提交申请单。
     */
    public function submit(AssetRequestForm $asset_request_form): JsonResponse
    {
        if ((int) $asset_request_form->user_id !== (int) auth()->id()) {
            return $this->forbidden();
        }

        try {
            SubmitAssetRequestFormAction::run($asset_request_form);
        } catch (InvalidAssetFormTransition $e) {
            return $this->conflict($e->getMessage());
        }

        return response()->json(
            Helper::formatStandardApiResponse(
                'success',
                (new AssetRequestFormsTransformer)->transformFormDetail($asset_request_form->fresh()),
                null,
            ),
        );
    }

    /**
     * 申请人签字（上传电子签名 + 可选补充说明）。
     */
    public function sign(Request $request, AssetRequestForm $asset_request_form): JsonResponse
    {
        if ((int) $asset_request_form->user_id !== (int) auth()->id()) {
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
            SignAssetRequestFormAction::run(
                $asset_request_form,
                (string) $signature,
                $request->input('extra_note'),
            );
        } catch (InvalidAssetFormTransition $e) {
            return $this->conflict($e->getMessage());
        }

        return response()->json(
            Helper::formatStandardApiResponse(
                'success',
                (new AssetRequestFormsTransformer)->transformFormDetail($asset_request_form->fresh()),
                null,
            ),
        );
    }

    /**
     * 管理员动作：view / assign / approve / return / reject。
     */
    public function review(Request $request, AssetRequestForm $asset_request_form): JsonResponse
    {
        if (! auth()->user()->can('create', Asset::class)) {
            return $this->forbidden();
        }

        if (! Company::isCurrentUserHasAccess($asset_request_form)) {
            return $this->forbidden();
        }

        $action = (string) $request->input('action');
        $reviewer = auth()->user();

        try {
            switch ($action) {
                case 'view':
                    ViewAssetRequestFormAction::run($asset_request_form, $reviewer);
                    break;

                case 'assign':
                    $assetId = (int) $request->input('asset_id');
                    $asset = Asset::find($assetId);
                    if (! $asset) {
                        return $this->unprocessable('资产不存在。');
                    }
                    AssignAssetRequestFormAction::run($asset_request_form, $asset, $reviewer);
                    break;

                case 'approve':
                    // App 端原生画板签字随 approve 提交；Web 端已扫码预存则传空，Action 校验已存在。
                    $sig = $request->input('reviewer_signature_data');
                    ApproveAssetRequestFormAction::run(
                        $asset_request_form,
                        $reviewer,
                        is_string($sig) ? $sig : null,
                    );
                    break;

                case 'return':
                    ReturnAssetRequestFormAction::run($asset_request_form, $reviewer, (string) $request->input('review_note'));
                    break;

                case 'reject':
                    RejectAssetRequestFormAction::run($asset_request_form, $reviewer, (string) $request->input('review_note'));
                    break;

                default:
                    return $this->unprocessable('未知操作。');
            }
        } catch (InvalidAssetFormTransition $e) {
            return $this->conflict($e->getMessage());
        } catch (InvalidArgumentException $e) {
            Log::warning('资产领用申请单审批被拒绝', [
                'form_id' => $asset_request_form->id,
                'form_no' => $asset_request_form->form_no,
                'status' => $asset_request_form->status->value,
                'assigned_asset_id' => $asset_request_form->assigned_asset_id,
                'action' => $action,
                'reason' => $e->getMessage(),
            ]);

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
                (new AssetRequestFormsTransformer)->transformFormDetail($asset_request_form->fresh()),
                null,
            ),
        );
    }

    /**
     * 资产板块角标计数（任何登录用户可调用，不再对普通员工 403）。
     *
     * 口径拆分为两部分，职责互不重叠：
     *   - request_count / return_count / stockin_count / total：审批侧待办，仅资产管理员有值，否则为 0；
     *   - my_request_todo_count：申请侧「我的待办」= 我本人资产领用单的 assigned（待我签字）+ returned（待我修改重提）；
     *   - my_return_todo_count：申请侧「我的待办」= 我本人资产退还单的 returned（待我修改重提）。
     */
    public function pendingCount(): JsonResponse
    {
        $user = auth()->user();
        $canApprove = $user->can('create', Asset::class);

        $requestCount = $canApprove ? AssetRequestForm::query()->awaitingAdmin()->count() : 0;
        $returnCount = $canApprove ? \App\Models\AssetReturnForm::query()->awaitingAdmin()->count() : 0;
        $stockinCount = $canApprove ? \App\Models\AssetStockInForm::query()->awaitingAdmin()->count() : 0;

        $myRequestTodo = AssetRequestForm::query()
            ->where('user_id', $user->id)
            ->whereIn('status', [
                \App\Enums\AssetRequestFormState::Assigned->value,
                \App\Enums\AssetRequestFormState::Returned->value,
            ])
            ->count();

        $myReturnTodo = \App\Models\AssetReturnForm::query()
            ->where('user_id', $user->id)
            ->where('status', \App\Enums\AssetReturnFormState::Returned->value)
            ->count();

        return response()->json(
            Helper::formatStandardApiResponse('success', [
                'request_count' => $requestCount,
                'return_count' => $returnCount,
                'stockin_count' => $stockinCount,
                'my_request_todo_count' => $myRequestTodo,
                'my_return_todo_count' => $myReturnTodo,
                // total 保持为「审批侧待办」，供审批页/底部审批角标沿用，不混入申请侧数量。
                'total' => $requestCount + $returnCount + $stockinCount,
            ], null),
        );
    }

    /**
     * 生成申请单编号：ZCSQ + yyyymmdd + 3 位当日顺序号（含已软删记录，避免重号）。
     */
    private function nextFormNumber(): string
    {
        $prefix = 'ZCSQ'.now()->format('Ymd');

        $latest = AssetRequestForm::withTrashed()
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
            'requested_category_id' => ['required', 'integer', 'exists:categories,id'],
            'requested_category_name' => ['nullable', 'string', 'max:191'],
            'requested_model_id' => ['nullable', 'integer', 'exists:models,id'],
            'requested_model_name' => ['nullable', 'string', 'max:191'],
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
