<?php

namespace Tests\Feature\Consumables\Ui;

use App\Actions\ConsumablePurchase\ApproveStockInAction;
use App\Enums\ConsumablePurchaseOrderState;
use App\Enums\ConsumableRequestFormState;
use App\Models\Consumable;
use App\Models\ConsumablePurchaseOrder;
use App\Models\ConsumablePurchaseOrderItem;
use App\Models\ConsumableRequestForm;
use App\Models\User;
use Tests\TestCase;

/**
 * 耗材记录页：入库记录按耗材拆行展示（行级 stocked_at）+ 三个页签的搜索过滤。
 *
 * 覆盖：
 *   - ApproveStockInAction 写入行级 stocked_at
 *   - 入库记录 tab 按行渲染（列含耗材名称/要货/实际入库/入库时间）
 *   - 搜索框与高级搜索过滤（search / status / category / date_start / date_end）
 */
class ConsumableRecordsSearchAndStockinRowTest extends TestCase
{
    private function approver(): User
    {
        return User::factory()->consumablePurchaseApprover()->create();
    }

    private function makeCompletedOrderWithStockedAt(User $creator, string $name, string $cat, ?string $stockedAt): ConsumablePurchaseOrderItem
    {
        $order = ConsumablePurchaseOrder::create([
            'form_no' => 'PO-'.strtoupper(uniqid()),
            'created_by' => $creator->id,
            'status' => ConsumablePurchaseOrderState::Completed,
        ]);

        return ConsumablePurchaseOrderItem::create([
            'purchase_order_id' => $order->id,
            'consumable_id' => Consumable::factory()->create()->id,
            'consumable_name' => $name,
            'category_name' => $cat,
            'requested_qty' => 5,
            'stocked_qty' => $stockedAt !== null ? 5 : 0,
            'stocked_at' => $stockedAt,
            'row_status' => $stockedAt !== null ? 'completed' : 'pending',
        ]);
    }

    public function test_approve_stockin_sets_row_level_stocked_at(): void
    {
        $approver = $this->approver();
        $manager = User::factory()->createConsumables()->create();
        $consumable = Consumable::factory()->create(['qty' => 0]);

        $order = ConsumablePurchaseOrder::create([
            'form_no' => 'PO-'.strtoupper(uniqid()),
            'created_by' => $manager->id,
            'status' => ConsumablePurchaseOrderState::StockInSubmitted,
        ]);
        $item = ConsumablePurchaseOrderItem::create([
            'purchase_order_id' => $order->id,
            'consumable_id' => $consumable->id,
            'consumable_name' => 'Ink Cartridge',
            'category_name' => 'Office',
            'requested_qty' => 5,
            'stocked_qty' => 0,
            'row_status' => 'pending',
        ]);
        $order->update([
            'pending_stockin' => [['item_id' => $item->id, 'name' => 'Ink Cartridge', 'qty' => 5]],
            'pending_receiver_signature_data' => 'data:image/png;base64,AAA',
            'pending_receiver_signed_at' => now(),
            'pending_receiver_signed_by' => $manager->id,
        ]);

        ApproveStockInAction::run($order->fresh(), $approver->id, null, false);

        $item = $item->fresh();
        $this->assertNotNull($item->stocked_at, '入库审批通过后应写入行级 stocked_at');
        $this->assertSame(5, (int) $item->stocked_qty);
    }

    public function test_stockins_tab_displays_rows_split_by_consumable(): void
    {
        $approver = $this->approver();
        $this->makeCompletedOrderWithStockedAt($approver, 'AAA Toner', 'Printer', '2026-03-01 09:00:00');

        $this->actingAs($approver)
            ->get(route('consumables.records', ['tab' => 'stockins']))
            ->assertOk()
            ->assertSee('入库人')
            ->assertSee('要货数量')
            ->assertSee('实际入库数量')
            ->assertSee('入库时间')
            ->assertSee('AAA Toner');
    }

    public function test_stockins_tab_filters_by_consumable_name_search(): void
    {
        $approver = $this->approver();
        $this->makeCompletedOrderWithStockedAt($approver, 'Match Me Paper', 'Stationery', '2026-03-01 09:00:00');
        $this->makeCompletedOrderWithStockedAt($approver, 'Other Cable', 'Cables', '2026-03-02 09:00:00');

        $this->actingAs($approver)
            ->get(route('consumables.records', ['tab' => 'stockins', 'search' => 'Match Me']))
            ->assertOk()
            ->assertSee('Match Me Paper')
            ->assertDontSee('Other Cable');
    }

    public function test_stockins_tab_filters_by_date_range_on_stocked_at(): void
    {
        $approver = $this->approver();
        $this->makeCompletedOrderWithStockedAt($approver, 'Old Item', 'Cat', '2026-01-01 09:00:00');
        $this->makeCompletedOrderWithStockedAt($approver, 'Recent Item', 'Cat', '2026-06-01 09:00:00');

        $this->actingAs($approver)
            ->get(route('consumables.records', ['tab' => 'stockins', 'date_start' => '2026-05-01', 'date_end' => '2026-12-31']))
            ->assertOk()
            ->assertSee('Recent Item')
            ->assertDontSee('Old Item');
    }

