<?php

namespace App\Http\Controllers\Assets;

use App\Actions\AssetStockInForm\SubmitAssetStockInFormAction;
use App\Enums\AssetStockInFormState;
use App\Helpers\Helper;
use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\AssetStockInForm;
use App\Models\AssetStockInFormItem;
use App\Models\Statuslabel;
use App\Services\AssetStockInCsvParser;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * 资产 → 资产入库（Web）。
 *
 * 所有资产新增都先落为入库申请单，审批通过后才生成资产：
 *   - 单个入库：填写单个资产信息提交
 *   - 批量导入：上传与资产列表字段一致的 CSV 批量提交
 * 审批入口在审批中心「资产入库」（见 ApprovalController::stockIns）。
 */
class StockInController extends Controller
{
    /**
     * 入库首页：入口按钮 + 我的入库申请列表。
     */
    public function index(Request $request): View
    {
        $this->authorize('view', Asset::class);

        $forms = AssetStockInForm::query()
            ->where('created_by', auth()->id())
            ->with('reviewer')
            ->orderByDesc('created_at')
            ->paginate(20)
            ->withQueryString();

        return view('assets.stockin.index', [
            'forms' => $forms,
            'canCreate' => auth()->user()->can('create', Asset::class),
        ]);
    }

    /**
     * 单个资产入库表单。
     *
     * 同时承接原「新增资产」入口（hardware/create），使资产新增全部走入库审批。
     */
    public function create(Request $request): View
    {
        $this->authorize('create', Asset::class);

        return view('assets.stockin.create', $this->formData(new Asset, null));
    }

    /**
     * 提交单个入库申请。
     */
    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', Asset::class);

        $data = $this->validateSingle($request);

        $form = DB::transaction(function () use ($data, $request): AssetStockInForm {
            $form = AssetStockInForm::create([
                'form_no' => $this->nextFormNumber(),
                'type' => AssetStockInForm::TYPE_SINGLE,
                'status' => AssetStockInFormState::Submitted,
                'company_id' => $data['company_id'] ?? auth()->user()->company_id,
                'created_by' => auth()->id(),
                'submitted_at' => now(),
                'item_count' => 1,
            ]);

            $form->items()->create($this->itemPayload($request, $data));

            return $form;
        });

