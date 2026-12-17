<?php

namespace App\Http\Controllers\Guest;

use App\Actions\AssetRequestForm\SignAssetRequestFormAction;
use App\Actions\AssetRequestForm\SubmitAssetRequestFormAction;
use App\Actions\AssetReturnForm\SubmitAssetReturnFormAction;
use App\Actions\ConsumableRequestForm\SignConsumableRequestFormAction;
use App\Actions\ConsumableRequestForm\SubmitConsumableRequestFormAction;
use App\Enums\AssetRequestFormState;
use App\Enums\AssetReturnFormState;
use App\Enums\ConsumableRequestFormState;
use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\AssetModel;
use App\Models\AssetRequestForm;
use App\Models\AssetReturnForm;
use App\Models\Category;
use App\Models\CompanyableScope;
use App\Models\ConsumableRequestForm;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * 访客扫码表单（G-4 ~ G-7）。
 *
 * 入口由 guest.form 中间件校验二维码令牌；提交后把 form_token 返回给页面，
 * 页面凭它查询进度与签字，因此二维码作废也不影响在途单据。
 */
class GuestFormController extends Controller
{
    public function showRequestForm(Request $request): View
    {
        return view('guest.request-form', [
            'tokenKey' => (string) $request->query('k'),
            'categories' => $this->categories(),
            'models' => $this->models(),
        ]);
    }

    public function showReturnForm(Request $request): View
    {
        return view('guest.return-form', [
            'tokenKey' => (string) $request->query('k'),
        ]);
    }

    public function formOptions(): JsonResponse
    {
        return response()->json([
            'categories' => $this->categories(),
            'models' => $this->models(),
        ]);
    }

    /**
     * 按姓名或工号查询员工（扫码场景无登录态，显式去掉公司作用域）。
     */
    public function lookupUser(Request $request): JsonResponse
    {
        $keyword = trim((string) $request->input('keyword'));

        if ($keyword === '') {
            return response()->json(['rows' => [], 'message' => '请输入姓名或工号。'], 422);
        }

        $users = User::withoutGlobalScope(CompanyableScope::class)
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

        return response()->json(['rows' => $rows]);
    }

    /**
     * 指定员工名下已领用资产（退还表单用）。
     */
    public function userAssets(Request $request): JsonResponse
    {
        $userId = (int) $request->input('user_id');

        if ($userId <= 0) {
            return response()->json(['rows' => [], 'message' => '请先选择员工。'], 422);
        }

        $assets = Asset::withoutGlobalScope(CompanyableScope::class)
            ->with(['model'])
            ->where('assigned_type', User::class)
            ->where('assigned_to', $userId)
            ->orderBy('asset_tag')
            ->get();

        $rows = $assets->map(fn (Asset $asset): array => [
            'id' => (int) $asset->id,
            'asset_tag' => $asset->asset_tag,
            'serial' => $asset->serial,
            'model' => optional($asset->model)->name,
        ])->all();

        return response()->json(['rows' => $rows]);
    }

    /**
     * 提交资产领用申请（扫码人无需登录）。
     */
    public function submitRequest(Request $request): JsonResponse
    {
        $data = $this->validateRequestPayload($request);

        $token = $request->attributes->get('guest_form_token');
        $matched = $this->matchUser((string) $data['employee_number']);
        $submitter = $matched ?: $this->guestUser();

        $form = DB::transaction(function () use ($data, $token, $matched, $submitter, $request): AssetRequestForm {
            $form = AssetRequestForm::create(array_merge($data, [
                'form_no' => $this->nextFormNumber('ZCSQ', AssetRequestForm::class),
                'user_id' => $submitter->id,
                'company_id' => $matched?->company_id,
                'status' => AssetRequestFormState::Draft->value,
                'source' => 'qr',
                'token_batch' => $token?->id,
                'client_ip' => $request->ip(),
                'form_token' => Str::random(64),
                'created_by' => $submitter->id,
                'match_status' => $matched ? 'matched' : 'unmatched',
            ]));

            return SubmitAssetRequestFormAction::run($form);
        });

        return response()->json($this->submittedPayload($form, '申请'), 201);
    }