    public function test_requests_tab_filters_by_search_status_and_date(): void
    {
        $approver = $this->approver();

        $matchForm = ConsumableRequestForm::create([
            'form_no' => 'RF-MATCH-001',
            'user_id' => $approver->id,
            'applicant_name' => 'Alice Applicant',
            'requested_category_name' => 'Printer',
            'requested_quantity' => 2,
            'status' => ConsumableRequestFormState::Approved->value,
        ]);
        $matchForm->forceFill(['created_at' => '2026-04-01 09:00:00', 'updated_at' => '2026-04-01 09:00:00'])->save();

        $otherForm = ConsumableRequestForm::create([
            'form_no' => 'RF-OTHER-002',
            'user_id' => $approver->id,
            'applicant_name' => 'Bob Other',
            'requested_category_name' => 'Cables',
            'requested_quantity' => 1,
            'status' => ConsumableRequestFormState::Submitted->value,
        ]);
        $otherForm->forceFill(['created_at' => '2026-01-01 09:00:00', 'updated_at' => '2026-01-01 09:00:00'])->save();

        // 按单号搜索
        $this->actingAs($approver)
            ->get(route('consumables.records', ['tab' => 'requests', 'search' => 'RF-MATCH']))
            ->assertOk()
            ->assertSee('RF-MATCH-001')
            ->assertDontSee('RF-OTHER-002');

        // 按状态筛选
        $this->actingAs($approver)
            ->get(route('consumables.records', ['tab' => 'requests', 'status' => ConsumableRequestFormState::Submitted->value]))
            ->assertOk()
            ->assertSee('RF-OTHER-002')
            ->assertDontSee('RF-MATCH-001');

        // 按时间范围筛选
        $this->actingAs($approver)
            ->get(route('consumables.records', ['tab' => 'requests', 'date_start' => '2026-03-01', 'date_end' => '2026-12-31']))
            ->assertOk()
            ->assertSee('RF-MATCH-001')
            ->assertDontSee('RF-OTHER-002');
    }

    public function test_purchases_tab_filters_by_search_and_status(): void
    {
        $approver = $this->approver();
        $match = ConsumablePurchaseOrder::create([
            'form_no' => 'PO-MATCH-001',
            'created_by' => $approver->id,
            'status' => ConsumablePurchaseOrderState::Completed->value,
        ]);
        $other = ConsumablePurchaseOrder::create([
            'form_no' => 'PO-OTHER-002',
            'created_by' => $approver->id,
            'status' => ConsumablePurchaseOrderState::Submitted->value,
        ]);

        $this->actingAs($approver)
            ->get(route('consumables.records', ['tab' => 'purchases', 'search' => 'PO-MATCH']))
            ->assertOk()
            ->assertSee('PO-MATCH-001')
            ->assertDontSee('PO-OTHER-002');

        $this->actingAs($approver)
            ->get(route('consumables.records', ['tab' => 'purchases', 'status' => ConsumablePurchaseOrderState::Submitted->value]))
            ->assertOk()
            ->assertSee('PO-OTHER-002')
            ->assertDontSee('PO-MATCH-001');
    }

    /** 入库高级面板字段不得与顶部搜索框重名 name="search"，否则折叠面板的空值会覆盖顶部搜索。 */
    public function test_stockins_advanced_panel_does_not_duplicate_search_param(): void
    {
        $approver = $this->approver();

        $html = $this->actingAs($approver)
            ->get(route('consumables.records', ['tab' => 'stockins']))
            ->assertOk()
            ->getContent();

        // 全页只能有一个 name="search"（顶部搜索框）
        $this->assertSame(1, substr_count($html, 'name="search"'), '入库页只能有一个 name="search"，否则普通搜索会被高级面板空值覆盖');
        // 高级面板字段使用独立参数名
        $this->assertStringContainsString('name="consumable_name"', $html);
        $this->assertStringContainsString('name="form_no"', $html);
        $this->assertStringContainsString('name="receiver"', $html);
    }

    public function test_requests_advanced_panel_has_all_form_fields_except_quantities(): void
    {
        $approver = $this->approver();

        $html = $this->actingAs($approver)
            ->get(route('consumables.records', ['tab' => 'requests']))
            ->assertOk()
            ->getContent();

        foreach (['name="form_no"', 'name="applicant_name"', 'name="department"', 'name="employee_number"', 'name="phone"', 'name="office_location"', 'name="category"', 'name="assigned_consumable_name"'] as $field) {
            $this->assertStringContainsString($field, $html, "申请记录高级搜索缺少字段 {$field}");
        }
    }

    public function test_purchases_advanced_panel_has_form_no_and_applicant(): void
    {
        $approver = $this->approver();

        $html = $this->actingAs($approver)
            ->get(route('consumables.records', ['tab' => 'purchases']))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('name="form_no"', $html);
        $this->assertStringContainsString('name="applicant"', $html);
    }

