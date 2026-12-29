<?php

namespace Tests\Feature\Consumables\Ui;

use App\Enums\ActionType;
use App\Enums\ConsumablePurchaseOrderState;
use App\Models\Actionlog;
use App\Models\Consumable;
use App\Models\ConsumablePurchaseOrder;
use App\Models\User;
use App\Support\SignatureValidator;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * 耗材采购申请 / 分批入库 全流程 Web 测试。
 *
 * 覆盖：权限门禁、页面渲染、提交→审批→登记到货→审批入库、
 * 库存累加与 action_logs 留痕、差异两路径、重复审批拦截、多批次覆盖。
 */
class ConsumablePurchaseWorkflowTest extends TestCase
{
    /** 1x1 透明 PNG（合法电子签名 fixture A）。 */
    private const SIG_A = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';

    /** 1x1 红色像素 PNG（合法电子签名 fixture B，用于验证覆盖更新）。 */
    private const SIG_B = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    public function test_signature_fixtures_are_valid(): void
    {
        $this->assertTrue(SignatureValidator::isValid(self::SIG_A));
        $this->assertTrue(SignatureValidator::isValid(self::SIG_B));
        $this->assertNotSame(self::SIG_A, self::SIG_B);
    }

    public function test_purchase_index_requires_create_permission(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('consumables.purchase'))
            ->assertForbidden();
    }

    public function test_purchase_index_renders_for_consumable_manager(): void
    {
        $this->actingAs(User::factory()->createConsumables()->create())
            ->get(route('consumables.purchase'))
            ->assertOk()
            ->assertSee('耗材采购申请');
    }

    public function test_store_requires_create_permission(): void
    {
        $consumable = Consumable::factory()->create();

        $this->actingAs(User::factory()->create())
            ->post(route('consumables.purchase.store'), [
                'items' => [['consumable_id' => $consumable->id, 'requested_qty' => 5]],
            ])
            ->assertForbidden();

        $this->assertSame(0, ConsumablePurchaseOrder::count());
    }

    public function test_store_creates_order_in_submitted_state(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $consumable = Consumable::factory()->create(['qty' => 5]);

        $this->actingAs($manager)
            ->post(route('consumables.purchase.store'), [
                'items' => [
                    ['consumable_id' => $consumable->id, 'requested_qty' => 10],
                    ['consumable_id' => $consumable->id, 'requested_qty' => 3],
                ],
                'applicant_note' => '急用',
            ])->assertRedirect();

        $order = ConsumablePurchaseOrder::latest('id')->firstOrFail();
        $this->assertSame(ConsumablePurchaseOrderState::Submitted, $order->status);
        $this->assertSame($manager->id, (int) $order->created_by);
        $this->assertSame('急用', $order->applicant_note);
        // 同一耗材被合并累加
        $this->assertSame(1, $order->items->count());
        $this->assertSame(13, (int) $order->items->first()->requested_qty);
    }

    public function test_leader_approve_requires_approve_permission(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $order = $this->submitOrder($manager);

        // 耗材管理员（仅有 create）不能审批
        $this->actingAs($manager)
            ->post(route('consumables.purchase.leader-approve', $order), [
                'leader_signature_data' => self::SIG_A,
            ])->assertForbidden();

        $order->refresh();
        $this->assertSame(ConsumablePurchaseOrderState::Submitted, $order->status);
    }

    public function test_leader_approve_transitions_and_stores_signature(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();
        $order = $this->submitOrder($manager);

        $this->actingAs($approver)
            ->post(route('consumables.purchase.leader-approve', $order), [
                'leader_signature_data' => self::SIG_A,
                'leader_review_note' => '同意采购',
            ])->assertRedirect(route('consumables.purchase.show', $order));

        $order->refresh();
        $this->assertSame(ConsumablePurchaseOrderState::LeaderApproved, $order->status);
        $this->assertSame(self::SIG_A, $order->leader_signature_data);
        $this->assertSame($approver->id, (int) $order->leader_signed_by);
        $this->assertSame('同意采购', $order->leader_review_note);
    }

    public function test_leader_approve_rejects_invalid_signature(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();
        $order = $this->submitOrder($manager);

        $this->actingAs($approver)
            ->from(route('consumables.purchase.show', $order))
            ->post(route('consumables.purchase.leader-approve', $order), [
                'leader_signature_data' => 'not-a-valid-image',
            ])->assertRedirect(route('consumables.purchase.show', $order))
            ->assertSessionHas('error');

        $order->refresh();
        $this->assertSame(ConsumablePurchaseOrderState::Submitted, $order->status);
    }

    public function test_approving_twice_is_blocked_by_state_machine(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();
        $order = $this->submitOrder($manager);
        $this->approveAsLeader($approver, $order);

        // 二次审批应被状态机拦截：重定向回详情带错误，而非 500
        $this->actingAs($approver)
            ->from(route('consumables.purchase.show', $order))
            ->post(route('consumables.purchase.leader-approve', $order), [
                'leader_signature_data' => self::SIG_A,
            ])->assertRedirect(route('consumables.purchase.show', $order))
            ->assertSessionHas('error');

        $this->assertSame(self::SIG_A, $order->refresh()->leader_signature_data);
    }

    public function test_full_stockin_flow_increments_inventory_and_logs(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();
        $consumable = Consumable::factory()->create(['qty' => 5]);

        $order = $this->submitOrder($manager, [
            ['consumable_id' => $consumable->id, 'requested_qty' => 10],
        ]);
        $item = $order->items->first();

        $this->approveAsLeader($approver, $order);

        // 耗材管理员登记到货：本次 10 == 剩余 10，无差异
        $this->actingAs($manager)
            ->post(route('consumables.stockin.receive.store', $order), [
                'lines' => [$item->id],
                'qty' => [$item->id => 10],
                'receiver_signature_data' => self::SIG_A,
            ])->assertRedirect(route('consumables.purchase.show', $order));

        // 主管领导审批入库
        $this->actingAs($approver)
            ->post(route('consumables.stockin.approve', $order), [
                'leader_signature_data' => self::SIG_A,
            ])->assertRedirect(route('consumables.purchase.show', $order));

        // 库存累加
        $this->assertSame(15, (int) $consumable->fresh()->qty);

        // 行完结
        $item->refresh();
        $this->assertSame(10, (int) $item->stocked_qty);
        $this->assertTrue($item->isCompleted());

        // 主单完成
        $order->refresh();
        $this->assertSame(ConsumablePurchaseOrderState::Completed, $order->status);
        $this->assertNotNull($order->stockin_completed_at);

        // 收货人签名覆盖写入主单
        $this->assertSame(self::SIG_A, $order->receiver_signature_data);
        $this->assertSame($manager->id, (int) $order->receiver_signed_by);

        // action_logs 留痕（可追溯入库历史）
        $log = Actionlog::query()
            ->where('item_type', Consumable::class)
            ->where('item_id', $consumable->id)
            ->where('action_type', ActionType::QuantityAdjust->value)
            ->where('note', 'like', '%'.$order->form_no.'%')
            ->first();

        $this->assertNotNull($log);
        $this->assertSame(10, (int) $log->quantity);
    }

    public function test_stockin_discrepancy_without_accept_returns_to_manager(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();
        $consumable = Consumable::factory()->create(['qty' => 5]);

        $order = $this->submitOrder($manager, [
            ['consumable_id' => $consumable->id, 'requested_qty' => 10],
        ]);
        $item = $order->items->first();
        $this->approveAsLeader($approver, $order);

        // 实际到货 6 ≠ 剩余 10，且未勾选 accept_actual
        $this->actingAs($manager)->post(route('consumables.stockin.receive.store', $order), [
            'lines' => [$item->id],
            'qty' => [$item->id => 6],
            'receiver_signature_data' => self::SIG_A,
        ])->assertRedirect();

        $this->actingAs($approver)
            ->from(route('consumables.purchase.show', $order))
            ->post(route('consumables.stockin.approve', $order), [
                'leader_signature_data' => self::SIG_A,
            ])->assertRedirect(route('consumables.purchase.show', $order))
            ->assertSessionHas('error');

        // 不动库存、不签字、在途保留待改量
        $this->assertSame(5, (int) $consumable->fresh()->qty);
        $order->refresh();
        $this->assertSame(ConsumablePurchaseOrderState::Discrepancy, $order->status);
        $this->assertNotEmpty($order->pendingStockin());
    }

    public function test_stockin_discrepancy_accepted_completes_at_actual_qty(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();
        $consumable = Consumable::factory()->create(['qty' => 5]);

        $order = $this->submitOrder($manager, [
            ['consumable_id' => $consumable->id, 'requested_qty' => 10],
        ]);
        $item = $order->items->first();
        $this->approveAsLeader($approver, $order);

        $this->actingAs($manager)->post(route('consumables.stockin.receive.store', $order), [
            'lines' => [$item->id],
            'qty' => [$item->id => 6],
            'receiver_signature_data' => self::SIG_A,
        ])->assertRedirect();

        $this->actingAs($approver)->post(route('consumables.stockin.approve', $order), [
            'leader_signature_data' => self::SIG_A,
            'accept_actual' => '1',
        ])->assertRedirect();

        // 按实际量 6 入库并完结，不再补差额
        $this->assertSame(11, (int) $consumable->fresh()->qty);
        $item->refresh();
        $this->assertSame(6, (int) $item->stocked_qty);
        $this->assertTrue($item->isCompleted());
        $this->assertSame(ConsumablePurchaseOrderState::Completed, $order->refresh()->status);
    }

    public function test_multi_batch_completes_order_across_rows_and_overwrites_signature(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();
        $consumableA = Consumable::factory()->create(['qty' => 0]);
        $consumableB = Consumable::factory()->create(['qty' => 0]);

        $order = $this->submitOrder($manager, [
            ['consumable_id' => $consumableA->id, 'requested_qty' => 5],
            ['consumable_id' => $consumableB->id, 'requested_qty' => 3],
        ]);
        [$itemA, $itemB] = [$order->items[0], $order->items[1]];
        $this->approveAsLeader($approver, $order);

        // 批 1：仅 A 到货 5（== 剩余 5）
        $this->actingAs($manager)->post(route('consumables.stockin.receive.store', $order), [
            'lines' => [$itemA->id],
            'qty' => [$itemA->id => 5],
            'receiver_signature_data' => self::SIG_A,
        ])->assertRedirect();
        $this->actingAs($approver)->post(route('consumables.stockin.approve', $order), [
            'leader_signature_data' => self::SIG_A,
        ])->assertRedirect();

        $order->refresh();
        $this->assertSame(ConsumablePurchaseOrderState::LeaderApproved, $order->status, 'B 未到货时不应完结主单');
        $this->assertSame(5, (int) $consumableA->fresh()->qty);
        $this->assertSame(0, (int) $consumableB->fresh()->qty);
        $this->assertSame(self::SIG_A, $order->receiver_signature_data);

        // 批 2：B 到货 3，收货人换签（SIG_B）
        $this->actingAs($manager)->post(route('consumables.stockin.receive.store', $order), [
            'lines' => [$itemB->id],
            'qty' => [$itemB->id => 3],
            'receiver_signature_data' => self::SIG_B,
        ])->assertRedirect();
        $this->actingAs($approver)->post(route('consumables.stockin.approve', $order), [
            'leader_signature_data' => self::SIG_A,
        ])->assertRedirect();

        $order->refresh();
        $this->assertSame(ConsumablePurchaseOrderState::Completed, $order->status);
        $this->assertSame(3, (int) $consumableB->fresh()->qty);
        // 收货人签名被最新一批覆盖
        $this->assertSame(self::SIG_B, $order->receiver_signature_data);
    }

    public function test_resubmitting_stockin_overwrites_pending_before_approval(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();
        $consumable = Consumable::factory()->create(['qty' => 0]);

        $order = $this->submitOrder($manager, [
            ['consumable_id' => $consumable->id, 'requested_qty' => 10],
        ]);
        $item = $order->items->first();
        $this->approveAsLeader($approver, $order);

        // 第一次登记 10
        $this->actingAs($manager)->post(route('consumables.stockin.receive.store', $order), [
            'lines' => [$item->id],
            'qty' => [$item->id => 10],
            'receiver_signature_data' => self::SIG_A,
        ])->assertRedirect();
        $this->assertSame(10, (int) $order->refresh()->pendingStockin()[0]['qty']);

        // 主管尚未审批，耗材管理员改量重提 8 → 覆盖在途
        $this->actingAs($manager)->post(route('consumables.stockin.receive.store', $order), [
            'lines' => [$item->id],
            'qty' => [$item->id => 8],
            'receiver_signature_data' => self::SIG_A,
        ])->assertRedirect();

        $order->refresh();
        $this->assertSame(ConsumablePurchaseOrderState::StockInSubmitted, $order->status);
        $this->assertSame(8, (int) $order->pendingStockin()[0]['qty']);
    }

    /**
     * 采购申请页的耗材下拉走 /api/v1/consumables/selectlist（AJAX）。
     * 授权用户必须能取到结果，否则页面「搜索并选择耗材」下拉为空。
     */
    public function test_consumable_selectlist_api_returns_results_for_authorized_user(): void
    {
        $category = \App\Models\Category::factory()->create(['name' => '硒鼓']);
        $consumable = Consumable::factory()->create([
            'name' => 'E2E-SelectList-Consumable',
            'category_id' => $category->id,
        ]);

        $response = $this->actingAsForApi(User::factory()->superuser()->create())
            ->getJson(route('api.consumables.selectlist'))
            ->assertOk()
            ->assertJsonStructure(['results', 'pagination' => ['more']]);

        $results = collect($response->json('results'));
        $ids = $results->pluck('id')->all();
        $this->assertContains($consumable->id, $ids, '授权用户应能在耗材下拉中取到耗材，否则页面下拉为空。');

        // selectlist 应返回耗材分类名，供采购申请表单在选中时自动回填「分类」列。
        $row = $results->firstWhere('id', $consumable->id);
        $this->assertSame('硒鼓', $row['category'] ?? null, 'selectlist 结果应携带耗材分类名。');
    }

    public function test_consumable_selectlist_api_is_forbidden_without_permission(): void
    {
        $this->actingAsForApi(User::factory()->create())
            ->getJson(route('api.consumables.selectlist'))
            ->assertForbidden();
    }

    /**
     * 「最近的采购申请」列表只展示未完结单据：已完成 / 已拒绝的终态单不再出现，
     * 而已退回（returned）仍在处理中，需要耗材管理员修改后重提，故仍展示。
     */
    public function test_recent_purchase_orders_list_excludes_terminal_states(): void
    {
        $manager = User::factory()->createConsumables()->create();

        $seq = 0;
        $createOrder = static function (string $status) use ($manager, &$seq): ConsumablePurchaseOrder {
            $seq++;

            // 单号必须短于 form_no 列长度，避免被数据库静默截断导致断言对不上。
            return ConsumablePurchaseOrder::create([
                'form_no' => sprintf('HCCG-FAKE-%s-%03d', $status, $seq),
                'created_by' => $manager->id,
                'status' => $status,
            ]);
        };

        $submitted = $createOrder(ConsumablePurchaseOrderState::Submitted->value);
        $returned = $createOrder(ConsumablePurchaseOrderState::Returned->value);
        $completed = $createOrder(ConsumablePurchaseOrderState::Completed->value);
        $rejected = $createOrder(ConsumablePurchaseOrderState::Rejected->value);

        $this->actingAs($manager)
            ->get(route('consumables.purchase'))
            ->assertOk()
            ->assertSee($submitted->form_no, false)
            ->assertSee($returned->form_no, false)
            ->assertDontSee($completed->form_no, false)
            ->assertDontSee($rejected->form_no, false);
    }

    /**
     * 采购申请页右上角「耗材采购申请流程」弹窗应渲染 SVG 流程图（而非纯文字说明）。
     * 断言流程图关键节点存在，同时兜底 _flow_chart 局部视图的编译正确性。
     */
    public function test_purchase_index_renders_flow_chart_modal(): void
    {
        $manager = User::factory()->createConsumables()->create();

        $this->actingAs($manager)
            ->get(route('consumables.purchase'))
            ->assertOk()
            ->assertSee('耗材采购申请流程图', false)
            ->assertSee('<svg', false)
            ->assertSee('所有明细行', false)
            ->assertSee('已完成', false);
    }

    /**
     * 主管领导退回：submitted → returned，退回理由必填且 ≥5 字，记录操作人留痕（无需电子签字）。
     */
    public function test_leader_return_transitions_to_returned_and_stores_reason(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();
        $order = $this->submitOrder($manager);

        $this->actingAs($approver)
            ->post(route('consumables.purchase.leader-return', $order), [
                'leader_review_note' => '明细数量有误，请核对后修改',
            ])->assertRedirect(route('consumables.purchase.show', $order));

        $order->refresh();
        $this->assertSame(ConsumablePurchaseOrderState::Returned, $order->status);
        $this->assertSame('明细数量有误，请核对后修改', $order->leader_review_note);
        $this->assertSame($approver->id, (int) $order->leader_signed_by);
        $this->assertNotNull($order->leader_signed_at);
        // 退回不需要电子签字
        $this->assertNull($order->leader_signature_data);
    }

    public function test_leader_return_requires_approve_permission(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $order = $this->submitOrder($manager);

        $this->actingAs($manager)
            ->post(route('consumables.purchase.leader-return', $order), [
                'leader_review_note' => '请修改后重提',
            ])->assertForbidden();

        $this->assertSame(ConsumablePurchaseOrderState::Submitted, $order->refresh()->status);
    }

    public function test_leader_return_requires_reason_non_empty(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();

        // 空理由 → 被控制器校验拦截（重定向回详情带错误），状态不变（保留非空限制）
        $orderEmpty = $this->submitOrder($manager);
        $this->actingAs($approver)
            ->from(route('consumables.purchase.show', $orderEmpty))
            ->post(route('consumables.purchase.leader-return', $orderEmpty), [
                'leader_review_note' => '',
            ])->assertRedirect(route('consumables.purchase.show', $orderEmpty))
            ->assertSessionHasErrors('leader_review_note');
        $this->assertSame(ConsumablePurchaseOrderState::Submitted, $orderEmpty->fresh()->status);
        $this->assertNull($orderEmpty->fresh()->leader_review_note);

        // 短理由（4 字）→ 通过，证明已取消字数下限（仅保留非空）
        $orderShort = $this->submitOrder($manager);
        $this->actingAs($approver)
            ->from(route('consumables.purchase.show', $orderShort))
            ->post(route('consumables.purchase.leader-return', $orderShort), [
                'leader_review_note' => 'abcd',
            ])->assertRedirect(route('consumables.purchase.show', $orderShort));
        $this->assertSame(ConsumablePurchaseOrderState::Returned, $orderShort->fresh()->status);
        $this->assertSame('abcd', $orderShort->fresh()->leader_review_note);
    }

    public function test_leader_return_blocked_from_non_submitted_state(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();
        $order = $this->submitOrder($manager);
        $this->returnOrderByLeader($approver, $order);

        // 对已退回单再次退回 → 状态机拦截，带错误重定向而非 500
        $this->actingAs($approver)
            ->from(route('consumables.purchase.show', $order))
            ->post(route('consumables.purchase.leader-return', $order), [
                'leader_review_note' => '再次退回修改',
            ])->assertRedirect(route('consumables.purchase.show', $order))
            ->assertSessionHas('error');

        $this->assertSame(ConsumablePurchaseOrderState::Returned, $order->refresh()->status);
    }

    public function test_edit_form_only_accessible_for_returned_orders(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();
        $submitted = $this->submitOrder($manager);

        // 未退回的单子不能进编辑页：重定向回详情带错误
        $this->actingAs($manager)
            ->get(route('consumables.purchase.edit', $submitted))
            ->assertRedirect(route('consumables.purchase.show', $submitted))
            ->assertSessionHas('error');

        // 退回后耗材管理员可进入编辑页
        $returned = $this->returnOrderByLeader($approver, $this->submitOrder($manager));
        $this->actingAs($manager)
            ->get(route('consumables.purchase.edit', $returned))
            ->assertOk()
            ->assertSee('修改采购申请');

        // 无权限的普通用户 403
        $this->actingAs(User::factory()->create())
            ->get(route('consumables.purchase.edit', $returned))
            ->assertForbidden();
    }

    public function test_update_replaces_items_and_resubmits_to_pending_approval(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();
        $consumableA = Consumable::factory()->create();
        $consumableB = Consumable::factory()->create();

        $order = $this->submitOrder($manager, [
            ['consumable_id' => $consumableA->id, 'requested_qty' => 5],
        ]);
        $this->returnOrderByLeader($approver, $order, '数量太少，请调整');
        $order->refresh();
        $this->assertSame('数量太少，请调整', $order->leader_review_note);
        $originalSubmittedAt = $order->submitted_at;

        // 修改明细：A 改量为 9，新增 B 数量 2
        $this->actingAs($manager)
            ->put(route('consumables.purchase.update', $order), [
                'items' => [
                    ['consumable_id' => $consumableA->id, 'requested_qty' => 9],
                    ['consumable_id' => $consumableB->id, 'requested_qty' => 2],
                ],
                'applicant_note' => '已按退回意见调整',
            ])->assertRedirect(route('consumables.purchase.show', $order));

        $order->refresh();
        $this->assertSame(ConsumablePurchaseOrderState::Submitted, $order->status);
        $this->assertNull($order->leader_review_note, '重提后退回理由应清空');
        $this->assertSame('已按退回意见调整', $order->applicant_note);
        $this->assertSame(2, $order->items->count(), '明细行应被替换为新提交的两行');
        $a = $order->items->firstWhere('consumable_id', $consumableA->id);
        $this->assertNotNull($a);
        $this->assertSame(9, (int) $a->requested_qty);
        $this->assertNotNull($order->submitted_at);
        $this->assertNotSame($originalSubmittedAt, $order->submitted_at, 'submitted_at 应刷新为重新提交时间');
    }

    public function test_update_blocked_for_non_returned_status(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $consumable = Consumable::factory()->create();
        $order = $this->submitOrder($manager, [
            ['consumable_id' => $consumable->id, 'requested_qty' => 5],
        ]);

        // 非退回态直接 update → 重定向详情带错误，状态不变
        $this->actingAs($manager)
            ->put(route('consumables.purchase.update', $order), [
                'items' => [['consumable_id' => $consumable->id, 'requested_qty' => 9]],
            ])->assertRedirect(route('consumables.purchase.show', $order))
            ->assertSessionHas('error');

        $this->assertSame(ConsumablePurchaseOrderState::Submitted, $order->refresh()->status);
    }

    /**
     * 审批中心耗材页：采购审批人（即便无耗材领用审批权限）可进入，并看到待处理采购单。
     */
    public function test_approvals_consumables_lists_pending_purchase_orders_for_purchase_approver(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();
        $order = $this->submitOrder($manager);

        $this->actingAs($approver)
            ->get(route('approvals.consumables'))
            ->assertOk()
            ->assertSee('待处理耗材采购申请单')
            ->assertSee($order->form_no, false);
    }

    public function test_approvals_consumables_forbidden_without_any_approve_permission(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('approvals.consumables'))
            ->assertForbidden();
    }

    /* =========================================================================
     * 主管领导「手机扫码签字」：临时签名 URL（24h，approver 防篡改）免登录访问，
     * 签完把签名存回采购单（状态保持待审批），web 端审批通过时复用。
     * ========================================================================= */

    /** 无签名 / 篡改的链接被 signed 中间件拒绝（403）。 */
    public function test_mobile_sign_show_rejects_unsigned_url(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $order = $this->submitOrder($manager);

        $this->get(route('consumables.purchase.mobile-sign.show', $order))
            ->assertForbidden();
    }

    public function test_mobile_sign_show_renders_for_valid_signed_url(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();
        $order = $this->submitOrder($manager);

        $url = URL::temporarySignedRoute('consumables.purchase.mobile-sign.show', now()->addHours(24), [
            'consumablePurchaseOrder' => $order,
            'approver' => $approver->id,
        ]);

        $this->get($url)
            ->assertOk()
            ->assertSee('主管领导签字');
    }

    /** 手机签字落库：写签名 + 签字人 + 时间，但状态仍为待审批。 */
    public function test_mobile_sign_stores_signature_without_changing_status(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();
        $order = $this->submitOrder($manager);

        $this->signViaMobile($order, $approver, self::SIG_A);

        $order->refresh();
        $this->assertSame(self::SIG_A, $order->leader_signature_data);
        $this->assertSame($approver->id, (int) $order->leader_signed_by);
        $this->assertNotNull($order->leader_signed_at);
        $this->assertSame(ConsumablePurchaseOrderState::Submitted, $order->status);
    }

    public function test_mobile_sign_rejects_when_order_not_submitted(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();
        $order = $this->submitOrder($manager);
        $this->approveAsLeader($approver, $order); // → LeaderApproved

        $url = URL::temporarySignedRoute('consumables.purchase.mobile-sign.sign', now()->addHours(24), [
            'consumablePurchaseOrder' => $order,
            'approver' => $approver->id,
        ]);

        $this->postJson($url, ['signature_data' => 'data:image/png;base64,'.self::SIG_A])
            ->assertStatus(422);
    }

    public function test_mobile_sign_forbids_approver_without_permission(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $order = $this->submitOrder($manager);
        $nobody = User::factory()->create(); // 无采购审批权

        $url = URL::temporarySignedRoute('consumables.purchase.mobile-sign.sign', now()->addHours(24), [
            'consumablePurchaseOrder' => $order,
            'approver' => $nobody->id,
        ]);

        $this->postJson($url, ['signature_data' => 'data:image/png;base64,'.self::SIG_A])
            ->assertForbidden();

        $this->assertNull($order->refresh()->leader_signature_data);
    }

    public function test_mobile_sign_rejects_invalid_signature(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();
        $order = $this->submitOrder($manager);

        $url = URL::temporarySignedRoute('consumables.purchase.mobile-sign.sign', now()->addHours(24), [
            'consumablePurchaseOrder' => $order,
            'approver' => $approver->id,
        ]);

        $this->postJson($url, ['signature_data' => 'not-an-image'])
            ->assertStatus(422);

        $this->assertNull($order->refresh()->leader_signature_data);
    }

    /**
     * 关键路径：手机签完后，web 端 leader-approve 不再要求画板签字，
     * 直接复用已存签名完成审批，并保留手机签字的签字人 / 时间。
     */
    public function test_leader_approve_reuses_mobile_stored_signature_without_web_sig(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();
        $order = $this->submitOrder($manager);
        $this->signViaMobile($order, $approver, self::SIG_A);
        $order->refresh();
        $mobileSignedAt = $order->leader_signed_at;
        $this->assertNotNull($mobileSignedAt);

        // web 端审批通过：不传 leader_signature_data
        $this->actingAs($approver)
            ->post(route('consumables.purchase.leader-approve', $order), [
                'leader_review_note' => '手机已签，同意采购',
            ])->assertRedirect(route('consumables.purchase.show', $order))
            ->assertSessionMissing('error');

        $order->refresh();
        $this->assertSame(ConsumablePurchaseOrderState::LeaderApproved, $order->status);
        $this->assertSame(self::SIG_A, $order->leader_signature_data);
        $this->assertSame($approver->id, (int) $order->leader_signed_by);
        $this->assertSame('手机已签，同意采购', $order->leader_review_note);
        // 复用应保留手机签字时间，不被审批动作覆盖
        $this->assertEquals($mobileSignedAt, $order->leader_signed_at);
    }

    public function test_leader_approve_without_any_signature_fails(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();
        $order = $this->submitOrder($manager); // 无任何已存签名

        $this->actingAs($approver)
            ->from(route('consumables.purchase.show', $order))
            ->post(route('consumables.purchase.leader-approve', $order), [
                'leader_review_note' => '忘记签字了',
            ])->assertRedirect(route('consumables.purchase.show', $order))
            ->assertSessionHas('error');

        $order->refresh();
        $this->assertSame(ConsumablePurchaseOrderState::Submitted, $order->status);
        $this->assertNull($order->leader_signature_data);
    }

    public function test_leader_reject_clears_mobile_stored_signature(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();
        $order = $this->submitOrder($manager);
        $this->signViaMobile($order, $approver, self::SIG_A);
        $this->assertSame(self::SIG_A, $order->refresh()->leader_signature_data);

        $this->actingAs($approver)
            ->post(route('consumables.purchase.leader-reject', $order), [
                'leader_review_note' => '预算不足，暂不采购',
            ])->assertRedirect();

        $order->refresh();
        $this->assertSame(ConsumablePurchaseOrderState::Rejected, $order->status);
        $this->assertNull($order->leader_signature_data, '驳回应清空已存签名，避免后续流转复用');
    }

    public function test_leader_return_clears_mobile_stored_signature(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();
        $order = $this->submitOrder($manager);
        $this->signViaMobile($order, $approver, self::SIG_A);

        $this->returnOrderByLeader($approver, $order, '明细有误请修改');

        $order->refresh();
        $this->assertNull($order->leader_signature_data, '退回应清空已存签名图片');
        // 退回操作人留痕（详情页退回横幅展示）仍保留
        $this->assertSame($approver->id, (int) $order->leader_signed_by);
        $this->assertNotNull($order->leader_signed_at);
    }

    public function test_resubmit_clears_mobile_stored_signature_for_fresh_round(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();
        $consumable = Consumable::factory()->create();
        $order = $this->submitOrder($manager, [['consumable_id' => $consumable->id, 'requested_qty' => 5]]);
        $this->signViaMobile($order, $approver, self::SIG_A);
        $this->returnOrderByLeader($approver, $order, '数量需要调整');

        $this->actingAs($manager)
            ->put(route('consumables.purchase.update', $order), [
                'items' => [['consumable_id' => $consumable->id, 'requested_qty' => 9]],
            ])->assertRedirect();

        $order->refresh();
        $this->assertSame(ConsumablePurchaseOrderState::Submitted, $order->status);
        $this->assertNull($order->leader_signature_data, '重提后上一轮手机签名必须清空，防止跨轮次复用');
        $this->assertNull($order->leader_signed_by);
        $this->assertNull($order->leader_signed_at);
    }

    public function test_signature_status_returns_json_for_approver(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();
        $order = $this->submitOrder($manager);

        $this->actingAs($approver)
            ->getJson(route('consumables.purchase.signature-status', $order))
            ->assertOk()
            ->assertJsonPath('has_signature', false)
            ->assertJsonPath('status', ConsumablePurchaseOrderState::Submitted->value);

        $this->signViaMobile($order, $approver, self::SIG_A);

        $this->actingAs($approver)
            ->getJson(route('consumables.purchase.signature-status', $order))
            ->assertOk()
            ->assertJsonPath('has_signature', true);
    }

    public function test_signature_status_forbidden_without_permission(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $order = $this->submitOrder($manager);

        $this->actingAs(User::factory()->create())
            ->getJson(route('consumables.purchase.signature-status', $order))
            ->assertForbidden();
    }

    public function test_show_page_renders_mobile_sign_qr_for_approver_on_submitted_order(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();
        $order = $this->submitOrder($manager);

        $this->actingAs($approver)
            ->get(route('consumables.purchase.show', $order))
            ->assertOk()
            ->assertSee('手机扫码签字', false)
            ->assertSee('<svg', false); // QrCode 渲染的 SVG

        // 非审批人看不到扫码面板
        $other = User::factory()->createConsumables()->create();
        $this->actingAs($other)
            ->get(route('consumables.purchase.show', $order))
            ->assertOk()
            ->assertDontSee('手机扫码签字', false);
    }

    /* =========================================================================
     * 收货人「手机扫码签字」（登记到货页扫码，横版签字）：
     * 签名落在在途字段 pending_receiver_*，状态不变，到货登记提交时复用，
     * 主管审批通过后由 ApproveStockInAction 转存到最终字段 receiver_*。
     * ========================================================================= */

    private function approvedOrderForStockIn(User $manager, User $approver, array $items): ConsumablePurchaseOrder
    {
        $order = $this->submitOrder($manager, $items);
        $this->approveAsLeader($approver, $order);

        return $order->fresh();
    }

    public function test_mobile_receiver_sign_show_rejects_unsigned_url(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();
        $consumable = Consumable::factory()->create(['qty' => 0]);
        $order = $this->approvedOrderForStockIn($manager, $approver, [['consumable_id' => $consumable->id, 'requested_qty' => 5]]);

        $this->get(route('consumables.purchase.mobile-receiver-sign.show', $order))
            ->assertForbidden();
    }

    public function test_mobile_receiver_sign_show_renders_for_valid_signed_url(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();
        $consumable = Consumable::factory()->create(['qty' => 0]);
        $order = $this->approvedOrderForStockIn($manager, $approver, [['consumable_id' => $consumable->id, 'requested_qty' => 5]]);

        $url = URL::temporarySignedRoute('consumables.purchase.mobile-receiver-sign.show', now()->addHours(24), [
            'consumablePurchaseOrder' => $order,
            'receiver' => $manager->id,
        ]);

        $this->get($url)
            ->assertOk()
            ->assertSee('收货人签字');
    }

    public function test_mobile_receiver_sign_stores_pending_signature_without_changing_status(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();
        $consumable = Consumable::factory()->create(['qty' => 0]);
        $order = $this->approvedOrderForStockIn($manager, $approver, [['consumable_id' => $consumable->id, 'requested_qty' => 5]]);

        $this->signReceiverViaMobile($order, $manager, self::SIG_A);

        $order->refresh();
        $this->assertSame(self::SIG_A, $order->pending_receiver_signature_data);
        $this->assertSame($manager->id, (int) $order->pending_receiver_signed_by);
        $this->assertNotNull($order->pending_receiver_signed_at);
        // 仅保存签名，状态不变（到货登记提交才流转）
        $this->assertSame(ConsumablePurchaseOrderState::LeaderApproved, $order->status);
        $this->assertNull($order->receiver_signature_data, '未审批前不应写入最终签名字段');
    }

    public function test_mobile_receiver_sign_rejects_when_not_signable(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $consumable = Consumable::factory()->create(['qty' => 0]);
        $order = $this->submitOrder($manager, [['consumable_id' => $consumable->id, 'requested_qty' => 5]]); // 仍为 submitted
        $this->assertSame(ConsumablePurchaseOrderState::Submitted, $order->status);

        $url = URL::temporarySignedRoute('consumables.purchase.mobile-receiver-sign.sign', now()->addHours(24), [
            'consumablePurchaseOrder' => $order,
            'receiver' => $manager->id,
        ]);

        $this->postJson($url, ['signature_data' => 'data:image/png;base64,'.self::SIG_A])
            ->assertStatus(422);

        $this->assertNull($order->refresh()->pending_receiver_signature_data);
    }

    public function test_mobile_receiver_sign_forbids_receiver_without_permission(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();
        $consumable = Consumable::factory()->create(['qty' => 0]);
        $order = $this->approvedOrderForStockIn($manager, $approver, [['consumable_id' => $consumable->id, 'requested_qty' => 5]]);
        $nobody = User::factory()->create(); // 无耗材 create 权限

        $url = URL::temporarySignedRoute('consumables.purchase.mobile-receiver-sign.sign', now()->addHours(24), [
            'consumablePurchaseOrder' => $order,
            'receiver' => $nobody->id,
        ]);

        $this->postJson($url, ['signature_data' => 'data:image/png;base64,'.self::SIG_A])
            ->assertForbidden();

        $this->assertNull($order->refresh()->pending_receiver_signature_data);
    }

    public function test_mobile_receiver_sign_rejects_invalid_signature(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();
        $consumable = Consumable::factory()->create(['qty' => 0]);
        $order = $this->approvedOrderForStockIn($manager, $approver, [['consumable_id' => $consumable->id, 'requested_qty' => 5]]);

        $url = URL::temporarySignedRoute('consumables.purchase.mobile-receiver-sign.sign', now()->addHours(24), [
            'consumablePurchaseOrder' => $order,
            'receiver' => $manager->id,
        ]);

        $this->postJson($url, ['signature_data' => 'not-an-image'])
            ->assertStatus(422);

        $this->assertNull($order->refresh()->pending_receiver_signature_data);
    }

    /**
     * 关键路径：收货人手机签完后，web 端提交入库不带 receiver_signature_data，
     * 复用已存在途签名完成登记，并保留手机签字人 / 时间；主管审批通过后转存到最终字段。
     */
    public function test_submit_receive_reuses_mobile_stored_receiver_signature_without_web_sig(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();
        $consumable = Consumable::factory()->create(['qty' => 3]);
        $order = $this->approvedOrderForStockIn($manager, $approver, [['consumable_id' => $consumable->id, 'requested_qty' => 5]]);
        $item = $order->items->first();

        $this->signReceiverViaMobile($order, $manager, self::SIG_A);
        $order->refresh();
        $mobileSignedAt = $order->pending_receiver_signed_at;
        $this->assertNotNull($mobileSignedAt);

        // web 端提交入库：不传 receiver_signature_data
        $this->actingAs($manager)
            ->post(route('consumables.stockin.receive.store', $order), [
                'lines' => [$item->id],
                'qty' => [$item->id => 5],
            ])->assertRedirect(route('consumables.purchase.show', $order))
            ->assertSessionMissing('error');

        $order->refresh();
        $this->assertSame(ConsumablePurchaseOrderState::StockInSubmitted, $order->status);
        $this->assertSame(self::SIG_A, $order->pending_receiver_signature_data);
        $this->assertSame($manager->id, (int) $order->pending_receiver_signed_by);
        $this->assertEquals($mobileSignedAt, $order->pending_receiver_signed_at, '复用应保留手机签字时间');

        // 主管审批通过 → 在途签名转存到最终字段
        $this->actingAs($approver)
            ->post(route('consumables.stockin.approve', $order), [
                'leader_signature_data' => self::SIG_A,
            ])->assertRedirect(route('consumables.purchase.show', $order));

        $order->refresh();
        $this->assertSame(self::SIG_A, $order->receiver_signature_data);
        $this->assertSame($manager->id, (int) $order->receiver_signed_by);
        $this->assertNull($order->pending_receiver_signature_data, '审批通过后在途签名应已转存清空');
    }

    public function test_submit_receive_without_any_signature_fails(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();
        $consumable = Consumable::factory()->create(['qty' => 0]);
        $order = $this->approvedOrderForStockIn($manager, $approver, [['consumable_id' => $consumable->id, 'requested_qty' => 5]]);
        $item = $order->items->first();

        $this->actingAs($manager)
            ->from(route('consumables.stockin.receive', $order))
            ->post(route('consumables.stockin.receive.store', $order), [
                'lines' => [$item->id],
                'qty' => [$item->id => 5],
            ])->assertRedirect(route('consumables.stockin.receive', $order))
            ->assertSessionHas('error');

        $order->refresh();
        $this->assertSame(ConsumablePurchaseOrderState::LeaderApproved, $order->status);
        $this->assertNull($order->pending_receiver_signature_data);
    }

    public function test_discrepancy_clears_pending_receiver_signature_to_force_resign(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();
        $consumable = Consumable::factory()->create(['qty' => 3]);
        $order = $this->approvedOrderForStockIn($manager, $approver, [['consumable_id' => $consumable->id, 'requested_qty' => 10]]);
        $item = $order->items->first();

        // 手机签字 → 提交（实际到货 6 ≠ 剩余 10，构成差异）
        $this->signReceiverViaMobile($order, $manager, self::SIG_A);
        $this->actingAs($manager)->post(route('consumables.stockin.receive.store', $order), [
            'lines' => [$item->id],
            'qty' => [$item->id => 6],
        ])->assertRedirect();

        // 主管审批：差异且未 accept → 退回 discrepancy
        $this->actingAs($approver)
            ->from(route('consumables.purchase.show', $order))
            ->post(route('consumables.stockin.approve', $order), [
                'leader_signature_data' => self::SIG_A,
            ])->assertRedirect(route('consumables.purchase.show', $order))
            ->assertSessionHas('error');

        $order->refresh();
        $this->assertSame(ConsumablePurchaseOrderState::Discrepancy, $order->status);
        $this->assertNull($order->pending_receiver_signature_data, '差异退回后应清空在途收货人签名，强制重新签字');
    }

    public function test_receiver_signature_status_returns_json_for_manager(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();
        $consumable = Consumable::factory()->create(['qty' => 0]);
        $order = $this->approvedOrderForStockIn($manager, $approver, [['consumable_id' => $consumable->id, 'requested_qty' => 5]]);

        $this->actingAs($manager)
            ->getJson(route('consumables.stockin.signature-status', $order))
            ->assertOk()
            ->assertJsonPath('has_signature', false)
            ->assertJsonPath('status', ConsumablePurchaseOrderState::LeaderApproved->value);

        $this->signReceiverViaMobile($order, $manager, self::SIG_A);

        $this->actingAs($manager)
            ->getJson(route('consumables.stockin.signature-status', $order))
            ->assertOk()
            ->assertJsonPath('has_signature', true);
    }

    public function test_receiver_signature_status_forbidden_without_permission(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();
        $consumable = Consumable::factory()->create(['qty' => 0]);
        $order = $this->approvedOrderForStockIn($manager, $approver, [['consumable_id' => $consumable->id, 'requested_qty' => 5]]);

        // 普通用户（无耗材 create 权限）被拒
        $this->actingAs(User::factory()->create())
            ->getJson(route('consumables.stockin.signature-status', $order))
            ->assertForbidden();
    }

    public function test_receive_page_renders_mobile_sign_qr_for_manager_on_approved_order(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();
        $consumable = Consumable::factory()->create(['qty' => 0]);
        $order = $this->approvedOrderForStockIn($manager, $approver, [['consumable_id' => $consumable->id, 'requested_qty' => 5]]);

        $this->actingAs($manager)
            ->get(route('consumables.stockin.receive', $order))
            ->assertOk()
            ->assertSee('手机扫码签字（收货人）', false)
            ->assertSee('<svg', false);

        // 仅有审批权（无入库登记权）的用户可查看登记页，但看不到扫码面板
        $this->actingAs($approver)
            ->get(route('consumables.stockin.receive', $order))
            ->assertOk()
            ->assertDontSee('手机扫码签字（收货人）', false);
    }

    /** 已手机签字后，登记页「收货人电子签字」区应渲染签名展示卡片（不报错、不展示画板）。 */
    public function test_receive_page_renders_saved_signature_card_after_mobile_sign(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();
        $consumable = Consumable::factory()->create(['qty' => 0]);
        $order = $this->approvedOrderForStockIn($manager, $approver, [['consumable_id' => $consumable->id, 'requested_qty' => 5]]);
        $this->signReceiverViaMobile($order, $manager, self::SIG_A);

        $this->actingAs($manager)
            ->get(route('consumables.stockin.receive', $order))
            ->assertOk() // assertOk 同时证明已签字分支的 Blade 能正常编译
            ->assertSee('已通过手机扫码完成签字', false)
            ->assertSee('签字人', false)
            ->assertSee('手机扫码', false);
    }

    /* =========================================================================
     * 入库审批「要货量 vs 本次入库量」两逻辑：
     *   逻辑一：本次入库量 == 原始要货量 requested_qty → 免主管签字直接审批；
     *   逻辑二：不一致 → 需主管签字确认（手机扫码 / 画板），按实际入库、需求完结。
     * ========================================================================= */

    /** 收货人登记到货入库（可选是否附带 web 端收货人签名）。 */
    private function submitReceiveAs(User $manager, ConsumablePurchaseOrder $order, int $itemId, int $qty, ?string $receiverSig = null): void
    {
        $payload = ['lines' => [$itemId], 'qty' => [$itemId => $qty]];
        if ($receiverSig !== null) {
            $payload['receiver_signature_data'] = $receiverSig;
        }
        $this->actingAs($manager)
            ->from(route('consumables.stockin.receive', $order))
            ->post(route('consumables.stockin.receive.store', $order), $payload)
            ->assertRedirect(route('consumables.purchase.show', $order));
        $order->refresh();
    }

    /** 逻辑一：入库量与要货量一致时，审批无需主管签字即可通过，且保留采购审批签字不被覆盖。 */
    public function test_approve_stockin_without_signature_succeeds_when_qty_matches_requested(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();
        $consumable = Consumable::factory()->create(['qty' => 0]);
        $order = $this->approvedOrderForStockIn($manager, $approver, [['consumable_id' => $consumable->id, 'requested_qty' => 10]]);
        $item = $order->items->first();
        $purchaseSig = $order->leader_signature_data;

        $this->submitReceiveAs($manager, $order, $item->id, 10, self::SIG_A); // 到货 10 == 要货 10
        $this->assertSame(ConsumablePurchaseOrderState::StockInSubmitted, $order->status);

        $this->actingAs($approver)
            ->post(route('consumables.stockin.approve', $order)) // 不传 leader_signature_data
            ->assertRedirect(route('consumables.purchase.show', $order))
            ->assertSessionMissing('error');

        $order->refresh();
        $this->assertSame(ConsumablePurchaseOrderState::Completed, $order->status);
        $this->assertSame($purchaseSig, $order->leader_signature_data, '免签时不应覆盖/清空采购审批签字');
    }

    /** 逻辑二：入库量与要货量不一致时，未签字且无可复用新鲜签字 → 拒绝审批。 */
    public function test_approve_stockin_requires_signature_when_qty_differs_from_requested(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();
        $consumable = Consumable::factory()->create(['qty' => 0]);
        $order = $this->approvedOrderForStockIn($manager, $approver, [['consumable_id' => $consumable->id, 'requested_qty' => 10]]);
        $item = $order->items->first();

        $this->submitReceiveAs($manager, $order, $item->id, 6, self::SIG_A); // 到货 6 ≠ 要货 10

        $this->actingAs($approver)
            ->from(route('consumables.purchase.show', $order))
            ->post(route('consumables.stockin.approve', $order), ['accept_actual' => 1])
            ->assertRedirect(route('consumables.purchase.show', $order))
            ->assertSessionHas('error');

        $this->assertSame(ConsumablePurchaseOrderState::StockInSubmitted, $order->refresh()->status);
    }

    /** 逻辑二：主管手机扫码签出「本批新鲜签字」后，web 审批不带签名可复用并按实际入库完结。 */
    public function test_approve_stockin_reuses_fresh_mobile_leader_signature_on_discrepancy(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();
        $consumable = Consumable::factory()->create(['qty' => 0]);
        $order = $this->approvedOrderForStockIn($manager, $approver, [['consumable_id' => $consumable->id, 'requested_qty' => 10]]);
        $item = $order->items->first();

        $this->submitReceiveAs($manager, $order, $item->id, 6, self::SIG_A);

        // 显式制造一笔晚于本批提交的「新鲜」主管签字（避免 DB 秒级精度造成同秒偶发）
        $freshAt = $order->pending_receiver_signed_at->copy()->addSeconds(30);
        $order->update([
            'leader_signature_data' => self::SIG_B,
            'leader_signed_by' => $approver->id,
            'leader_signed_at' => $freshAt,
        ]);
        $this->assertTrue($order->fresh()->hasFreshStockinLeaderSignature());

        $this->actingAs($approver)
            ->post(route('consumables.stockin.approve', $order), ['accept_actual' => 1]) // 不传 leader_signature_data
            ->assertRedirect(route('consumables.purchase.show', $order))
            ->assertSessionMissing('error');

        $order->refresh();
        $this->assertSame(ConsumablePurchaseOrderState::Completed, $order->status);
        $this->assertSame(self::SIG_B, $order->leader_signature_data);
        $this->assertSame($approver->id, (int) $order->leader_signed_by);
        $this->assertEquals($freshAt, $order->leader_signed_at, '复用应保留手机签字时间');
    }

    /** 新鲜度保护：采购审批阶段的旧签字（早于本批提交）不能被当作本批入库签字复用。 */
    public function test_stale_purchase_leader_signature_is_not_reused_for_stockin_approval(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();
        $consumable = Consumable::factory()->create(['qty' => 0]);
        $order = $this->approvedOrderForStockIn($manager, $approver, [['consumable_id' => $consumable->id, 'requested_qty' => 10]]);
        $item = $order->items->first();

        $this->submitReceiveAs($manager, $order, $item->id, 6, self::SIG_A);
        // 显式把本批提交时间推到采购签字之后，确保旧签字为「陈旧」
        $order->update(['pending_receiver_signed_at' => $order->leader_signed_at->copy()->addSeconds(30)]);

        $this->assertFalse($order->fresh()->hasFreshStockinLeaderSignature());

        $this->actingAs($approver)
            ->from(route('consumables.purchase.show', $order))
            ->post(route('consumables.stockin.approve', $order), ['accept_actual' => 1])
            ->assertSessionHas('error');

        $this->assertSame(ConsumablePurchaseOrderState::StockInSubmitted, $order->refresh()->status);
    }

    /** mobile-sign 签字端点已对入库审批状态放开：StockInSubmitted 下主管可扫码签字落库。 */
    public function test_mobile_leader_sign_allowed_for_stockin_submitted_status(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();
        $consumable = Consumable::factory()->create(['qty' => 0]);
        $order = $this->approvedOrderForStockIn($manager, $approver, [['consumable_id' => $consumable->id, 'requested_qty' => 10]]);
        $item = $order->items->first();
        $this->submitReceiveAs($manager, $order, $item->id, 6, self::SIG_A);

        $this->signViaMobile($order, $approver, self::SIG_B);

        $order->refresh();
        $this->assertSame(self::SIG_B, $order->leader_signature_data);
        $this->assertSame($approver->id, (int) $order->leader_signed_by);
        $this->assertSame(ConsumablePurchaseOrderState::StockInSubmitted, $order->status, '签字不应改变入库审批状态');
    }

    /** 详情页：差异批次渲染「要货量」列与「入库审批」扫码面板；一致批次不渲染扫码面板。 */
    public function test_show_page_renders_requested_qty_and_stockin_qr_for_discrepancy(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();
        $consumable = Consumable::factory()->create(['qty' => 0]);
        $order = $this->approvedOrderForStockIn($manager, $approver, [['consumable_id' => $consumable->id, 'requested_qty' => 10]]);
        $item = $order->items->first();
        $this->submitReceiveAs($manager, $order, $item->id, 6, self::SIG_A);

        $this->actingAs($approver)
            ->get(route('consumables.purchase.show', $order))
            ->assertOk()
            ->assertSee('要货量', false)
            ->assertSee('手机扫码签字（入库审批）', false)
            ->assertSee('<svg', false);
    }

    public function test_show_page_hides_stockin_qr_when_qty_matches_requested(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();
        $consumable = Consumable::factory()->create(['qty' => 0]);
        $order = $this->approvedOrderForStockIn($manager, $approver, [['consumable_id' => $consumable->id, 'requested_qty' => 5]]);
        $item = $order->items->first();
        $this->submitReceiveAs($manager, $order, $item->id, 5, self::SIG_A); // 一致

        $this->actingAs($approver)
            ->get(route('consumables.purchase.show', $order))
            ->assertOk()
            ->assertSee('要货量', false)
            ->assertDontSee('手机扫码签字（入库审批）', false);
    }

    /** signature-status 轮询接口支持 since：仅当主管在 since 之后签字才返回 has_signature=true。 */
    public function test_signature_status_since_param_gates_fresh_signature(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();
        $consumable = Consumable::factory()->create(['qty' => 0]);
        $order = $this->approvedOrderForStockIn($manager, $approver, [['consumable_id' => $consumable->id, 'requested_qty' => 10]]);
        $item = $order->items->first();
        $this->submitReceiveAs($manager, $order, $item->id, 6, self::SIG_A);

        $order->refresh();
        $order->update(['pending_receiver_signed_at' => $order->leader_signed_at->copy()->addSeconds(30)]);
        $since = $order->fresh()->pending_receiver_signed_at->toIso8601String();

        $this->actingAs($approver)
            ->getJson(route('consumables.purchase.signature-status', ['consumablePurchaseOrder' => $order, 'since' => $since]))
            ->assertOk()
            ->assertJsonPath('has_signature', false);

        $order->update(['leader_signed_at' => $order->pending_receiver_signed_at->copy()->addSeconds(30)]);
        $this->actingAs($approver)
            ->getJson(route('consumables.purchase.signature-status', ['consumablePurchaseOrder' => $order, 'since' => $since]))
            ->assertOk()
            ->assertJsonPath('has_signature', true);
    }

    /* =========================================================================
     * 详情页「返回列表」可逆导航：入口列表通过 return_to 指明回跳目标，
     * 详情页（含审批 POST→redirect 后）始终回到正确入口；非法/外站 return_to 回退默认。
     * ========================================================================= */

    /** 带合法 return_to 进入详情：「返回列表」指向该入口。 */
    public function test_show_page_back_button_targets_provided_return_to(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $order = $this->submitOrder($manager);
        $returnTo = route('approvals.consumables');

        $this->actingAs($manager)
            ->get(route('consumables.purchase.show', $order).'?return_to='.urlencode($returnTo))
            ->assertOk()
            ->assertSee($returnTo, false);
    }

    /** 无 return_to 时回退到采购申请列表。 */
    public function test_show_page_back_button_defaults_without_return_to(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $order = $this->submitOrder($manager);

        $this->actingAs($manager)
            ->get(route('consumables.purchase.show', $order))
            ->assertOk()
            ->assertSee(route('consumables.purchase'), false);
    }

    /** 外站 return_to 被忽略（防开放重定向），「返回列表」回退默认。 */
    public function test_show_page_back_button_ignores_foreign_return_to(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $order = $this->submitOrder($manager);

        $this->actingAs($manager)
            ->get(route('consumables.purchase.show', $order).'?return_to=https://evil.example.com/phish')
            ->assertOk()
            ->assertDontSee('evil.example.com', false)
            ->assertSee(route('consumables.purchase'), false);
    }

    /** 审批 POST→redirect 透传 return_to：重定向 Location 仍带 return_to。 */
    public function test_leader_approve_preserves_return_to_in_redirect(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();
        $order = $this->submitOrder($manager);
        $returnTo = route('approvals.consumables');
        $approveUrl = route('consumables.purchase.leader-approve', $order).'?return_to='.urlencode($returnTo);

        $response = $this->actingAs($approver)
            ->post($approveUrl, ['leader_signature_data' => self::SIG_A]);

        $location = $response->headers->get('Location');
        $this->assertNotNull($location);
        $this->assertStringContainsString(route('consumables.purchase.show', $order), $location);
        $this->assertStringContainsString('return_to=', $location);
    }

    /** 审批中心「最近处理的采购单」查看链接带 return_to，回跳到审批-耗材。 */
    public function test_approvals_consumables_handled_link_carries_return_to(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();
        $order = ConsumablePurchaseOrder::create([
            'form_no' => 'HCCG-RTN-001',
            'created_by' => $manager->id,
            'status' => ConsumablePurchaseOrderState::Rejected->value,
        ]);

        $this->actingAs($approver)
            ->get(route('approvals.consumables'))
            ->assertOk()
            ->assertSee($order->form_no, false)
            ->assertSee('return_to='.urlencode(route('approvals.consumables')), false);
    }

    /** 耗材记录-采购记录：查看链接带 return_to（保留当前 tab + 分页）。 */
    public function test_consumable_records_purchases_link_carries_return_to(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $order = $this->submitOrder($manager);
        $recordsUrl = route('consumables.records', ['tab' => 'purchases']);

        $this->actingAs($manager)
            ->get($recordsUrl)
            ->assertOk()
            ->assertSee($order->form_no, false)
            ->assertSee('return_to='.urlencode($recordsUrl), false);
    }

    /** 耗材记录-入库记录：查看链接带 return_to。 */
    public function test_consumable_records_stockins_link_carries_return_to(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();
        $order = $this->submitOrder($manager);
        $this->approveAsLeader($approver, $order); // → LeaderApproved，进入入库记录页签
        $recordsUrl = route('consumables.records', ['tab' => 'stockins']);

        $this->actingAs($manager)
            ->get($recordsUrl)
            ->assertOk()
            ->assertSee($order->form_no, false)
            ->assertSee('return_to='.urlencode($recordsUrl), false);
    }

    /* =========================================================================
     * 入库审批「退回」：主管在入库申请填写有误时，整批退回耗材管理员重新登记。
     * stockin_submitted / discrepancy → leader_approved，清空在途批次与收货人签字，
     * 保留采购审批签字；无在途批次 / 非审批态 / 无权限均被拦截。
     * ========================================================================= */

    /** 退回：stockin_submitted → leader_approved，清空在途批次，不动库存与采购签字。 */
    public function test_return_stockin_clears_pending_and_returns_to_leader_approved(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();
        $consumable = Consumable::factory()->create(['qty' => 0]);
        $order = $this->submitOrder($manager, [['consumable_id' => $consumable->id, 'requested_qty' => 5]]);
        $item = $order->items->first();
        $this->approveAsLeader($approver, $order);

        $this->submitReceiveAs($manager, $order, $item->id, 5, self::SIG_B); // 一致 → stockin_submitted
        $this->assertSame(ConsumablePurchaseOrderState::StockInSubmitted, $order->status);

        $reason = '本次登记型号有误，请核对后重提';
        $this->actingAs($approver)
            ->post(route('consumables.stockin.return', $order), ['return_note' => $reason])
            ->assertRedirect(route('consumables.purchase.show', $order));

        $order->refresh();
        $this->assertSame(ConsumablePurchaseOrderState::LeaderApproved, $order->status);
        $this->assertEmpty($order->pendingStockin());
        $this->assertNull($order->pending_receiver_signature_data);
        $this->assertNull($order->pending_receiver_signed_by);
        // 退回留痕持久化，库存未变动、采购审批签字保留
        $this->assertSame($reason, $order->stockin_return_note);
        $this->assertSame($approver->id, (int) $order->stockin_returned_by);
        $this->assertNotNull($order->stockin_returned_at);
        $this->assertSame(0, (int) $consumable->fresh()->qty);
        $this->assertSame(self::SIG_A, $order->leader_signature_data);
    }

    /** 退回：discrepancy 态也可整批退回，清空在途批次。 */
    public function test_return_stockin_from_discrepancy_clears_batch(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();
        $consumable = Consumable::factory()->create(['qty' => 0]);
        $order = $this->submitOrder($manager, [['consumable_id' => $consumable->id, 'requested_qty' => 5]]);
        $item = $order->items->first();
        $this->approveAsLeader($approver, $order);

        $this->submitReceiveAs($manager, $order, $item->id, 3, self::SIG_B); // 不一致 → stockin_submitted
        $this->actingAs($approver)
            ->post(route('consumables.stockin.approve', $order), ['leader_signature_data' => self::SIG_A]) // 差异未 accept → discrepancy
            ->assertRedirect();
        $order->refresh();
        $this->assertSame(ConsumablePurchaseOrderState::Discrepancy, $order->status);

        $this->actingAs($approver)
            ->post(route('consumables.stockin.return', $order), ['return_note' => '差异数量存疑，请重新核对'])
            ->assertRedirect(route('consumables.purchase.show', $order));

        $order->refresh();
        $this->assertSame(ConsumablePurchaseOrderState::LeaderApproved, $order->status);
        $this->assertEmpty($order->pendingStockin());
    }

    /** 退回后，耗材管理员可重新登记到货并正常审批入库（端到端闭环）。 */
    public function test_return_stockin_then_resubmit_and_approve_completes(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();
        $consumable = Consumable::factory()->create(['qty' => 0]);
        $order = $this->submitOrder($manager, [['consumable_id' => $consumable->id, 'requested_qty' => 5]]);
        $item = $order->items->first();
        $this->approveAsLeader($approver, $order);

        $this->submitReceiveAs($manager, $order, $item->id, 5, self::SIG_B);
        $this->actingAs($approver)
            ->post(route('consumables.stockin.return', $order), ['return_note' => '先退回，稍后重提'])
            ->assertRedirect();

        // 退回后重新登记（数量改 5），无差异免签直接审批通过
        $this->submitReceiveAs($manager, $order->fresh(), $item->id, 5, self::SIG_B);
        $order->refresh();
        $this->assertNull($order->stockin_return_note); // 重新提交后清空退回留痕

        $this->actingAs($approver)
            ->post(route('consumables.stockin.approve', $order), [])
            ->assertRedirect(route('consumables.purchase.show', $order));

        $order->refresh();
        $this->assertSame(ConsumablePurchaseOrderState::Completed, $order->status);
        $this->assertSame(5, (int) $consumable->fresh()->qty);
    }

    /** 无审批权限者调用退回接口 → 403。 */
    public function test_return_stockin_requires_approve_permission(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();
        $consumable = Consumable::factory()->create(['qty' => 0]);
        $order = $this->submitOrder($manager, [['consumable_id' => $consumable->id, 'requested_qty' => 5]]);
        $item = $order->items->first();
        $this->approveAsLeader($approver, $order);
        $this->submitReceiveAs($manager, $order, $item->id, 5, self::SIG_B);

        $this->actingAs($manager)
            ->post(route('consumables.stockin.return', $order))
            ->assertForbidden();
    }

    /** 无在途批次（如 leader_approved）时退回被拦截，状态不变。 */
    public function test_return_stockin_blocked_when_no_pending_batch(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();
        $order = $this->submitOrder($manager);
        $this->approveAsLeader($approver, $order); // → leader_approved，无 pending

        $this->actingAs($approver)
            ->from(route('consumables.purchase.show', $order))
            ->post(route('consumables.stockin.return', $order), ['return_note' => '理由充分但无在途批次'])
            ->assertRedirect(route('consumables.purchase.show', $order))
            ->assertSessionHas('error');

        $this->assertSame(ConsumablePurchaseOrderState::LeaderApproved, $order->fresh()->status);
    }

    /** 退回理由必填（保留非空），已取消字数下限。 */
    public function test_return_stockin_requires_reason_non_empty(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();
        $consumable = Consumable::factory()->create(['qty' => 0]);

        // 缺理由 → 被拦截，状态不变（保留非空限制）
        $orderEmpty = $this->submitOrder($manager, [['consumable_id' => $consumable->id, 'requested_qty' => 5]]);
        $itemEmpty = $orderEmpty->items->first();
        $this->approveAsLeader($approver, $orderEmpty);
        $this->submitReceiveAs($manager, $orderEmpty, $itemEmpty->id, 5, self::SIG_B);
        $this->actingAs($approver)
            ->from(route('consumables.purchase.show', $orderEmpty))
            ->post(route('consumables.stockin.return', $orderEmpty), [])
            ->assertRedirect();
        $this->assertSame(ConsumablePurchaseOrderState::StockInSubmitted, $orderEmpty->fresh()->status);

        // 短理由（4 字）→ 通过，证明已取消字数下限
        $orderShort = $this->submitOrder($manager, [['consumable_id' => $consumable->id, 'requested_qty' => 5]]);
        $itemShort = $orderShort->items->first();
        $this->approveAsLeader($approver, $orderShort);
        $this->submitReceiveAs($manager, $orderShort, $itemShort->id, 5, self::SIG_B);
        $this->actingAs($approver)
            ->from(route('consumables.purchase.show', $orderShort))
            ->post(route('consumables.stockin.return', $orderShort), ['return_note' => 'abcd'])
            ->assertRedirect(route('consumables.purchase.show', $orderShort));
        $this->assertSame(ConsumablePurchaseOrderState::LeaderApproved, $orderShort->fresh()->status);
        $this->assertSame('abcd', $orderShort->fresh()->stockin_return_note);
    }

    /** 退回后，详情页与登记到货页均展示退回理由横幅。 */
    public function test_return_reason_displayed_on_show_and_receive_pages(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();
        $consumable = Consumable::factory()->create(['qty' => 0]);
        $order = $this->submitOrder($manager, [['consumable_id' => $consumable->id, 'requested_qty' => 5]]);
        $item = $order->items->first();
        $this->approveAsLeader($approver, $order);
        $this->submitReceiveAs($manager, $order, $item->id, 5, self::SIG_B);

        $reason = '型号选错了，麻烦作废重登';
        $this->actingAs($approver)
            ->post(route('consumables.stockin.return', $order), ['return_note' => $reason])
            ->assertRedirect();

        $this->actingAs($manager)
            ->get(route('consumables.purchase.show', $order))
            ->assertOk()
            ->assertSee($reason, false);

        $this->actingAs($manager)
            ->get(route('consumables.stockin.receive', $order))
            ->assertOk()
            ->assertSee($reason, false);
    }

    /** 待审批入库时，详情页弹窗渲染「退回」按钮。 */
    public function test_show_page_renders_return_button_for_stockin_approval(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();
        $consumable = Consumable::factory()->create(['qty' => 0]);
        $order = $this->submitOrder($manager, [['consumable_id' => $consumable->id, 'requested_qty' => 5]]);
        $item = $order->items->first();
        $this->approveAsLeader($approver, $order);
        $this->submitReceiveAs($manager, $order, $item->id, 5, self::SIG_B);

        $this->actingAs($approver)
            ->get(route('consumables.purchase.show', $order))
            ->assertOk()
            ->assertSee(route('consumables.stockin.return', $order), false)
            ->assertSee('退回', false);
    }

    /** 退回入库申请后，该单应出现在审批中心「最近处理的采购单」（标记为入库已退回待重提）。 */
    public function test_returned_stockin_order_shown_in_approvals_handled_list(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();
        $consumable = Consumable::factory()->create(['qty' => 0]);
        $order = $this->submitOrder($manager, [['consumable_id' => $consumable->id, 'requested_qty' => 5]]);
        $item = $order->items->first();
        $this->approveAsLeader($approver, $order);
        $this->submitReceiveAs($manager, $order, $item->id, 5, self::SIG_B);

        $this->actingAs($approver)
            ->post(route('consumables.stockin.return', $order), ['return_note' => '型号选错，请作废重登'])
            ->assertRedirect();

        $this->actingAs($approver)
            ->get(route('approvals.consumables'))
            ->assertOk()
            ->assertSee($order->form_no, false)
            ->assertSee('入库已退回（待重提）', false);
    }

    /** 管理员重提入库申请后，留痕被清空，单从「最近处理」移回「待处理」。 */
    public function test_resubmit_after_return_moves_order_from_handled_to_pending(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();
        $consumable = Consumable::factory()->create(['qty' => 0]);
        $order = $this->submitOrder($manager, [['consumable_id' => $consumable->id, 'requested_qty' => 5]]);
        $item = $order->items->first();
        $this->approveAsLeader($approver, $order);
        $this->submitReceiveAs($manager, $order, $item->id, 5, self::SIG_B);

        $this->actingAs($approver)
            ->post(route('consumables.stockin.return', $order), ['return_note' => '先退回重登']);

        // 管理员修改后重新提交 → stockin_submitted，stockin_returned_at 被清空
        $this->submitReceiveAs($manager, $order->fresh(), $item->id, 5, self::SIG_B);
        $this->assertSame(ConsumablePurchaseOrderState::StockInSubmitted, $order->fresh()->status);

        $this->actingAs($approver)
            ->get(route('approvals.consumables'))
            ->assertOk()
            ->assertSee($order->form_no, false)
            ->assertDontSee('入库已退回（待重提）', false);
    }

    /** 部分入库审批（一个型号完结、另一个未入库）后，单仍停留在审批中心「最近处理」。 */
    public function test_partial_stockin_approval_keeps_order_in_approvals_handled_list(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();
        $consumableA = Consumable::factory()->create(['qty' => 0]);
        $consumableB = Consumable::factory()->create(['qty' => 0]);
        $order = $this->submitOrder($manager, [
            ['consumable_id' => $consumableA->id, 'requested_qty' => 5],
            ['consumable_id' => $consumableB->id, 'requested_qty' => 3],
        ]);
        $itemA = $order->items->firstWhere('consumable_id', $consumableA->id);
        $this->approveAsLeader($approver, $order);

        // 只登记并审批型号 A，型号 B 尚未入库 → 部分完结，主单回到 leader_approved
        $this->submitReceiveAs($manager, $order, $itemA->id, 5, self::SIG_B);
        $this->actingAs($approver)
            ->post(route('consumables.stockin.approve', $order), [])
            ->assertRedirect(route('consumables.purchase.show', $order));

        $order->refresh();
        $this->assertSame(ConsumablePurchaseOrderState::LeaderApproved, $order->status);
        $this->assertTrue($itemA->fresh()->isCompleted());
        $this->assertFalse($order->items->firstWhere('consumable_id', $consumableB->id)->isCompleted());

        // 审批中心仍可见（最近处理），不会因 leader_approved 而消失
        $this->actingAs($approver)
            ->get(route('approvals.consumables'))
            ->assertOk()
            ->assertSee($order->form_no, false)
            ->assertSee('已审批（待入库）', false);
    }

    /** 提交一张采购单（默认一行 requested_qty=5）。 */
    private function submitOrder(User $manager, ?array $items = null): ConsumablePurchaseOrder
    {
        $consumable = Consumable::factory()->create(['qty' => 0]);
        $items ??= [['consumable_id' => $consumable->id, 'requested_qty' => 5]];

        $this->actingAs($manager)
            ->post(route('consumables.purchase.store'), ['items' => $items])
            ->assertRedirect();

        return ConsumablePurchaseOrder::latest('id')->firstOrFail();
    }

    /** 主管领导审批通过采购单。 */
    private function approveAsLeader(User $approver, ConsumablePurchaseOrder $order): void
    {
        $this->actingAs($approver)
            ->post(route('consumables.purchase.leader-approve', $order), [
                'leader_signature_data' => self::SIG_A,
            ])->assertRedirect(route('consumables.purchase.show', $order));
    }

    /** 主管领导退回采购单（submitted → returned），并刷新返回。 */
    private function returnOrderByLeader(User $approver, ConsumablePurchaseOrder $order, string $reason = '明细有误，请修改后重新提交'): ConsumablePurchaseOrder
    {
        $this->actingAs($approver)
            ->post(route('consumables.purchase.leader-return', $order), [
                'leader_review_note' => $reason,
            ])->assertRedirect(route('consumables.purchase.show', $order));

        $order->refresh();

        return $order;
    }

    /** 通过手机扫码签名 URL 保存签字（模拟手机端 POST，免登录）。 */
    private function signViaMobile(ConsumablePurchaseOrder $order, User $approver, string $sigB64): void
    {
        $url = URL::temporarySignedRoute('consumables.purchase.mobile-sign.sign', now()->addHours(24), [
            'consumablePurchaseOrder' => $order,
            'approver' => $approver->id,
        ]);

        $this->postJson($url, ['signature_data' => 'data:image/png;base64,'.$sigB64])
            ->assertOk()
            ->assertJson(['status' => 'ok']);
    }

    /** 通过手机扫码签名 URL 保存收货人签字（模拟手机端 POST，免登录）。 */
    private function signReceiverViaMobile(ConsumablePurchaseOrder $order, User $receiver, string $sigB64): void
    {
        $url = URL::temporarySignedRoute('consumables.purchase.mobile-receiver-sign.sign', now()->addHours(24), [
            'consumablePurchaseOrder' => $order,
            'receiver' => $receiver->id,
        ]);

        $this->postJson($url, ['signature_data' => 'data:image/png;base64,'.$sigB64])
            ->assertOk()
            ->assertJson(['status' => 'ok']);
    }
}