    /**
     * 查看前或退回后，申请人凭 form_token 修改资产申请。
     *
     * submitted 仅保存修改，不推进状态；returned 保存后重新提交到 submitted。
     */
    public function resubmitRequest(Request $request, int $id): JsonResponse
    {
        $form = $this->resolveRequestForm($request, $id);

        if ($form === null) {
            return response()->json(['message' => '单据不存在或访问凭证无效。'], 403);
        }

        if (! in_array($form->status, [AssetRequestFormState::Submitted, AssetRequestFormState::Returned], true)) {
            return response()->json(['message' => '当前状态不可修改，请刷新查看最新进度。'], 409);
        }

        $data = $this->validateRequestPayload($request);
        $wasReturned = $form->status === AssetRequestFormState::Returned;

        $form = DB::transaction(function () use ($form, $data, $wasReturned): AssetRequestForm {
            $form->fill($data);
            $form->save();

            return $wasReturned ? SubmitAssetRequestFormAction::run($form) : $form;
        });

        return response()->json(array_merge(
            $this->submittedPayload($form, '申请'),
            ['message' => $wasReturned ? '申请已重新提交。' : '申请已保存，审批员查看后将不可修改。'],
        ));
    }

    /**
     * 提交资产退还申请（扫码人当场签字）。
     */
    public function submitReturn(Request $request): JsonResponse
    {
        $data = $request->validate([
            'department' => ['required', 'string', 'max:191'],
            'applicant_name' => ['required', 'string', 'max:191'],
            'employee_number' => ['required', 'string', 'max:191'],
            'phone' => ['required', 'string', 'digits:11'],
            'office_location' => ['required', 'string', 'max:191'],
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'asset_id' => ['required', 'integer', 'exists:assets,id'],
            'signature_data' => ['required', 'string'],
            'extra_note' => ['nullable', 'string', 'max:2000'],
        ]);

        $signature = $this->normalizeSignature((string) $data['signature_data']);

        if ($signature === null) {
            return response()->json(['message' => '签名数据无效，请重新签字。'], 422);
        }

        $asset = Asset::withoutGlobalScope(CompanyableScope::class)->find($data['asset_id']);

        if (! $asset || (int) $asset->assigned_to !== (int) $data['user_id'] || $asset->assigned_type !== User::class) {
            return response()->json(['message' => '该资产不在所选员工名下，请重新选择。'], 422);
        }

        $token = $request->attributes->get('guest_form_token');
        $applicant = User::withoutGlobalScope(CompanyableScope::class)->find($data['user_id']);

        if (! $applicant) {
            return response()->json(['message' => '未找到申请人，请重新查询。'], 422);
        }

        $form = DB::transaction(function () use ($data, $token, $applicant, $asset, $signature, $request): AssetReturnForm {
            $form = AssetReturnForm::create([
                'form_no' => $this->nextFormNumber('ZCTH', AssetReturnForm::class),
                'user_id' => $applicant->id,
                'created_by' => $applicant->id,
                'company_id' => $applicant->company_id,
                'department' => $data['department'],
                'applicant_name' => $data['applicant_name'],
                'employee_number' => $data['employee_number'],
                'phone' => $data['phone'],
                'office_location' => $data['office_location'],
                'asset_id' => $asset->id,
                'device_model' => optional($asset->model)->name,
                'asset_tag' => $asset->asset_tag,
                'serial' => $asset->serial,
                'signature_data' => $signature,
                'signed_at' => now(),
                'extra_note' => $data['extra_note'] ?? null,
                'status' => AssetReturnFormState::Draft->value,
                'source' => 'qr',
                'token_batch' => $token?->id,
                'client_ip' => $request->ip(),
                'form_token' => Str::random(64),
            ]);

            return SubmitAssetReturnFormAction::run($form);
        });

        return response()->json($this->submittedPayload($form, '退还'), 201);
    }