        return redirect()
            ->route('assets.stockin.show', $form)
            ->with('success', '入库申请已提交，等待审批。单号：'.$form->form_no);
    }

    /**
     * 批量导入表单。
     */
    public function importForm(): View
    {
        $this->authorize('create', Asset::class);

        return view('assets.stockin.import');
    }

    /**
     * 上传 CSV 生成批量入库申请。
     */
    /**
     * 上传 CSV 并进入字段映射向导（复用系统导入页的映射交互）。
     */
    public function importPreview(Request $request, AssetStockInCsvParser $parser): View|RedirectResponse
    {
        $this->authorize('create', Asset::class);
        set_time_limit(300);

        $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:5120'],
            'note' => ['nullable', 'string', 'max:2000'],
        ], [
            'file.required' => '请选择要导入的 CSV 文件。',
            'file.mimes' => '仅支持 CSV 文件（Excel 请另存为 CSV UTF-8）。',
            'file.max' => '文件大小不能超过 5MB。',
        ]);

        // 暂存上传文件，映射确认后再解析，token 即文件名（UUID 防路径穿越）
        $token = (string) \Illuminate\Support\Str::uuid();
        $stored = $request->file('file')->storeAs('asset-stockin-import', $token.'.csv');

        if ($stored === false) {
            \Illuminate\Support\Facades\Log::warning('资产入库 CSV 暂存失败：storage/asset-stockin-import 不可写', [
                'user_id' => auth()->id(),
            ]);

            return back()->withInput()->with('error', '文件保存失败：服务器上传目录不可写，请联系管理员检查 storage 目录权限。');
        }

        try {
            $preview = $parser->preview(\Illuminate\Support\Facades\Storage::path('asset-stockin-import/'.$token.'.csv'));
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Storage::delete('asset-stockin-import/'.$token.'.csv');
            \Illuminate\Support\Facades\Log::warning('资产入库 CSV 读取失败：'.$e->getMessage(), [
                'user_id' => auth()->id(),
                'file' => $request->file('file')->getClientOriginalName(),
            ]);

            return back()->withInput()->with('error', $e->getMessage());
        }

        return view('assets.stockin.import-mapping', [
            'token' => $token,
            'fileName' => $request->file('file')->getClientOriginalName(),
            'headers' => $preview['headers'],
            'previewRows' => $preview['rows'],
            'mapping' => $preview['mapping'],
            'fieldOptions' => $this->importFieldOptions(),
            'note' => $request->input('note'),
        ]);
    }

    /**
     * 映射确认后生成批量入库申请。
     */
    public function importStore(Request $request, AssetStockInCsvParser $parser): View|RedirectResponse
    {
        $this->authorize('create', Asset::class);
        set_time_limit(300);

        $data = $request->validate([
            'token' => ['required', 'uuid'],
            'file_name' => ['required', 'string', 'max:255'],
            'mapping' => ['required', 'array'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);

        $relative = 'asset-stockin-import/'.$data['token'].'.csv';

        if (! \Illuminate\Support\Facades\Storage::exists($relative)) {
            return redirect()->route('assets.stockin.import')
                ->with('error', '上传文件已失效，请重新上传。');
        }

        $parsed = $parser->parseWithMapping(\Illuminate\Support\Facades\Storage::path($relative), $data['mapping']);

        if ($parsed['errors'] !== []) {
            $errors = array_slice($parsed['errors'], 0, 10, true);
            $text = implode('；', array_map(
                fn (int $line, string $message): string => $line > 0 ? "第{$line}行：{$message}" : $message,
                array_keys($errors),
                $errors,
            ));
            $preview = $parser->preview(\Illuminate\Support\Facades\Storage::path($relative));

            session()->flash('error', '导入校验未通过：'.$text);

            return view('assets.stockin.import-mapping', [
                'token' => $data['token'],
                'fileName' => $data['file_name'],
                'headers' => $preview['headers'],
                'previewRows' => $preview['rows'],
                'mapping' => $data['mapping'],
                'fieldOptions' => $this->importFieldOptions(),
                'note' => $data['note'] ?? null,
            ]);
        }

        $form = DB::transaction(function () use ($parsed, $data): AssetStockInForm {
            $form = AssetStockInForm::create([
                'form_no' => $this->nextFormNumber(),
                'type' => AssetStockInForm::TYPE_IMPORT,
                'status' => AssetStockInFormState::Submitted,
                'company_id' => auth()->user()->company_id,
                'created_by' => auth()->id(),
                'submitted_at' => now(),
                'note' => $data['note'] ?? null,
                'source_file_name' => '映射导入',
                'item_count' => count($parsed['rows']),
            ]);

            foreach ($parsed['rows'] as $row) {
                $form->items()->create($row);
            }

            return $form;
        });

        \Illuminate\Support\Facades\Storage::delete($relative);

        return redirect()
            ->route('assets.stockin.show', $form)
            ->with('success', sprintf('已导入 %d 条资产，入库申请已提交，等待审批。单号：%s', $form->item_count, $form->form_no));
    }

    /**
     * 映射向导的字段选项（与模板列一致）。
     *
     * @return array<string, string>
     */
    private function importFieldOptions(): array
    {
        return [
            '' => '— 忽略此列 —',
            'asset_tag' => '资产号（必填）',
            'serial' => '序列号（必填）',
            'category' => '设备类型（必填）',
            'model' => '型号（必填）',
            'status' => '状态（必填）',
            'assigned_user' => '领用人',
            'current_location' => '位置',
            'name' => '资产名称',
            'company' => '所属公司',
            'location' => '默认位置',
            'requestable' => '可申领（是/否）',
            'byod' => '自带设备（是/否）',
            'notes' => '备注',
            'order_number' => '采购订单号',
            'purchase_date' => '采购日期',
            'purchase_cost' => '采购成本',
            'supplier' => '供应商',
            'warranty_months' => '保修月数',
            'asset_eol_date' => '报废期限',
            'next_audit_date' => '下次盘点日期',
            'expected_checkin' => '预计归还日期',
        ];
    }

    /**
     * 下载 CSV 模板（含表头与一行示例）。
     */
    public function template(AssetStockInCsvParser $parser): StreamedResponse
    {
        $this->authorize('create', Asset::class);

        $headers = $parser->templateHeaders();
        // 示例行：列顺序与单个入库表单一致；设备类型/型号等需替换为系统内真实数据
        $sample = [
            '示例-0001',
            'SN-DEMO-0001',
            '示例设备类型',
            '示例型号',
            '可部署',
            '',
            '',
            '示例资产名称',
            '',
            '',
            '否',
            '否',
            '示例行，导入前请删除',
            'PO-DEMO-001',
            now()->format('Y-m-d'),
            '5999.00',
            '',
            '36',
            '',
            '',
            '',
        ];

        return response()->streamDownload(function () use ($headers, $sample): void {
            $handle = fopen('php://output', 'w');
            // UTF-8 BOM：保证 Excel 打开不乱码
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, $headers);
            fputcsv($handle, $sample);
            fclose($handle);
        }, 'asset-stock-in-template.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * 入库单详情（提交人与审批人共用）。
     */
    public function show(AssetStockInForm $asset_stock_in_form): View
    {
        $user = auth()->user();
        $isOwner = $asset_stock_in_form->isCreatedBy($user);
        $isApprover = $user->can('create', Asset::class);

        if (! $isOwner && ! $isApprover) {
            abort(403);
        }

        $asset_stock_in_form->load(['items.asset', 'creator', 'reviewer']);

        return view('assets.stockin.show', [
            'form' => $asset_stock_in_form,
            'isOwner' => $isOwner,
            'isApprover' => $isApprover && ! $isOwner,
        ]);
    }

    /**
     * 编辑（仅本人、单个入库、已退回状态）。
     */
    public function edit(AssetStockInForm $asset_stock_in_form): View
    {
        $this->authorize('create', Asset::class);

        abort_unless($asset_stock_in_form->isCreatedBy(auth()->user()), 403);
        abort_unless($asset_stock_in_form->status->isEditableByApplicant(), 403, '当前状态的入库单不可编辑。');
        abort_unless(! $asset_stock_in_form->isImport(), 403, '批量导入的入库单请重新上传文件。');

        $item = $asset_stock_in_form->items()->first();

        abort_if(! $item, 404);

        $draft = new Asset;
        $draft->asset_tag = $item->asset_tag;
        $draft->name = $item->name;
        $draft->model_id = $item->model_id;
        $draft->status_id = $item->status_id;
        $draft->serial = $item->serial;
        $draft->purchase_cost = $item->purchase_cost;
        $draft->purchase_date = $item->purchase_date?->format('Y-m-d');
        $draft->supplier_id = $item->supplier_id;
        $draft->rtd_location_id = $item->rtd_location_id;
        $draft->location_id = $item->location_id;
        $draft->order_number = $item->order_number;
        $draft->warranty_months = $item->warranty_months;
        $draft->asset_eol_date = $item->asset_eol_date?->format('Y-m-d');
        $draft->expected_checkin = $item->expected_checkin?->format('Y-m-d');
        $draft->next_audit_date = $item->next_audit_date?->format('Y-m-d');
        $draft->requestable = (int) $item->requestable;
        $draft->byod = (int) $item->byod;
        $draft->notes = $item->notes;
        $draft->image = $item->image;

        foreach ((array) ($item->custom_fields ?? []) as $field => $value) {
            $draft->setAttribute($field, $value);
        }

        return view('assets.stockin.create', $this->formData($draft, $asset_stock_in_form, $item));
    }

    /**
     * 保存修改并重新提交。
     */
    public function update(Request $request, AssetStockInForm $asset_stock_in_form): RedirectResponse
    {
        $this->authorize('create', Asset::class);

        abort_unless($asset_stock_in_form->isCreatedBy(auth()->user()), 403);
        abort_unless($asset_stock_in_form->status->isEditableByApplicant(), 403, '当前状态的入库单不可编辑。');
        abort_unless(! $asset_stock_in_form->isImport(), 403, '批量导入的入库单请重新上传文件。');

        $data = $this->validateSingle($request, $asset_stock_in_form->items()->first()?->id);

        DB::transaction(function () use ($asset_stock_in_form, $data, $request): void {
            $item = $asset_stock_in_form->items()->first();

            abort_if(! $item, 404);

            $payload = $this->itemPayload($request, $data);

            // 未重新上传图片时保留原暂存图片
            if (! $request->hasFile('image')) {
                $payload['image'] = $item->image;
            }

            $item->fill($payload);
            $item->error_message = null;
            $item->save();

            SubmitAssetStockInFormAction::run($asset_stock_in_form, auth()->user());
        });

        return redirect()
            ->route('assets.stockin.show', $asset_stock_in_form)
            ->with('success', '入库申请已重新提交，等待审批。');
    }

    /**
     * 退回后重新提交（仅状态流转，不改明细）。
     */
    public function submit(AssetStockInForm $asset_stock_in_form): RedirectResponse
    {
        $this->authorize('create', Asset::class);

        abort_unless($asset_stock_in_form->isCreatedBy(auth()->user()), 403);
        abort_unless($asset_stock_in_form->status->isEditableByApplicant(), 403, '当前状态的入库单不可重新提交。');

        SubmitAssetStockInFormAction::run($asset_stock_in_form, auth()->user());

        return redirect()
            ->route('assets.stockin.show', $asset_stock_in_form)
            ->with('success', '入库申请已重新提交，等待审批。');
    }

    /**
     * 单个入库表单校验。
     *
     * 资产号、序列号、设备类型、型号、状态为必填项；型号必须归属所选设备类型。
     * 其余字段（采购、位置、保修、图片、自定义字段等）均为可选。
     *
     * @return array<string, mixed>
     */
    private function validateSingle(Request $request, ?int $excludeItemId = null): array
    {
        $data = $request->validate([
            'asset_tag' => [
                'required', 'string', 'max:191',
                Rule::unique('assets', 'asset_tag')->whereNull('deleted_at'),
            ],
            'serial' => [
                'required', 'string', 'max:191',
                Rule::unique('assets', 'serial')->whereNull('deleted_at'),
            ],
            'category_id' => ['required', 'integer', 'exists:categories,id,deleted_at,NULL'],
            'model_id' => ['required', 'integer', 'exists:models,id,deleted_at,NULL'],
            'status_id' => ['required', 'integer', 'exists:status_labels,id'],
            'name' => ['nullable', 'string', 'max:191'],
            'company_id' => ['nullable', 'integer', 'exists:companies,id'],
            'location_id' => ['nullable', 'integer', 'exists:locations,id'],
            'rtd_location_id' => ['nullable', 'integer', 'exists:locations,id'],
            'requestable' => ['nullable', 'boolean'],
            'byod' => ['nullable', 'boolean'],
            'order_number' => ['nullable', 'string', 'max:191'],
            'purchase_date' => ['nullable', 'date_format:Y-m-d'],
            'purchase_cost' => ['nullable', 'numeric', 'min:0'],
            'asset_eol_date' => ['nullable', 'date_format:Y-m-d'],
            'warranty_months' => ['nullable', 'integer', 'min:0', 'max:999'],
            'expected_checkin' => ['nullable', 'date_format:Y-m-d'],
            'next_audit_date' => ['nullable', 'date_format:Y-m-d'],
            'supplier_id' => ['nullable', 'integer', 'exists:suppliers,id'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,gif,webp', 'max:4096'],
        ], [
            'asset_tag.required' => '请填写资产号。',
            'asset_tag.unique' => '该资产号已存在。',
            'serial.required' => '请填写序列号。',
            'serial.unique' => '该序列号已存在。',
            'category_id.required' => '请选择设备类型。',
            'model_id.required' => '请选择型号。',
            'status_id.required' => '请选择状态。',
            'image.image' => '上传的文件必须是图片。',
            'image.max' => '图片大小不能超过 4MB。',
        ]);

        $model = \App\Models\AssetModel::query()->find($data['model_id']);

        if ($model && (int) $model->category_id !== (int) $data['category_id']) {
            throw ValidationException::withMessages([
                'model_id' => '所选型号不属于该设备类型，请重新选择。',
            ]);
        }

        $pending = AssetStockInFormItem::query()
            ->where('asset_tag', $data['asset_tag'])
            ->when(! is_null($excludeItemId), fn ($query) => $query->whereKey('!=', $excludeItemId))
            ->whereHas('form', fn ($query) => $query->whereIn('status', [
                AssetStockInFormState::Submitted->value,
                AssetStockInFormState::Viewed->value,
                AssetStockInFormState::Returned->value,
            ]))
            ->exists();

        if ($pending) {
            throw ValidationException::withMessages([
                'asset_tag' => '该资产号已在待审批的入库申请中，请勿重复提交。',
            ]);
        }

        return $data;
    }

    /**
     * 单个入库明细落库字段（含名称快照、自定义字段与图片暂存路径）。
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function itemPayload(Request $request, array $data): array
    {
        $model = \App\Models\AssetModel::query()->find($data['model_id']);
        $status = Statuslabel::query()->find($data['status_id']);

        // 型号字段集的自定义字段，键名即 assets 表的 _snipeit_xxx 列
        $customFields = [];

        foreach ($request->all() as $key => $value) {
            if (is_string($key) && str_starts_with($key, '_snipeit_')) {
                $customFields[$key] = is_array($value) ? implode(',', $value) : $value;
            }
        }

        return [
            'row_number' => 1,
            'asset_tag' => $data['asset_tag'],
            'name' => $data['name'] ?? null,
            'model_id' => $data['model_id'],
            'model_name' => $model?->name,
            'category_id' => $data['category_id'],
            'category_name' => \App\Models\Category::query()->find($data['category_id'])?->name,
            'status_id' => $data['status_id'],
            'status_name' => $status?->name,
            'serial' => $data['serial'],
            'purchase_cost' => $data['purchase_cost'] ?? null,
            'purchase_date' => $data['purchase_date'] ?? null,
            'supplier_id' => $data['supplier_id'] ?? null,
            'supplier_name' => isset($data['supplier_id']) ? \App\Models\Supplier::query()->find($data['supplier_id'])?->name : null,
            'rtd_location_id' => $data['rtd_location_id'] ?? null,
            'location_name' => isset($data['rtd_location_id']) ? \App\Models\Location::query()->find($data['rtd_location_id'])?->name : null,
            'location_id' => $data['location_id'] ?? null,
            'current_location_name' => isset($data['location_id']) ? \App\Models\Location::query()->find($data['location_id'])?->name : null,
            'order_number' => $data['order_number'] ?? null,
            'warranty_months' => $data['warranty_months'] ?? null,
            'asset_eol_date' => $data['asset_eol_date'] ?? null,
            'expected_checkin' => $data['expected_checkin'] ?? null,
            'next_audit_date' => $data['next_audit_date'] ?? null,
            'requestable' => (int) ($data['requestable'] ?? 0),
            'byod' => (int) ($data['byod'] ?? 0),
            'image' => $request->hasFile('image') ? $request->file('image')->store('asset-stockin') : null,
            'custom_fields' => $customFields === [] ? null : $customFields,
            'notes' => $data['notes'] ?? null,
        ];
    }

    /**
     * 表单页共用数据。
     *
     * @return array<string, mixed>
     */
    private function formData(Asset $item, ?AssetStockInForm $form, ?AssetStockInFormItem $stockInItem = null): array
    {
        return [
            'item' => $item,
            'stockInForm' => $form,
            'stockInItem' => $stockInItem,
            'statuslabel_list' => Helper::statusLabelList(),
            'defaultStatusId' => Statuslabel::query()->where('deployable', 1)->orderBy('id')->value('id'),
            'categories' => \App\Models\Category::query()
                ->where('category_type', 'asset')
                ->orderBy('name')
                ->get(['id', 'name']),
            'models' => \App\Models\AssetModel::query()
                ->orderBy('name')
                ->get(['id', 'name', 'category_id']),
        ];
    }

    /**
     * 生成入库单号：ZCRK + Ymd + 3 位流水。
     */
    private function nextFormNumber(): string
    {
        $prefix = 'ZCRK'.now()->format('Ymd');

        $latest = AssetStockInForm::withTrashed()
            ->where('form_no', 'like', $prefix.'%')
            ->orderByDesc('form_no')
            ->value('form_no');

        $sequence = $latest ? ((int) substr((string) $latest, -3)) + 1 : 1;

        return $prefix.str_pad((string) $sequence, 3, '0', STR_PAD_LEFT);
    }
}
