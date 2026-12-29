<?php

namespace App\Http\Controllers\Api;

use App\Actions\ConsumableRequestForm\ApproveConsumableRequestFormAction;
use App\Actions\ConsumableRequestForm\AssignConsumableRequestFormAction;
use App\Actions\ConsumableRequestForm\RejectConsumableRequestFormAction;
use App\Actions\ConsumableRequestForm\ReturnConsumableRequestFormAction;
use App\Actions\ConsumableRequestForm\SignConsumableRequestFormAction;
use App\Actions\ConsumableRequestForm\SubmitConsumableRequestFormAction;
use App\Actions\ConsumableRequestForm\ViewConsumableRequestFormAction;
use App\Enums\ConsumableRequestFormState;
use App\Exceptions\InvalidAssetFormTransition;
use App\Helpers\Helper;
use App\Http\Controllers\Controller;
use App\Http\Transformers\ConsumableRequestFormsTransformer;
use App\Models\Category;
use App\Models\Company;
use App\Models\Consumable;
use App\Models\ConsumableRequestForm;
use App\Models\User;
use App\Support\SignatureNormalizer;
use App\Support\SignatureValidator;
use Exception;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/**
 * 耗材申请单 API（App / Web 共用）。
 *
 * 申请人：创建草稿、修改、提交、签字、查看历史；
 * 管理员：查看、填写分配信息、终审、退回、拒绝。
 * 权限：申请人 app.login；管理员复用 consumables.create，与 Web 审批端一致。
 */
