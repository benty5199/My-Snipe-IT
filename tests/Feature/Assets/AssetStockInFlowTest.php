<?php

namespace Tests\Feature\Assets;

use App\Models\Asset;
use App\Models\AssetModel;
use App\Models\AssetStockInForm;
use App\Models\Statuslabel;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/**
 * 资产入库全流程：单个入库 / CSV 批量导入 → 审批 → 生成资产。
 */
class AssetStockInFlowTest extends TestCase
{
    private function makeStatusLabel(string $name = '可部署'): Statuslabel
    {
        return Statuslabel::factory()->create([
            'name' => $name.'-'.uniqid(),
            'deployable' => 1,
            'pending' => 0,
            'archived' => 0,
        ]);
    }

    private function makeModel(string $name = '测试型号'): AssetModel
    {
        return AssetModel::factory()->create(['name' => $name.'-'.uniqid()]);
    }

    private function submitSingle(User $user, AssetModel $model, Statuslabel $status, string $tag): AssetStockInForm
    {
        $result = $this->actingAs($user)->post(route('assets.stockin.store'), [
            'asset_tag' => $tag,
            'name' => '入库测试资产',
            'category_id' => $model->category_id,
            'model_id' => $model->id,
            'status_id' => $status->id,
            'serial' => 'SN-'.$tag,
            'purchase_date' => '2026-01-15',
            'purchase_cost' => '1234.50',
            'notes' => '入库备注',
        ]);

        $result->assertSessionHasNoErrors();
        $result->assertRedirect();

        return AssetStockInForm::query()->latest('id')->firstOrFail();
    }