    public function test_stockins_advanced_filters_by_form_no_receiver_and_consumable_name(): void
    {
        $approver = $this->approver();
        $receiverA = User::factory()->create(['first_name' => 'AliceReceiver', 'last_name' => 'Doe']);
        $receiverB = User::factory()->create(['first_name' => 'BobReceiver', 'last_name' => 'Roe']);

        $make = function (string $formNo, int $receiverId, string $consumable, string $cat) use ($approver): void {
            $order = ConsumablePurchaseOrder::create([
                'form_no' => $formNo,
                'created_by' => $approver->id,
                'receiver_signed_by' => $receiverId,
                'status' => ConsumablePurchaseOrderState::Completed,
            ]);
            ConsumablePurchaseOrderItem::create([
                'purchase_order_id' => $order->id,
                'consumable_id' => Consumable::factory()->create()->id,
                'consumable_name' => $consumable,
                'category_name' => $cat,
                'requested_qty' => 5,
                'stocked_qty' => 5,
                'stocked_at' => '2026-03-01 09:00:00',
                'row_status' => 'completed',
            ]);
        };

        $make('PO-FILTER-A', $receiverA->id, 'ConsumA', 'CatX');
        $make('PO-FILTER-B', $receiverB->id, 'ConsumB', 'CatY');

        // 按单号
        $this->actingAs($approver)
            ->get(route('consumables.records', ['tab' => 'stockins', 'form_no' => 'PO-FILTER-A']))
            ->assertOk()
            ->assertSee('ConsumA')
            ->assertDontSee('ConsumB');

        // 按入库人
        $this->actingAs($approver)
            ->get(route('consumables.records', ['tab' => 'stockins', 'receiver' => 'AliceReceiver']))
            ->assertOk()
            ->assertSee('ConsumA')
            ->assertDontSee('ConsumB');

        // 按高级耗材名称（独立参数，与顶部 search 不冲突）
        $this->actingAs($approver)
            ->get(route('consumables.records', ['tab' => 'stockins', 'consumable_name' => 'ConsumB']))
            ->assertOk()
            ->assertSee('ConsumB')
            ->assertDontSee('ConsumA');
    }

    public function test_requests_advanced_filters_by_form_no_department_and_employee(): void
    {
        $approver = $this->approver();

        ConsumableRequestForm::create([
            'form_no' => 'RF-ADV-001', 'user_id' => $approver->id, 'applicant_name' => 'Alice',
            'department' => '研发部', 'employee_number' => 'E001', 'requested_quantity' => 1,
            'status' => ConsumableRequestFormState::Approved->value,
        ]);
        ConsumableRequestForm::create([
            'form_no' => 'RF-ADV-002', 'user_id' => $approver->id, 'applicant_name' => 'Bob',
            'department' => '市场部', 'employee_number' => 'E002', 'requested_quantity' => 1,
            'status' => ConsumableRequestFormState::Approved->value,
        ]);

        $this->actingAs($approver)
            ->get(route('consumables.records', ['tab' => 'requests', 'form_no' => 'RF-ADV-001']))
            ->assertOk()->assertSee('RF-ADV-001')->assertDontSee('RF-ADV-002');

        $this->actingAs($approver)
            ->get(route('consumables.records', ['tab' => 'requests', 'department' => '市场部']))
            ->assertOk()->assertSee('RF-ADV-002')->assertDontSee('RF-ADV-001');

        $this->actingAs($approver)
            ->get(route('consumables.records', ['tab' => 'requests', 'employee_number' => 'E001']))
            ->assertOk()->assertSee('RF-ADV-001')->assertDontSee('RF-ADV-002');
    }

    public function test_purchases_advanced_filters_by_form_no_and_applicant(): void
    {
        $approver = $this->approver();
        $buyerA = User::factory()->create(['first_name' => 'AlphaBuyer', 'last_name' => 'Lee']);
        $buyerB = User::factory()->create(['first_name' => 'BetaBuyer', 'last_name' => 'Zhang']);

        ConsumablePurchaseOrder::create(['form_no' => 'PO-ADV-A', 'created_by' => $buyerA->id, 'status' => ConsumablePurchaseOrderState::Completed]);
        ConsumablePurchaseOrder::create(['form_no' => 'PO-ADV-B', 'created_by' => $buyerB->id, 'status' => ConsumablePurchaseOrderState::Completed]);

        $this->actingAs($approver)
            ->get(route('consumables.records', ['tab' => 'purchases', 'form_no' => 'PO-ADV-A']))
            ->assertOk()->assertSee('PO-ADV-A')->assertDontSee('PO-ADV-B');

        $this->actingAs($approver)
            ->get(route('consumables.records', ['tab' => 'purchases', 'applicant' => 'BetaBuyer']))
            ->assertOk()->assertSee('PO-ADV-B')->assertDontSee('PO-ADV-A');
    }
}
