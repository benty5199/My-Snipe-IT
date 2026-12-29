<?php

namespace Tests\Feature\Consumables\Ui;

use App\Enums\ConsumableRequestFormState;
use App\Models\Category;
use App\Models\Consumable;
use App\Models\ConsumableRequestForm;
use App\Models\User;
use Tests\TestCase;

/**
 * 耗材报表：页面渲染、统计口径（approved / 数量回退 / 含税成本 / 缺单价）、
 * 维度与月份窗口、权限过滤、非法参数兜底。
 */
class ConsumableReportTest extends TestCase
{
    /** @var array<string, Category> */
    private array $categories = [];

    private function privilegedUser(): User
    {
        // 具备 consumables.create：与耗材记录页一致的「看全量」口径。
        return User::factory()->createConsumables()->create();
    }

    private function category(string $name = '色带架'): Category
    {
        return $this->categories[$name] ??= Category::factory()->create([
            'name' => $name,
            'category_type' => 'consumable',
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function makeForm(User $applicant, array $overrides = []): ConsumableRequestForm
    {
        return ConsumableRequestForm::create(array_merge([
            'form_no' => 'RF-'.strtoupper(uniqid()),
            'user_id' => $applicant->id,
            'department' => '体系数字化',
            'applicant_name' => '测试申请人',
            'employee_number' => 'W'.random_int(100000, 999999),
            'phone' => '13800000000',
            'office_location' => '总部',
            'requested_category_id' => $this->category()->id,
            'requested_category_name' => '色带架',
            'requested_quantity' => 1,
            'status' => ConsumableRequestFormState::Approved->value,
        ], $overrides));
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private function fetchData(User $user, array $params = []): array
    {
        $response = $this->actingAs($user)->getJson(route('consumables.report.data', array_merge([
            'dimension' => 'category',
            'start' => '2026-01-01',
            'end' => '2026-12-31',
        ], $params)));

        $response->assertOk();

        return $response->json();
    }

    public function test_report_page_renders_with_table_and_chart_controls(): void
    {
        $this->actingAs($this->privilegedUser())
            ->get(route('consumables.report'))
            ->assertOk()
            ->assertSee('耗材报表')
            ->assertSee('每月领用总量')
            ->assertSee('起始月份')
            ->assertSee('统计维度')
            ->assertSee('图表')
            ->assertSee('耗材申请量占比')
            ->assertSee('耗材成本占比')
            ->assertSee('按月用量与总量趋势');
    }

    public function test_counts_only_approved_forms(): void
    {
        $user = $this->privilegedUser();

        $this->makeForm($user, [
            'form_no' => 'RF-APPROVED-001',
            'assigned_quantity' => 4,
            'requested_quantity' => 4,
        ]);

        $this->makeForm($user, [
            'form_no' => 'RF-SUBMITTED-002',
            'status' => ConsumableRequestFormState::Submitted->value,
            'assigned_quantity' => 9,
            'requested_quantity' => 9,
        ]);

        $data = $this->fetchData($user);

        $this->assertSame(4, (int) $data['totals']['total_qty'], '只有 approved 单据计入统计');
        $this->assertFalse((bool) $data['empty']);
    }

    public function test_quantity_prefers_assigned_and_falls_back_to_requested(): void
    {
        $user = $this->privilegedUser();

        $this->makeForm($user, [
            'form_no' => 'RF-QTY-001',
            'assigned_quantity' => 5,
            'requested_quantity' => 2,
        ]);

        $this->makeForm($user, [
            'form_no' => 'RF-QTY-002',
            'assigned_quantity' => null,
            'requested_quantity' => 3,
        ]);

        $data = $this->fetchData($user);

        $this->assertSame(8, (int) $data['totals']['total_qty'], '分配量优先，为空回退申请量');
    }

    public function test_cost_supports_exclusive_and_inclusive_tax(): void
    {
        $user = $this->privilegedUser();

        $consumable = Consumable::factory()->create([
            'name' => '含税测试耗材',
            'default_purchase_cost' => 10,
            'tax_rate' => 13,
        ]);

        $this->makeForm($user, [
            'form_no' => 'RF-TAX-001',
            'assigned_consumable_id' => $consumable->id,
            'assigned_consumable_name' => '含税测试耗材',
            'assigned_quantity' => 2,
            'requested_quantity' => 2,
        ]);

        $exclusive = $this->fetchData($user, ['tax' => 'exclusive']);
        $inclusive = $this->fetchData($user, ['tax' => 'inclusive']);

        $this->assertSame(20.0, (float) $exclusive['totals']['total_cost']);
        $this->assertSame(22.6, (float) $inclusive['totals']['total_cost'], '含税成本 = 不含税 × (1 + 13%)');
        $this->assertSame('exclusive', $exclusive['tax']);
        $this->assertSame('inclusive', $inclusive['tax']);
    }

    public function test_missing_price_is_zero_cost_and_reported(): void
    {
        $user = $this->privilegedUser();

        $consumable = Consumable::factory()->create([
            'name' => '无单价耗材',
            'default_purchase_cost' => null,
            'tax_rate' => null,
        ]);

        $this->makeForm($user, [
            'form_no' => 'RF-NOPRICE-001',
            'assigned_consumable_id' => $consumable->id,
            'assigned_consumable_name' => '无单价耗材',
            'assigned_quantity' => 3,
        ]);

        $data = $this->fetchData($user, ['tax' => 'inclusive']);

        $this->assertSame(0.0, (float) $data['totals']['total_cost'], '缺单价成本计 0');
        $this->assertSame(3, (int) $data['totals']['total_qty'], '数量统计不受缺单价影响');
        $this->assertSame(1, (int) $data['missing_price']['count']);
        $this->assertContains('无单价耗材', $data['missing_price']['names']);
    }

    public function test_data_is_scoped_to_own_forms_for_ordinary_user(): void
    {
        $applicant = User::factory()->create();
        $other = User::factory()->create();

        $this->makeForm($applicant, [
            'form_no' => 'RF-MINE-001',
            'assigned_quantity' => 2,
        ]);

        $this->makeForm($other, [
            'form_no' => 'RF-OTHER-002',
            'assigned_quantity' => 7,
        ]);

        $data = $this->fetchData($applicant);

        $this->assertSame(2, (int) $data['totals']['total_qty'], '普通员工只能看到本人数据');
    }

    public function test_start_month_generates_twelve_month_columns(): void
    {
        $user = $this->privilegedUser();

        $data = $this->fetchData($user, [
            'start_month' => '2025-03',
            'months' => 12,
        ]);

        $this->assertCount(12, $data['months']);
        $this->assertSame('2025-03', $data['months'][0]);
        $this->assertSame('2026-02', $data['months'][11]);
    }

    public function test_dimension_switch_changes_grouping(): void
    {
        $user = $this->privilegedUser();

        $this->makeForm($user, [
            'form_no' => 'RF-DIM-001',
            'department' => '体系数字化',
            'assigned_quantity' => 2,
        ]);

        $this->makeForm($user, [
            'form_no' => 'RF-DIM-002',
            'department' => '生产部',
            'assigned_quantity' => 3,
        ]);

        $byDepartment = $this->fetchData($user, ['dimension' => 'department']);

        $this->assertSame('department', $byDepartment['dimension']);
        $this->assertCount(2, $byDepartment['series']);

        $keys = array_column($byDepartment['series'], 'key');
        $this->assertContains('体系数字化', $keys);
        $this->assertContains('生产部', $keys);
    }

    public function test_invalid_parameters_fall_back_without_error(): void
    {
        $user = $this->privilegedUser();

        $data = $this->fetchData($user, [
            'dimension' => 'not-a-dimension',
            'tax' => 'not-a-tax-mode',
            'start' => 'not-a-date',
            'end' => 'also-bad',
        ]);

        $this->assertSame('category', $data['dimension']);
        $this->assertSame('exclusive', $data['tax']);
        $this->assertNotEmpty($data['months']);
    }
}