    /**
     * 访客耗材申请表单页（结构与资产申请页一致，字段选项按 App 耗材表单）。
     */
    public function showConsumableRequestForm(Request $request): View
    {
        return view('guest.consumable-request-form', [
            'tokenKey' => (string) $request->query('k'),
            'categories' => $this->consumableCategories(),
        ]);
    }

    /**
     * 提交耗材申请（扫码人无需登录）。
     *
     * 字段与 App 耗材申请表单一致：申请人 5 项信息 + 申请耗材类型 + 申请数量 + 回收数量；
     * 耗材型号/分配数量/补充说明由管理员在审批端填写，本页只读展示。
     */
    public function submitConsumableRequest(Request $request): JsonResponse
    {
        $data = $this->validateConsumablePayload($request);

        $token = $request->attributes->get('guest_form_token');
        $matched = $this->matchUser((string) $data['employee_number']);
        $submitter = $matched ?: $this->guestUser();

        $form = DB::transaction(function () use ($data, $token, $matched, $submitter, $request): ConsumableRequestForm {
            $form = ConsumableRequestForm::create(array_merge($data, [
                'form_no' => $this->nextFormNumber('HCSQ', ConsumableRequestForm::class),
                'user_id' => $submitter->id,
                'company_id' => $matched?->company_id,
                'status' => ConsumableRequestFormState::Draft->value,
                'recycle_quantity' => (int) ($data['recycle_quantity'] ?? 0),
                'source' => 'qr',
                'token_batch' => $token?->id,
                'client_ip' => $request->ip(),
                'form_token' => Str::random(64),
                'created_by' => $submitter->id,
                'match_status' => $matched ? 'matched' : 'unmatched',
            ]));

            return SubmitConsumableRequestFormAction::run($form);
        });

        return response()->json($this->submittedPayload($form, '耗材申请'), 201);
    }

    /**
     * 查看前或退回后，申请人凭 form_token 修改耗材申请。
     *
     * submitted 仅保存修改，不推进状态；returned 保存后重新提交到 submitted。
     */
    public function resubmitConsumableRequest(Request $request, int $id): JsonResponse
    {
        $form = $this->resolveConsumableForm($request, $id);

        if ($form === null) {
            return response()->json(['message' => '单据不存在或访问凭证无效。'], 403);
        }

        if (! in_array($form->status, [ConsumableRequestFormState::Submitted, ConsumableRequestFormState::Returned], true)) {
            return response()->json(['message' => '当前状态不可修改，请刷新查看最新进度。'], 409);
        }

        $data = $this->validateConsumablePayload($request);
        $wasReturned = $form->status === ConsumableRequestFormState::Returned;

        $form = DB::transaction(function () use ($form, $data, $wasReturned): ConsumableRequestForm {
            $form->fill([
                'department' => $data['department'],
                'applicant_name' => $data['applicant_name'],
                'employee_number' => $data['employee_number'],
                'phone' => $data['phone'],
                'office_location' => $data['office_location'],
                'requested_category_id' => $data['requested_category_id'],
                'requested_category_name' => $data['requested_category_name'] ?? null,
                'requested_quantity' => $data['requested_quantity'],
                'recycle_quantity' => (int) ($data['recycle_quantity'] ?? 0),
            ]);
            $form->save();

            return $wasReturned ? SubmitConsumableRequestFormAction::run($form) : $form;
        });

        return response()->json(array_merge(
            $this->submittedPayload($form, '耗材申请'),
            ['message' => $wasReturned ? '申请已重新提交。' : '申请已保存，审批员查看后将不可修改。'],
        ));
    }