    private function csvUpload(string $content): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'stockin');
        file_put_contents($path, $content);

        return new UploadedFile($path, 'assets.csv', 'text/csv', null, true);
    }

    /**
     * 走完整的「上传 → 映射 → 确认」导入流程。
     * 不传 mapping 时使用上传后自动识别的映射建议。
     */
    private function uploadAndImport(string $csv, ?array $mapping = null): \Illuminate\Testing\TestResponse
    {
        $user = User::factory()->superuser()->create();

        $preview = $this->actingAs($user)
            ->post(route('assets.stockin.import.preview'), ['file' => $this->csvUpload($csv)]);

        $preview->assertOk();

        return $this->actingAs($user)
            ->post(route('assets.stockin.import.store'), [
                'token' => $preview->viewData('token'),
                'file_name' => $preview->viewData('fileName'),
                'mapping' => $mapping ?? $preview->viewData('mapping'),
            ]);
    }

    public function test_stock_in_create_page_requires_permission(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('assets.stockin.create'))
            ->assertForbidden();
    }

    public function test_asset_create_page_renders_single_stock_in_form(): void
    {
        $this->actingAs(User::factory()->superuser()->create())
            ->get(route('hardware.create'))
            ->assertOk()
            ->assertSee('单个资产入库');
    }

    public function test_single_submission_creates_pending_form_without_asset(): void
    {
        $model = $this->makeModel();
        $status = $this->makeStatusLabel();
        $user = User::factory()->superuser()->create();

        $form = $this->submitSingle($user, $model, $status, 'TAG-PENDING');

        $this->assertSame('single', $form->type);
        $this->assertSame('submitted', $form->status->value);
        $this->assertSame(1, $form->item_count);
        $this->assertSame(1, $form->items()->count());
        $this->assertDatabaseMissing('assets', ['asset_tag' => 'TAG-PENDING']);
    }

    public function test_approving_generates_asset_and_create_log(): void
    {
        $model = $this->makeModel();
        $status = $this->makeStatusLabel();
        $form = $this->submitSingle(User::factory()->superuser()->create(), $model, $status, 'TAG-APPROVE');

        $this->actingAs(User::factory()->superuser()->create())
            ->post(route('approvals.asset-stockins.action', [$form, 'approve']))
            ->assertRedirect();

        $form->refresh();

        $this->assertNull(session('error'), 'approve error: '.session('error'));
        $this->assertSame('approved', $form->status->value);
        $this->assertSame(1, $form->created_asset_count);

        $asset = Asset::query()->where('asset_tag', 'TAG-APPROVE')->first();

        $this->assertNotNull($asset);
        $this->assertSame($model->id, $asset->model_id);
        $this->assertSame($status->id, $asset->status_id);
        $this->assertSame('SN-TAG-APPROVE', $asset->serial);
        $this->assertSame('2026-01-15', $asset->purchase_date?->format('Y-m-d'));

        $this->assertSame($asset->id, $form->items()->first()->asset_id);
        $this->assertDatabaseHas('action_logs', [
            'item_type' => Asset::class,
            'item_id' => $asset->id,
            'action_type' => 'create',
        ]);
    }

    public function test_creator_cannot_approve_own_submission(): void
    {
        $model = $this->makeModel();
        $status = $this->makeStatusLabel();
        $user = User::factory()->superuser()->create();
        $form = $this->submitSingle($user, $model, $status, 'TAG-SELF');

        $this->actingAs($user)
            ->post(route('approvals.asset-stockins.action', [$form, 'approve']))
            ->assertSessionHas('error');

        $this->assertSame('submitted', $form->fresh()->status->value);
        $this->assertDatabaseMissing('assets', ['asset_tag' => 'TAG-SELF']);
    }

    public function test_returned_form_can_be_edited_and_resubmitted(): void
    {
        $model = $this->makeModel();
        $status = $this->makeStatusLabel();
        $user = User::factory()->superuser()->create();
        $form = $this->submitSingle($user, $model, $status, 'TAG-RETURN');

        $this->actingAs(User::factory()->superuser()->create())
            ->post(route('approvals.asset-stockins.action', [$form, 'return']), ['review_note' => '缺少采购凭证'])
            ->assertRedirect();

        $this->assertSame('returned', $form->fresh()->status->value);

        $this->actingAs($user)
            ->get(route('assets.stockin.edit', $form))
            ->assertOk();

        $this->actingAs($user)
            ->put(route('assets.stockin.update', $form), [
                'asset_tag' => 'TAG-RETURN',
                'name' => '修改后的资产',
                'category_id' => $model->category_id,
                'model_id' => $model->id,
                'status_id' => $status->id,
                'serial' => 'SN-TAG-RETURN',
            ])
            ->assertRedirect();

        $form->refresh();

        $this->assertSame('submitted', $form->status->value);
        $this->assertSame('修改后的资产', $form->items()->first()->name);
    }

    public function test_rejected_form_does_not_generate_asset(): void
    {
        $model = $this->makeModel();
        $status = $this->makeStatusLabel();
        $form = $this->submitSingle(User::factory()->superuser()->create(), $model, $status, 'TAG-REJECT');

        $this->actingAs(User::factory()->superuser()->create())
            ->post(route('approvals.asset-stockins.action', [$form, 'reject']), ['review_note' => '不符合入库要求'])
            ->assertRedirect();

        $this->assertSame('rejected', $form->fresh()->status->value);
        $this->assertDatabaseMissing('assets', ['asset_tag' => 'TAG-REJECT']);
    }

    public function test_csv_import_creates_form_items(): void
    {
        $model = $this->makeModel('型号CSV');
        $status = $this->makeStatusLabel();
        $category = $model->category;

        $headers = [
            '资产号（必填）', '序列号（必填）', '设备类型（必填）', '型号（必填）', '状态（必填）',
            '领用人', '位置', '资产名称', '所属公司', '默认位置', '可申领', '自带设备', '备注',
            '采购订单号', '采购日期', '采购成本', '供应商', '保修月数', '报废期限', '下次盘点日期', '预计归还日期',
        ];

        // 第一行：必填 + 部分可选项
        $row1 = [
            'CSV-001', 'CSVSN1', $category->name, $model->name, $status->name,
            '', '', '笔记本电脑', '', '', '是', '否', '批量导入备注',
            'PO-001', '2026-02-01', '5000', '', '36', '', '', '',
        ];

        // 第二行：仅填必填项，其余可选项全部留空
        $row2 = array_merge(
            ['CSV-002', 'CSVSN2', $category->name, $model->name, $status->name],
            array_fill(0, 16, ''),
        );

        $csv = implode(',', $headers)."\n".implode(',', $row1)."\n".implode(',', $row2)."\n";

        $this->uploadAndImport($csv)->assertRedirect();

        $form = AssetStockInForm::query()->latest('id')->firstOrFail();

        $this->assertSame('import', $form->type);
        $this->assertSame(2, $form->item_count);

        $items = $form->items()->orderBy('row_number')->get();
        $this->assertSame('CSV-001', $items->first()->asset_tag);
        $this->assertNull($items->first()->error_message);
        $this->assertSame($category->id, $items->first()->category_id);
        $this->assertTrue($items->first()->requestable);
        $this->assertSame(36, $items->first()->warranty_months);

        // 可选项留空时不报错、字段为 null
        $this->assertNull($items->last()->error_message);
        $this->assertNull($items->last()->name);
        $this->assertNull($items->last()->purchase_date);
        $this->assertFalse($items->last()->requestable);
        $this->assertDatabaseMissing('assets', ['asset_tag' => 'CSV-001']);
    }

    public function test_csv_import_auto_creates_missing_category_model_and_assignee(): void
    {
        // 系统已有「已领用」状态标签，CSV 里写的是「已领用 已分配」
        $used = Statuslabel::create(['name' => '已领用', 'deployable' => 1, 'pending' => 0, 'archived' => 0]);

        $csv = "资产号（必填）,序列号（必填）,设备类型（必填）,型号（必填）,状态（必填）,领用人,位置\n";
        $csv .= "AUTO-001,AUTO-SN-1,笔记本,联想开天N80Z G2e,已领用 已分配,佳岚 李 (9900001),\n";

        $this->uploadAndImport($csv)->assertRedirect();

        $category = \App\Models\Category::query()->where('name', '笔记本')->first();
        $this->assertNotNull($category, '设备类型应被自动创建');

        $model = \App\Models\AssetModel::query()->where('name', '联想开天N80Z G2e')->first();
        $this->assertNotNull($model, '型号应被自动创建');
        $this->assertSame($category->id, $model->category_id);

        $assignee = User::query()->where('username', '9900001')->first();
        $this->assertNotNull($assignee, '领用人应被自动创建');
        $this->assertSame('9900001', $assignee->employee_num);
        $this->assertSame('佳岚', $assignee->first_name);
        $this->assertSame('李', $assignee->last_name);

        $item = AssetStockInForm::query()->latest('id')->firstOrFail()->items()->first();
        $this->assertNull($item->error_message);
        $this->assertSame($used->id, $item->status_id, '「已领用 已分配」应映射到「已领用」标签');
        $this->assertSame($assignee->id, $item->assigned_to);
        $this->assertSame($model->id, $item->model_id);
    }

    public function test_csv_import_requires_serial_and_status(): void
    {
        $model = $this->makeModel('型号必填校验');
        $status = $this->makeStatusLabel();

        $csv = "资产号（必填）,序列号（必填）,设备类型（必填）,型号（必填）,状态（必填）\n";
        $csv .= "CSV-NO-SERIAL,,{$model->category->name},{$model->name},\n";

        $this->uploadAndImport($csv)
            ->assertOk()
            ->assertViewIs('assets.stockin.import-mapping')
            ->assertSessionHas('error')
            ->assertSee('第2行')
            ->assertSee('序列号不能为空')
            ->assertSee('状态不能为空');

        $this->assertSame(0, AssetStockInForm::query()->count());
    }

    public function test_csv_import_rejects_model_of_other_category(): void
    {
        $model = $this->makeModel('型号归属校验');
        $status = $this->makeStatusLabel();
        $otherCategory = \App\Models\Category::factory()->create(['category_type' => 'asset']);

        $csv = "资产号（必填）,序列号（必填）,设备类型（必填）,型号（必填）,状态（必填）\n";
        $csv .= "CSV-MISMATCH,SN-MISMATCH,{$otherCategory->name},{$model->name},{$status->name}\n";

        $this->uploadAndImport($csv)
            ->assertSessionHas('error');

        $this->assertSame(0, AssetStockInForm::query()->count());
    }

    public function test_csv_import_with_assignee_and_location_checks_out_after_approval(): void
    {
        $model = $this->makeModel('型号签出');
        $status = $this->makeStatusLabel();
        $assignee = User::factory()->create(['username' => 'zhangsan']);
        $location = \App\Models\Location::factory()->create(['name' => '三楼库房']);

        $csv = "资产号（必填）,序列号（必填）,设备类型（必填）,型号（必填）,状态（必填）,领用人,位置\n";
        $csv .= "CSV-ASSIGN,SN-ASSIGN,{$model->category->name},{$model->name},{$status->name},zhangsan,三楼库房\n";

        $this->uploadAndImport($csv)->assertRedirect();

        $form = AssetStockInForm::query()->latest('id')->firstOrFail();
        $item = $form->items()->first();

        $this->assertSame($assignee->id, $item->assigned_to);
        $this->assertSame($location->id, $item->location_id);

        $this->actingAs(User::factory()->superuser()->create())
            ->post(route('approvals.asset-stockins.action', [$form, 'approve']))
            ->assertRedirect();

        $asset = Asset::query()->where('asset_tag', 'CSV-ASSIGN')->firstOrFail();

        $this->assertSame($assignee->id, $asset->assigned_to);
        $this->assertSame(User::class, $asset->assigned_type);
        $this->assertSame($location->id, $asset->location_id);
        $this->assertDatabaseHas('action_logs', [
            'item_type' => Asset::class,
            'item_id' => $asset->id,
            'action_type' => 'checkout',
            'target_id' => $assignee->id,
        ]);
    }

    public function test_csv_import_with_unknown_assignee_is_rejected(): void
    {
        $model = $this->makeModel('型号领用人校验');
        $status = $this->makeStatusLabel();

        $csv = "资产号（必填）,序列号（必填）,设备类型（必填）,型号（必填）,状态（必填）,领用人,位置\n";
        $csv .= "CSV-NO-USER,SN-NO-USER,{$model->category->name},{$model->name},{$status->name},不存在的用户,\n";

        $this->uploadAndImport($csv)
            ->assertSessionHas('error');

        $this->assertSame(0, AssetStockInForm::query()->count());
    }

    public function test_csv_import_supports_manual_field_mapping(): void
    {
        $model = $this->makeModel('型号手动映射');
        $status = $this->makeStatusLabel();

        // 自定义列名无法自动识别，通过手动映射指定对应字段
        $csv = "编号,SN,分类,设备,当前状态,备注说明\n";
        $csv .= "MAP-001,MAP-SN-1,{$model->category->name},{$model->name},{$status->name},手动映射导入\n";

        $this->uploadAndImport($csv, [
            0 => 'asset_tag',
            1 => 'serial',
            2 => 'category',
            3 => 'model',
            4 => 'status',
            5 => 'notes',
        ])->assertRedirect();

        $form = AssetStockInForm::query()->latest('id')->firstOrFail();
        $item = $form->items()->first();

        $this->assertSame('MAP-001', $item->asset_tag);
        $this->assertSame('手动映射导入', $item->notes);
        $this->assertNull($item->error_message);
    }

    public function test_csv_import_rejects_when_required_field_not_mapped(): void
    {
        $model = $this->makeModel('型号缺映射');
        $status = $this->makeStatusLabel();

        $csv = "编号,SN,分类,设备,当前状态\n";
        $csv .= "MAP-002,MAP-SN-2,{$model->category->name},{$model->name},{$status->name}\n";

        // 缺少 serial 映射，必须被拒绝
        $this->uploadAndImport($csv, [
            0 => 'asset_tag',
            2 => 'category',
            3 => 'model',
            4 => 'status',
        ])->assertSessionHas('error');

        $this->assertSame(0, AssetStockInForm::query()->count());
    }

    public function test_required_fields_are_enforced_on_single_submission(): void
    {
        $this->actingAs(User::factory()->superuser()->create())
            ->post(route('assets.stockin.store'), [
                'asset_tag' => '',
                'serial' => '',
                'category_id' => '',
                'model_id' => '',
                'status_id' => '',
            ])
            ->assertSessionHasErrors(['asset_tag', 'serial', 'category_id', 'model_id', 'status_id']);

        $this->assertSame(0, AssetStockInForm::query()->count());
    }

    public function test_model_must_belong_to_selected_category(): void
    {
        $model = $this->makeModel();
        $status = $this->makeStatusLabel();
        $otherCategory = \App\Models\Category::factory()->create(['category_type' => 'asset']);

        $this->actingAs(User::factory()->superuser()->create())
            ->post(route('assets.stockin.store'), [
                'asset_tag' => 'TAG-CAT-MISMATCH',
                'serial' => 'SN-CAT-MISMATCH',
                'category_id' => $otherCategory->id,
                'model_id' => $model->id,
                'status_id' => $status->id,
            ])
            ->assertSessionHasErrors(['model_id']);

        $this->assertSame(0, AssetStockInForm::query()->count());
    }
}