class ConsumableRequestFormController extends Controller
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

        return response()->json(Helper::formatStandardApiResponse('success', [
            'department' => $departmentName,
            'applicant_name' => $this->displayName($user),
            'employee_number' => $user->employee_num,
            'phone' => $user->mobile ?: $user->phone,
            'office_location' => $locationName,
            'can_approve' => $user->can('create', Consumable::class),
            'is_superuser' => $user->isSuperUser(),
        ]));
    }

    /**
     * 按姓名或员工号查询现有用户（表单放大镜填充用）。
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
     * 管理员待办：待查看/待分配/待签字/待终审的耗材申请单。
     */
    public function pending(): JsonResponse
    {
        if (! auth()->user()->can('create', Consumable::class)) {
            return $this->forbidden();
        }

        $query = ConsumableRequestForm::query()
            ->with(['requestedCategory'])
            ->whereIn('status', [
                ConsumableRequestFormState::Submitted->value,
                ConsumableRequestFormState::Viewed->value,
                ConsumableRequestFormState::Assigned->value,
                ConsumableRequestFormState::Signed->value,
                // 退回修改中的单据也可由审批员拒绝关闭，避免长期挂起。
                ConsumableRequestFormState::Returned->value,
            ])
            ->orderBy('created_at');

        $total = (clone $query)->count();
        $rows = $query->limit(100)->get();

        return response()->json(
            Helper::formatStandardApiResponse(
                'success',
                (new ConsumableRequestFormsTransformer)->transformForms($rows, $total),
                null,
            ),
        );
    }

    /**
     * 管理员待办数量（耗材申请）。
     */
    /**
     * 耗材申请角标计数（任何登录用户可调用，不再对普通员工 403）。
     *
     * 口径拆分为两部分，职责互不重叠：
     *   - request_count / total：审批侧待办（submitted / viewed / signed），仅耗材管理员有值，否则为 0；
     *   - my_todo_count：申请侧「我的待办」= assigned（待我签字）+ returned（待我修改重提）。
     */
    public function pendingCount(): JsonResponse
    {
        $user = auth()->user();

        $adminCount = $user->can('create', Consumable::class)
            ? ConsumableRequestForm::query()->awaitingAdmin()->count()
            : 0;

        $myTodoCount = ConsumableRequestForm::query()
            ->where('user_id', $user->id)
            ->whereIn('status', [
                ConsumableRequestFormState::Assigned->value,
                ConsumableRequestFormState::Returned->value,
            ])
            ->count();

        return response()->json(
            Helper::formatStandardApiResponse('success', [
                'request_count' => $adminCount,
                'my_todo_count' => $myTodoCount,
                // total 保持为「审批侧待办」，供审批页/审批枢纽角标沿用，避免混入申请侧数量。
                'total' => $adminCount,
            ], null),
        );
    }

    /**
     * 我的申请列表。
     */
    public function index(Request $request): JsonResponse
    {
        $query = ConsumableRequestForm::query()
            ->with(['requestedCategory'])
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
                (new ConsumableRequestFormsTransformer)->transformForms($rows, $total),
                null,
            ),
        );
    }

    /**
     * 表单下拉数据：耗材分类（consumables.category_id）+ 耗材条目（consumables.name）。
     */
    public function formOptions(): JsonResponse
    {
        $categories = Category::query()
            ->where('category_type', 'consumable')
            ->orderBy('name')
            ->limit(500)
            ->get(['id', 'name']);

        $consumables = Consumable::query()->orderBy('name')->limit(1000)->get(['id', 'name', 'category_id']);

        return response()->json(
            Helper::formatStandardApiResponse('success', [
                'categories' => $categories->map(fn ($category): array => [
                    'id' => (int) $category->id,
                    'name' => (string) $category->name,
                ])->all(),
                'consumables' => $consumables->map(fn ($consumable): array => [
                    'id' => (int) $consumable->id,
                    'name' => (string) $consumable->name,
                    'category_id' => $consumable->category_id !== null ? (int) $consumable->category_id : null,
                ])->all(),
            ], null),
        );
    }

    /**
     * 创建草稿。
     */
    public function store(Request $request): JsonResponse
    {
        $data = $this->validatedPayload($request);
        $user = auth()->user();

        $form = DB::transaction(fn (): ConsumableRequestForm => ConsumableRequestForm::create(array_merge($data, [
            'form_no' => $this->nextFormNumber(),
            'user_id' => $user->id,
            'company_id' => $user->company_id,
            'status' => ConsumableRequestFormState::Draft->value,
        ])));

        return response()->json(
            Helper::formatStandardApiResponse(
                'success',
                (new ConsumableRequestFormsTransformer)->transformFormDetail($form),
                null,
            ),
            201,
        );
    }

    public function show(ConsumableRequestForm $consumable_request_form): JsonResponse
    {
        $user = auth()->user();
        $isOwner = (int) $consumable_request_form->user_id === (int) $user->id;
        // 管理员（非申请人）需要打开审批详情，否则无法完成分配/终审。
        $isApprover = $user->can('create', Consumable::class)
            && Company::isCurrentUserHasAccess($consumable_request_form);

        if (! $isOwner && ! $isApprover) {
            return $this->forbidden();
        }

        $consumable_request_form->loadMissing(['reviewerSigner:id,first_name,last_name']);

        return response()->json(
            Helper::formatStandardApiResponse(
                'success',
                (new ConsumableRequestFormsTransformer)->transformFormDetail($consumable_request_form),
                null,
            ),
        );
    }

    /**
     * 修改草稿或被退回的申请单（仅本人、仅可编辑状态）。
     */
    public function update(Request $request, ConsumableRequestForm $consumable_request_form): JsonResponse
    {
        if ((int) $consumable_request_form->user_id !== (int) auth()->id()) {
            return $this->forbidden();
        }

        if (! $consumable_request_form->status->isEditableByApplicant()) {
            return $this->conflict('当前状态不可修改。');
        }

        $data = $this->validatedPayload($request);
        $consumable_request_form->update($data);

        return response()->json(
            Helper::formatStandardApiResponse(
                'success',
                (new ConsumableRequestFormsTransformer)->transformFormDetail($consumable_request_form->fresh()),
                null,
            ),
        );
    }

    /**
     * 提交申请单。
     */
    public function submit(ConsumableRequestForm $consumable_request_form): JsonResponse
    {
        if ((int) $consumable_request_form->user_id !== (int) auth()->id()) {
            return $this->forbidden();
        }

        try {
            SubmitConsumableRequestFormAction::run($consumable_request_form);
        } catch (InvalidAssetFormTransition $e) {
            return $this->conflict($e->getMessage());
        }

        return response()->json(
            Helper::formatStandardApiResponse(
                'success',
                (new ConsumableRequestFormsTransformer)->transformFormDetail($consumable_request_form->fresh()),
                null,
            ),
        );
    }

    /**
     * 申请人签字（上传电子签名）。
     */
    public function sign(Request $request, ConsumableRequestForm $consumable_request_form): JsonResponse
    {
        if ((int) $consumable_request_form->user_id !== (int) auth()->id()) {
            return $this->forbidden();
        }

        $request->validate([
            'signature_data' => ['required', 'string'],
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
            SignConsumableRequestFormAction::run(
                $consumable_request_form,
                (string) $signature,
            );
        } catch (InvalidAssetFormTransition $e) {
            return $this->conflict($e->getMessage());
        }

        return response()->json(
            Helper::formatStandardApiResponse(
                'success',
                (new ConsumableRequestFormsTransformer)->transformFormDetail($consumable_request_form->fresh()),
                null,
            ),
        );
    }

    /**
     * 管理员动作：view / assign / approve / return / reject。
     */
    public function review(Request $request, ConsumableRequestForm $consumable_request_form): JsonResponse
    {
        if (! auth()->user()->can('create', Consumable::class)) {
            return $this->forbidden();
        }

        if (! Company::isCurrentUserHasAccess($consumable_request_form)) {
            return $this->forbidden();
        }

        $action = (string) $request->input('action');
        $reviewer = auth()->user();

        try {
            switch ($action) {
                case 'view':
                    ViewConsumableRequestFormAction::run($consumable_request_form, $reviewer);
                    break;

                case 'assign':
                    $request->validate([
                        'assigned_consumable_id' => ['required', 'integer', 'exists:consumables,id'],
                        'assigned_quantity' => ['required', 'integer', 'min:1', 'max:9999'],
                        'extra_note' => ['nullable', 'string', 'max:2000'],
                    ]);
                    $consumable = Consumable::find((int) $request->input('assigned_consumable_id'));
                    if (! $consumable) {
                        return $this->unprocessable('耗材不存在。');
                    }
                    AssignConsumableRequestFormAction::run(
                        $consumable_request_form,
                        $consumable,
                        (int) $request->input('assigned_quantity'),
                        $request->input('extra_note'),
                        $reviewer,
                    );
                    break;

                case 'approve':
                    // App 端原生画板签字随 approve 提交；Web 端已扫码预存则传空，Action 校验已存在。
                    $sig = $request->input('reviewer_signature_data');
                    ApproveConsumableRequestFormAction::run(
                        $consumable_request_form,
                        $reviewer,
                        is_string($sig) ? $sig : null,
                    );
                    break;

                case 'return':
                    ReturnConsumableRequestFormAction::run($consumable_request_form, $reviewer, (string) $request->input('review_note'));
                    break;

                case 'reject':
                    RejectConsumableRequestFormAction::run($consumable_request_form, $reviewer, (string) $request->input('review_note'));
                    break;

                default:
                    return $this->unprocessable('未知操作。');
            }
        } catch (InvalidAssetFormTransition $e) {
            return $this->conflict($e->getMessage());
        } catch (InvalidArgumentException $e) {
            Log::warning('耗材申请单审批被拒绝', [
                'form_id' => $consumable_request_form->id,
                'form_no' => $consumable_request_form->form_no,
                'status' => $consumable_request_form->status->value,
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
                (new ConsumableRequestFormsTransformer)->transformFormDetail($consumable_request_form->fresh()),
                null,
            ),
        );
    }

    /**
     * 生成申请单编号：HCSQ + yyyymmdd + 3 位当日顺序号（含已软删记录，避免重号）。
     */
    private function nextFormNumber(): string
    {
        $prefix = 'HCSQ'.now()->format('Ymd');

        $latest = ConsumableRequestForm::withTrashed()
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
            'requested_category_id' => [
                'required',
                'integer',
                Rule::exists('categories', 'id')
                    ->where('category_type', 'consumable')
                    ->whereNull('deleted_at'),
            ],
            'requested_category_name' => ['nullable', 'string', 'max:191'],
            'requested_quantity' => ['required', 'integer', 'min:1', 'max:9999'],
            'recycle_quantity' => ['nullable', 'integer', 'min:0', 'max:9999'],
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