    /**
     * 耗材申请进度查询（凭 form_token）。
     */
    public function consumableRequestStatus(Request $request, int $id): JsonResponse
    {
        $form = $this->resolveConsumableForm($request, $id);

        if ($form === null) {
            return response()->json(['message' => '单据不存在或访问凭证无效。'], 403);
        }

        return response()->json([
            'kind' => 'consumable_request',
            'form_no' => $form->form_no,
            'status' => $form->status->value,
            'status_label' => $form->status->label(),
            'applicant' => [
                'department' => $form->department,
                'applicant_name' => $form->applicant_name,
                'employee_number' => $form->employee_number,
                'phone' => $form->phone,
                'office_location' => $form->office_location,
                'requested_category_id' => $form->requested_category_id,
                'requested_category_name' => $form->requested_category_name
                    ?: optional($form->requestedCategory)->name,
                'requested_quantity' => (int) $form->requested_quantity,
                'recycle_quantity' => (int) $form->recycle_quantity,
            ],
            'extra_note' => $form->extra_note,
            'review_note' => $form->review_note,
            'assigned' => $form->assigned_consumable_id ? [
                'consumable_name' => $form->assigned_consumable_name,
                'quantity' => (int) $form->assigned_quantity,
            ] : null,
            'can_sign' => $form->status === ConsumableRequestFormState::Assigned,
            'signature_data' => $form->signature_data,
            'signed_at' => optional($form->signed_at)->format('Y-m-d H:i'),
            'created_at' => optional($form->created_at)->format('Y-m-d H:i'),
            'updated_at' => optional($form->updated_at)->format('Y-m-d H:i:s'),
        ]);
    }

    /**
     * 管理员分配耗材后，申请人凭 form_token 补齐签字。
     */
    public function signConsumableRequest(Request $request, int $id): JsonResponse
    {
        $form = $this->resolveConsumableForm($request, $id);

        if ($form === null) {
            return response()->json(['message' => '单据不存在或访问凭证无效。'], 403);
        }

        if ($form->status !== ConsumableRequestFormState::Assigned) {
            return response()->json(['message' => '当前状态不可签字，请先刷新查看最新进度。'], 409);
        }

        $signature = $this->normalizeSignature((string) $request->input('signature_data'));

        if ($signature === null) {
            return response()->json(['message' => '签名数据无效，请重新签字。'], 422);
        }

        SignConsumableRequestFormAction::run($form, $signature);

        return response()->json(['message' => '签字成功，请等待终审。']);
    }

    /**
     * 清除已保存的签名（仅待签字状态），便于申请人重新签字。
     */
    public function clearConsumableSignature(Request $request, int $id): JsonResponse
    {
        $form = $this->resolveConsumableForm($request, $id);

        if ($form === null) {
            return response()->json(['message' => '单据不存在或访问凭证无效。'], 403);
        }

        if ($form->status !== ConsumableRequestFormState::Assigned) {
            return response()->json(['message' => '当前状态不可清除签名。'], 409);
        }

        $form->signature_data = null;
        $form->signed_at = null;
        $form->save();

        return response()->json(['message' => '签名已清除，请重新签字。']);
    }

    /**
     * 凭「单号 + 工号」找回耗材申请单（换手机或清缓存后仍能签字）。
     */
    public function findConsumableRecord(Request $request): JsonResponse
    {
        $formNo = trim((string) $request->input('form_no'));
        $employeeNumber = trim((string) $request->input('employee_number'));

        if ($formNo === '' && $employeeNumber === '') {
            return response()->json(['message' => '请填写工号（单号可选）。'], 422);
        }

        if ($formNo !== '') {
            $form = ConsumableRequestForm::withoutGlobalScope(CompanyableScope::class)
                ->where('form_no', $formNo)
                ->where('employee_number', $employeeNumber)
                ->first();

            if (! $form) {
                return response()->json(['message' => '未找到匹配的耗材申请单，请核对单号与工号。'], 404);
            }

            return response()->json($this->consumableRecordPayload($form));
        }

        $rows = ConsumableRequestForm::withoutGlobalScope(CompanyableScope::class)
            ->where('employee_number', $employeeNumber)
            ->orderByDesc('id')
            ->limit(10)
            ->get()
            ->map(fn (ConsumableRequestForm $item): array => $this->consumableRecordPayload($item))
            ->all();

        return response()->json(['rows' => $rows]);
    }

    /**
     * 进度查询（凭 form_token）。
     */
    public function requestStatus(Request $request, int $id): JsonResponse
    {
        $form = $this->resolveRequestForm($request, $id);

        if ($form === null) {
            return response()->json(['message' => '单据不存在或访问凭证无效。'], 403);
        }

        return response()->json([
            'kind' => 'request',
            'form_no' => $form->form_no,
            'status' => $form->status->value,
            'status_label' => $form->status->label(),
            'applicant' => [
                'department' => $form->department,
                'applicant_name' => $form->applicant_name,
                'employee_number' => $form->employee_number,
                'phone' => $form->phone,
                'office_location' => $form->office_location,
                'requested_category_id' => $form->requested_category_id,
            ],
            'extra_note' => $form->extra_note,
            'review_note' => $form->review_note,
            'assigned' => $form->assigned_asset_id ? [
                'model' => $form->assigned_model_id ? optional(AssetModel::find($form->assigned_model_id))->name : null,
                'asset_tag' => $form->assigned_asset_tag,
                'serial' => $form->assigned_serial,
            ] : null,
            'can_sign' => $form->status === AssetRequestFormState::Assigned,
            'signature_data' => $form->signature_data,
            'signed_at' => optional($form->signed_at)->format('Y-m-d H:i'),
            'created_at' => optional($form->created_at)->format('Y-m-d H:i'),
            'updated_at' => optional($form->updated_at)->format('Y-m-d H:i:s'),
        ]);
    }

    public function returnStatus(Request $request, int $id): JsonResponse
    {
        $form = $this->resolveReturnForm($request, $id);

        if ($form === null) {
            return response()->json(['message' => '单据不存在或访问凭证无效。'], 403);
        }

        return response()->json([
            'kind' => 'return',
            'form_no' => $form->form_no,
            'status' => $form->status->value,
            'status_label' => $form->status->label(),
            'applicant' => [
                'department' => $form->department,
                'applicant_name' => $form->applicant_name,
                'employee_number' => $form->employee_number,
                'phone' => $form->phone,
                'office_location' => $form->office_location,
            ],
            'extra_note' => $form->extra_note,
            'review_note' => $form->review_note,
            'assigned' => [
                'model' => $form->device_model,
                'asset_tag' => $form->asset_tag,
                'serial' => $form->serial,
            ],
            'can_sign' => false,
            'signature_data' => $form->signature_data,
            'signed_at' => optional($form->signed_at)->format('Y-m-d H:i'),
            'created_at' => optional($form->created_at)->format('Y-m-d H:i'),
        ]);
    }

    /**
     * 管理员分配后，申请人凭 form_token 补齐签字。
     */
    public function signRequest(Request $request, int $id): JsonResponse
    {
        $form = $this->resolveRequestForm($request, $id);

        if ($form === null) {
            return response()->json(['message' => '单据不存在或访问凭证无效。'], 403);
        }

        if ($form->status !== AssetRequestFormState::Assigned) {
            return response()->json(['message' => '当前状态不可签字，请先刷新查看最新进度。'], 409);
        }

        $signature = $this->normalizeSignature((string) $request->input('signature_data'));

        if ($signature === null) {
            return response()->json(['message' => '签名数据无效，请重新签字。'], 422);
        }

        SignAssetRequestFormAction::run($form, $signature, $request->input('extra_note'));

        return response()->json(['message' => '签字成功，请等待终审。']);
    }

    /**
     * 清除已保存的资产申请签名（仅待签字状态），便于申请人重新签字。
     */
    public function clearRequestSignature(Request $request, int $id): JsonResponse
    {
        $form = $this->resolveRequestForm($request, $id);

        if ($form === null) {
            return response()->json(['message' => '单据不存在或访问凭证无效。'], 403);
        }

        if ($form->status !== AssetRequestFormState::Assigned) {
            return response()->json(['message' => '当前状态不可清除签名。'], 409);
        }

        $form->signature_data = null;
        $form->signed_at = null;
        $form->save();

        return response()->json(['message' => '签名已清除，请重新签字。']);
    }

    /**
     * 凭「单号 + 工号」找回单据（换手机或清缓存后仍能签字）。
     */
    public function findRecord(Request $request): JsonResponse
    {
        $formNo = trim((string) $request->input('form_no'));
        $employeeNumber = trim((string) $request->input('employee_number'));

        if ($formNo === '' && $employeeNumber === '') {
            return response()->json(['message' => '请填写工号（单号可选）。'], 422);
        }

        if ($formNo === '') {
            $forms = AssetRequestForm::withoutGlobalScope(CompanyableScope::class)
                ->where('employee_number', $employeeNumber)
                ->orderByDesc('id')
                ->limit(10)
                ->get()
                ->map(fn (AssetRequestForm $item): array => [
                    'kind' => 'request',
                    'form_id' => (int) $item->id,
                    'form_no' => $item->form_no,
                    'form_token' => $item->form_token,
                    'status_label' => $item->status->label(),
                    'created_at' => optional($item->created_at)->format('Y-m-d H:i'),
                ]);

            $returns = AssetReturnForm::withoutGlobalScope(CompanyableScope::class)
                ->where('employee_number', $employeeNumber)
                ->orderByDesc('id')
                ->limit(10)
                ->get()
                ->map(fn (AssetReturnForm $item): array => [
                    'kind' => 'return',
                    'form_id' => (int) $item->id,
                    'form_no' => $item->form_no,
                    'form_token' => $item->form_token,
                    'status_label' => $item->status->label(),
                    'created_at' => optional($item->created_at)->format('Y-m-d H:i'),
                ]);

            return response()->json(['rows' => $forms->concat($returns)->values()]);
        }

        $form = AssetRequestForm::withoutGlobalScope(CompanyableScope::class)
            ->where('form_no', $formNo)
            ->where('employee_number', $employeeNumber)
            ->first();

        if ($form) {
            return response()->json([
                'kind' => 'request',
                'form_id' => (int) $form->id,
                'form_no' => $form->form_no,
                'form_token' => $form->form_token,
                'status_label' => $form->status->label(),
            ]);
        }

        $returnForm = AssetReturnForm::withoutGlobalScope(CompanyableScope::class)
            ->where('form_no', $formNo)
            ->where('employee_number', $employeeNumber)
            ->first();

        if ($returnForm) {
            return response()->json([
                'kind' => 'return',
                'form_id' => (int) $returnForm->id,
                'form_no' => $returnForm->form_no,
                'form_token' => $returnForm->form_token,
                'status_label' => $returnForm->status->label(),
            ]);
        }

        return response()->json(['message' => '未找到匹配的单据，请核对单号与工号。'], 404);
    }

    /**
     * @return array{categories: array<int, array{id: int, name: string}>, models: array<int, array{id: int, name: string, category_id: int|null}>}
     */
    private function categories(): array
    {
        return Category::query()
            ->where('category_type', 'asset')
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (Category $category): array => ['id' => (int) $category->id, 'name' => (string) $category->name])
            ->all();
    }

    /**
     * @return array<int, array{id: int, name: string, category_id: int|null}>
     */
    private function models(): array
    {
        return AssetModel::query()
            ->orderBy('name')
            ->get(['id', 'name', 'category_id'])
            ->map(fn (AssetModel $model): array => [
                'id' => (int) $model->id,
                'name' => (string) $model->name,
                'category_id' => $model->category_id ? (int) $model->category_id : null,
            ])
            ->all();
    }

    private function matchUser(string $employeeNumber): ?User
    {
        $employeeNumber = trim($employeeNumber);

        if ($employeeNumber === '') {
            return null;
        }

        return User::withoutGlobalScope(CompanyableScope::class)
            ->where('employee_num', $employeeNumber)
            ->orWhere('username', $employeeNumber)
            ->first();
    }

    private function guestUser(): User
    {
        $username = (string) config('arf.guest_username', 'guest');

        $user = User::withoutGlobalScope(CompanyableScope::class)->where('username', $username)->first();

        if (! $user) {
            $user = new User;
            $user->username = $username;
            $user->first_name = '访客';
            $user->last_name = '申请';
            $user->email = $username.'@'.config('arf.guest_email_domain', 'arf.local');
            $user->password = bcrypt(Str::random(32));
            $user->activated = 0;
            $user->show_in_list = 0;
            $user->save();
        }

        return $user;
    }

    private function nextFormNumber(string $prefix, string $modelClass): string
    {
        $fullPrefix = $prefix.now()->format('Ymd');

        $latest = $modelClass::withTrashed()
            ->where('form_no', 'like', $fullPrefix.'%')
            ->lockForUpdate()
            ->orderByDesc('form_no')
            ->value('form_no');

        $sequence = $latest ? ((int) substr((string) $latest, -3)) + 1 : 1;

        return $fullPrefix.str_pad((string) $sequence, 3, '0', STR_PAD_LEFT);
    }

    /**
     * @return array<string, mixed>
     */
    private function submittedPayload(AssetRequestForm|AssetReturnForm|ConsumableRequestForm $form, string $label): array
    {
        return [
            'message' => $label.'单已提交，请保存单号以便查询进度。',
            'form_id' => (int) $form->id,
            'form_no' => $form->form_no,
            'form_token' => $form->form_token,
            'status_label' => $form->status->label(),
        ];
    }

    private function resolveRequestForm(Request $request, int $id): ?AssetRequestForm
    {
        $form = AssetRequestForm::withoutGlobalScope(CompanyableScope::class)->find($id);

        if (! $form || ! $form->form_token || ! hash_equals((string) $form->form_token, (string) $request->query('t'))) {
            return null;
        }

        return $form;
    }

    private function resolveReturnForm(Request $request, int $id): ?AssetReturnForm
    {
        $form = AssetReturnForm::withoutGlobalScope(CompanyableScope::class)->find($id);

        if (! $form || ! $form->form_token || ! hash_equals((string) $form->form_token, (string) $request->query('t'))) {
            return null;
        }

        return $form;
    }

    /**
     * 资产申请表单校验（提交与查看前/退回后修改共用）。
     *
     * @return array<string, mixed>
     */
    private function validateRequestPayload(Request $request): array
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

    /**
     * 耗材申请表单校验（提交与退回后重新提交共用）。
     *
     * @return array<string, mixed>
     */
    private function validateConsumablePayload(Request $request): array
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

    /**
     * 耗材分类（consumables.category_id 对应 categories.category_type='consumable'）。
     *
     * @return array<int, array{id: int, name: string}>
     */
    private function consumableCategories(): array
    {
        return Category::query()
            ->where('category_type', 'consumable')
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (Category $category): array => ['id' => (int) $category->id, 'name' => (string) $category->name])
            ->all();
    }

    /**
     * @return array{kind: string, form_id: int, form_no: string, form_token: string|null, status_label: string, created_at: string}
     */
    private function consumableRecordPayload(ConsumableRequestForm $form): array
    {
        return [
            'kind' => 'consumable_request',
            'form_id' => (int) $form->id,
            'form_no' => $form->form_no,
            'form_token' => $form->form_token,
            'status_label' => $form->status->label(),
            'created_at' => optional($form->created_at)->format('Y-m-d H:i'),
        ];
    }

    private function resolveConsumableForm(Request $request, int $id): ?ConsumableRequestForm
    {
        $form = ConsumableRequestForm::withoutGlobalScope(CompanyableScope::class)->find($id);

        if (! $form || ! $form->form_token || ! hash_equals((string) $form->form_token, (string) $request->query('t'))) {
            return null;
        }

        return $form;
    }

    /**
     * 去掉 data URL 前缀并校验大小（≤200KB）。
     */
    private function normalizeSignature(string $raw): ?string
    {
        $data = preg_replace('#^data:image/(png|jpeg);base64,#', '', $raw) ?? '';

        if ($data === '' || strlen($data) > 270000) {
            return null;
        }

        return $data;
    }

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
}
