<?php

namespace Tests\Feature\Consumables\Api;

use App\Actions\ConsumablePurchase\LeaderApprovePurchaseOrderAction;
use App\Actions\ConsumablePurchase\SubmitPurchaseOrderAction;
use App\Enums\ConsumablePurchaseOrderState;
use App\Models\Consumable;
use App\Models\ConsumablePurchaseOrder;
use App\Models\User;
use App\Support\SignatureValidator;
use Tests\Support\InteractsWithAuthentication;
use Tests\TestCase;

/**
 * 耗材采购入库（App / API）Feature 测试。
 *
 * 覆盖：列表 scope 权限与筛选、详情结构、到货登记签字校验、采购审批签字/退回/驳回、
 * 入库审批两逻辑（免签 / 差异签字）、入库退回、跨端状态共用。
 * 被测对象是新增的 Api\ConsumablePurchaseController；造单前置复用现有 Action（非被测对象），
 * 不走 Web 路由，避免同方法内 web SessionGuard 与 api TokenGuard 混用触发 AuthenticateSession 异常。
 */
class ConsumablePurchaseApiTest extends TestCase
{
    use InteractsWithAuthentication;

    /** 1x1 透明 PNG（合法电子签名 fixture A）。 */
    private const SIG_A = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';

    /** 1x1 红色像素 PNG（合法电子签名 fixture B）。 */
    private const SIG_B = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    private const BASE = '/api/v1/consumable-purchases';

    public function test_signature_fixtures_are_valid(): void
    {
        $this->assertTrue(SignatureValidator::isValid(self::SIG_A));
        $this->assertTrue(SignatureValidator::isValid(self::SIG_B));
    }

    /* ------------------------------- 角标与列表 ------------------------------- */

    public function test_pending_count_requires_approve_permission(): void
    {
        $this->actingAsForApi(User::factory()->create())
            ->getJson(self::BASE.'/pending-count')
            ->assertStatus(403);

        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();
        $this->submitOrder($manager);

        $this->actingAsForApi($approver)
            ->getJson(self::BASE.'/pending-count')
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('payload.total', 1);
    }

    public function test_stockin_count_lists_unfinished_for_manager_and_forbidden_for_stranger(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();
        $this->approvedOrderForStockIn($manager, $approver); // leader_approved，属于 unfinished

        $this->actingAsForApi($manager)
            ->getJson(self::BASE.'/stockin-count')
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('payload.total', 1);

        // 无关普通用户无权访问入库待办计数
        $this->actingAsForApi(User::factory()->create())
            ->getJson(self::BASE.'/stockin-count')
            ->assertStatus(403);
    }

    public function test_index_scope_stockin_lists_unfinished_for_manager(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();
        $order = $this->approvedOrderForStockIn($manager, $approver);

        $this->actingAsForApi($manager)
            ->getJson(self::BASE.'?scope=stockin')
            ->assertOk()
            ->assertJsonPath('payload.total', 1)
            ->assertJsonPath('payload.rows.0.form_no', $order->form_no)
            ->assertJsonPath('payload.rows.0.status', ConsumablePurchaseOrderState::LeaderApproved->value);

        // 无关普通用户无权访问可入库列表
        $this->actingAsForApi(User::factory()->create())
            ->getJson(self::BASE.'?scope=stockin')
            ->assertStatus(403);
    }

    public function test_index_scope_pending_lists_awaiting_leader_for_approver_only(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();
        $this->submitOrder($manager); // submitted

        // 耗材管理员（非审批人）不能看待审批列表
        $this->actingAsForApi($manager)
            ->getJson(self::BASE.'?scope=pending')
            ->assertStatus(403);

        $this->actingAsForApi($approver)
            ->getJson(self::BASE.'?scope=pending')
            ->assertOk()
            ->assertJsonPath('payload.total', 1)
            ->assertJsonPath('payload.rows.0.status', ConsumablePurchaseOrderState::Submitted->value);
    }

    public function test_index_scope_mine_filters_by_creator(): void
    {
        $managerA = User::factory()->createConsumables()->create();
        $managerB = User::factory()->createConsumables()->create();
        $this->submitOrder($managerA);

        $this->actingAsForApi($managerA)
            ->getJson(self::BASE.'?scope=mine')
            ->assertOk()
            ->assertJsonPath('payload.total', 1);

        $this->actingAsForApi($managerB)
            ->getJson(self::BASE.'?scope=mine')
            ->assertOk()
            ->assertJsonPath('payload.total', 0);
    }

    /* -------------------------------- 详情 -------------------------------- */

    public function test_show_returns_detail_structure(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();
        $consumable = Consumable::factory()->create(['qty' => 0]);
        $order = $this->approvedOrderForStockIn($manager, $approver, [['consumable_id' => $consumable->id, 'requested_qty' => 10]]);

        $this->actingAsForApi($approver)
            ->getJson(self::BASE.'/'.$order->id)
            ->assertOk()
            ->assertJsonPath('payload.form_no', $order->form_no)
            ->assertJsonPath('payload.status', ConsumablePurchaseOrderState::LeaderApproved->value)
            ->assertJsonPath('payload.items.0.requested_qty', 10)
            ->assertJsonPath('payload.items.0.remaining_qty', 10)
            ->assertJsonPath('payload.pending_stockin', [])
            ->assertJsonPath('payload.pending_stockin_has_discrepancy', false);
    }

    public function test_show_items_include_consumable_name_snapshot(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();
        $consumable = Consumable::factory()->create(['qty' => 0]);
        $order = $this->approvedOrderForStockIn($manager, $approver, [['consumable_id' => $consumable->id, 'requested_qty' => 10]]);

        // 回归：items[].name 必须取建单快照 consumable_name（曾误取 $item->name 恒为 null，导致 App 显示 #id）。
        $this->actingAsForApi($approver)
            ->getJson(self::BASE.'/'.$order->id)
            ->assertOk()
            ->assertJsonPath('payload.items.0.name', $consumable->name);
    }

    public function test_show_forbidden_for_unrelated_user(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $order = $this->submitOrder($manager);

        $other = User::factory()->create();
        $this->actingAsForApi($other)
            ->getJson(self::BASE.'/'.$order->id)
            ->assertStatus(403);
    }

    /* ------------------------------ 到货登记 ------------------------------ */

    public function test_submit_stockin_requires_receiver_signature(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();
        $order = $this->approvedOrderForStockIn($manager, $approver);
        $item = $order->items->first();

        $this->actingAsForApi($manager)
            ->postJson(self::BASE.'/'.$order->id.'/stockin', [
                'lines' => [$item->id],
                'qty' => [$item->id => 5],
                // 不传 receiver_signature_data，且无在途手机签字
            ])
            ->assertStatus(422)
            ->assertJsonPath('status', 'error');

        $this->assertSame(ConsumablePurchaseOrderState::LeaderApproved, $order->refresh()->status);
    }

    public function test_submit_stockin_succeeds_with_signature(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();
        $consumable = Consumable::factory()->create(['qty' => 0]);
        $order = $this->approvedOrderForStockIn($manager, $approver, [['consumable_id' => $consumable->id, 'requested_qty' => 10]]);
        $item = $order->items->first();

        $this->actingAsForApi($manager)
            ->postJson(self::BASE.'/'.$order->id.'/stockin', [
                'lines' => [$item->id],
                'qty' => [$item->id => 10],
                'receiver_signature_data' => self::SIG_A,
            ])
            ->assertOk()
            ->assertJsonPath('payload.status', ConsumablePurchaseOrderState::StockInSubmitted->value)
            ->assertJsonPath('payload.pending_stockin.0.qty', 10);

        // 提交后库存尚未变化（审批通过才回写）
        $this->assertSame(0, (int) $consumable->fresh()->qty);
    }

    public function test_submit_stockin_forbidden_without_create_permission(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();
        $order = $this->approvedOrderForStockIn($manager, $approver);
        $item = $order->items->first();

        $stranger = User::factory()->create();
        $this->actingAsForApi($stranger)
            ->postJson(self::BASE.'/'.$order->id.'/stockin', [
                'lines' => [$item->id],
                'qty' => [$item->id => 5],
            ])
            ->assertStatus(403);
    }

    /* --------------------------- 采购审批（主管） --------------------------- */

    public function test_leader_approve_requires_signature_when_none_stored(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $order = $this->submitOrder($manager); // submitted，无已存签字
        $approver = User::factory()->consumablePurchaseApprover()->create();

        $this->actingAsForApi($approver)
            ->postJson(self::BASE.'/'.$order->id.'/leader-approve', [])
            ->assertStatus(422);

        $this->assertSame(ConsumablePurchaseOrderState::Submitted, $order->refresh()->status);
    }

    public function test_leader_approve_succeeds_with_signature(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $order = $this->submitOrder($manager);
        $approver = User::factory()->consumablePurchaseApprover()->create();

        $this->actingAsForApi($approver)
            ->postJson(self::BASE.'/'.$order->id.'/leader-approve', [
                'leader_signature_data' => self::SIG_A,
                'leader_review_note' => '同意采购',
            ])
            ->assertOk()
            ->assertJsonPath('payload.status', ConsumablePurchaseOrderState::LeaderApproved->value);

        $this->assertSame($approver->id, (int) $order->refresh()->leader_signed_by);
    }

    public function test_leader_return_requires_note_non_empty(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $order = $this->submitOrder($manager);
        $approver = User::factory()->consumablePurchaseApprover()->create();

        // 空理由 → 校验失败（保留非空限制）。项目约定：校验错误返回 HTTP 200 + status=error。
        $response = $this->actingAsForApi($approver)
            ->postJson(self::BASE.'/'.$order->id.'/leader-return', ['leader_review_note' => ''])
            ->assertOk()
            ->assertStatusMessageIs('error')
            ->json();
        $this->assertNotEmpty($response['messages']['leader_review_note'] ?? []);
        $this->assertSame(ConsumablePurchaseOrderState::Submitted, $order->refresh()->status);

        // 短理由（1 字）→ 通过，证明已取消字数下限（仅保留非空）。
        $this->actingAsForApi($approver)
            ->postJson(self::BASE.'/'.$order->id.'/leader-return', ['leader_review_note' => '短'])
            ->assertOk()
            ->assertJsonPath('payload.status', ConsumablePurchaseOrderState::Returned->value);
    }

    public function test_leader_return_and_reject_succeed(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();

        // 退回
        $returned = $this->submitOrder($manager);
        $this->actingAsForApi($approver)
            ->postJson(self::BASE.'/'.$returned->id.'/leader-return', ['leader_review_note' => '明细有误请修改'])
            ->assertOk()
            ->assertJsonPath('payload.status', ConsumablePurchaseOrderState::Returned->value);

        // 驳回
        $rejected = $this->submitOrder($manager);
        $this->actingAsForApi($approver)
            ->postJson(self::BASE.'/'.$rejected->id.'/leader-reject', ['leader_review_note' => '不再采购'])
            ->assertOk()
            ->assertJsonPath('payload.status', ConsumablePurchaseOrderState::Rejected->value);
    }

    /* --------------------------- 入库审批（主管） --------------------------- */

    public function test_approve_stockin_no_signature_when_qty_matches(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();
        $consumable = Consumable::factory()->create(['qty' => 0]);
        $order = $this->approvedOrderForStockIn($manager, $approver, [['consumable_id' => $consumable->id, 'requested_qty' => 10]]);
        $item = $order->items->first();
        $this->submitStockInViaApi($manager, $order, $item->id, 10); // 到货 10 == 要货 10

        // 不传 leader_signature_data：无差异应免签直批
        $this->actingAsForApi($approver)
            ->postJson(self::BASE.'/'.$order->id.'/approve-stockin', ['accept_actual' => 1])
            ->assertOk()
            ->assertJsonPath('payload.status', ConsumablePurchaseOrderState::Completed->value);

        // 库存回写
        $this->assertSame(10, (int) $consumable->fresh()->qty);
    }

    public function test_approve_stockin_requires_signature_when_discrepancy(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();
        $consumable = Consumable::factory()->create(['qty' => 0]);
        $order = $this->approvedOrderForStockIn($manager, $approver, [['consumable_id' => $consumable->id, 'requested_qty' => 10]]);
        $item = $order->items->first();
        $this->submitStockInViaApi($manager, $order, $item->id, 6); // 到货 6 ≠ 要货 10

        // 差异 + accept_actual=1 但未签字 → 拒绝
        $this->actingAsForApi($approver)
            ->postJson(self::BASE.'/'.$order->id.'/approve-stockin', ['accept_actual' => 1])
            ->assertStatus(422);

        $this->assertSame(ConsumablePurchaseOrderState::StockInSubmitted, $order->refresh()->status);

        // 差异 + 未勾选 accept_actual → 转 discrepancy，库存不变
        $this->actingAsForApi($approver)
            ->postJson(self::BASE.'/'.$order->id.'/approve-stockin', ['accept_actual' => 0, 'leader_signature_data' => self::SIG_A])
            ->assertOk()
            ->assertJsonPath('payload.status', ConsumablePurchaseOrderState::Discrepancy->value);

        $this->assertSame(0, (int) $consumable->fresh()->qty);
    }

    public function test_approve_stockin_discrepancy_confirms_actual_with_signature(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();
        $consumable = Consumable::factory()->create(['qty' => 0]);
        $order = $this->approvedOrderForStockIn($manager, $approver, [['consumable_id' => $consumable->id, 'requested_qty' => 10]]);
        $item = $order->items->first();
        $this->submitStockInViaApi($manager, $order, $item->id, 6);

        // 差异 + accept_actual=1 + 主管签字 → 按实际 6 完结，库存 +6
        $this->actingAsForApi($approver)
            ->postJson(self::BASE.'/'.$order->id.'/approve-stockin', [
                'accept_actual' => 1,
                'leader_signature_data' => self::SIG_B,
            ])
            ->assertOk()
            ->assertJsonPath('payload.status', ConsumablePurchaseOrderState::Completed->value)
            ->assertJsonPath('payload.pending_stockin_has_discrepancy', false);

        $this->assertSame(6, (int) $consumable->fresh()->qty);
        $this->assertTrue($order->fresh()->items->first()->isCompleted());
    }

    public function test_return_stockin_clears_pending_batch(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();
        $consumable = Consumable::factory()->create(['qty' => 0]);
        $order = $this->approvedOrderForStockIn($manager, $approver, [['consumable_id' => $consumable->id, 'requested_qty' => 10]]);
        $item = $order->items->first();
        $this->submitStockInViaApi($manager, $order, $item->id, 6); // stockin_submitted

        // 空理由 → 校验失败（HTTP 200 + status=error），不产生状态变更（保留非空限制）
        $response = $this->actingAsForApi($approver)
            ->postJson(self::BASE.'/'.$order->id.'/return-stockin', ['return_note' => ''])
            ->assertOk()
            ->assertStatusMessageIs('error')
            ->json();
        $this->assertNotEmpty($response['messages']['return_note'] ?? []);
        $this->assertSame(ConsumablePurchaseOrderState::StockInSubmitted, $order->refresh()->status);

        // 正常退回 → 清空在途，回到 leader_approved
        $this->actingAsForApi($approver)
            ->postJson(self::BASE.'/'.$order->id.'/return-stockin', ['return_note' => '数量填写有误，请重新登记'])
            ->assertOk()
            ->assertJsonPath('payload.status', ConsumablePurchaseOrderState::LeaderApproved->value)
            ->assertJsonPath('payload.pending_stockin', [])
            ->assertJsonPath('payload.has_stockin_return', true);

        $this->assertSame(0, (int) $consumable->fresh()->qty);
    }

    public function test_return_stockin_accepts_short_note(): void
    {
        $manager = User::factory()->createConsumables()->create();
        $approver = User::factory()->consumablePurchaseApprover()->create();
        $consumable = Consumable::factory()->create(['qty' => 0]);
        $order = $this->approvedOrderForStockIn($manager, $approver, [['consumable_id' => $consumable->id, 'requested_qty' => 10]]);
        $item = $order->items->first();
        $this->submitStockInViaApi($manager, $order, $item->id, 6); // stockin_submitted

        // 短理由（1 字）→ 通过，证明已取消字数下限（仅保留非空）。
        $this->actingAsForApi($approver)
            ->postJson(self::BASE.'/'.$order->id.'/return-stockin', ['return_note' => '短'])
            ->assertOk()
            ->assertJsonPath('payload.status', ConsumablePurchaseOrderState::LeaderApproved->value);
    }

    /* ------------------------------- 辅助 ------------------------------- */

    /** 走 App API 提交到货登记（带收货人签字）。 */
    private function submitStockInViaApi(User $manager, ConsumablePurchaseOrder $order, int $itemId, int $qty): void
    {
        $this->actingAsForApi($manager)
            ->postJson(self::BASE.'/'.$order->id.'/stockin', [
                'lines' => [$itemId],
                'qty' => [$itemId => $qty],
                'receiver_signature_data' => self::SIG_A,
            ])->assertOk();
        $order->refresh();
    }

    /**
     * 提交一张采购单（默认一行 requested_qty=5）。
     *
     * 直接复用 SubmitPurchaseOrderAction 造前置数据，不走 Web 路由：
     * 本测试全程用 api TokenGuard（actingAsForApi），若在同方法内触发 web SessionGuard，
     * AuthenticateSession 中间件会对 TokenGuard 调用 viaRemember() 抛 BadMethodCallException。
     *
     * @param  array<int, array{consumable_id:int, requested_qty:int}>|null  $items
     */
    private function submitOrder(User $manager, ?array $items = null): ConsumablePurchaseOrder
    {
        $consumable = Consumable::factory()->create(['qty' => 0]);
        $items ??= [['consumable_id' => $consumable->id, 'requested_qty' => 5]];

        return SubmitPurchaseOrderAction::run($items, null, $manager->id, $manager->company_id);
    }

    /**
     * 造一张已审批通过、待入库的采购单（含主管签字）。
     *
     * 复用 LeaderApprovePurchaseOrderAction 直接推进到 leader_approved，避免走 Web 路由。
     *
     * @param  array<int, array{consumable_id:int, requested_qty:int}>|null  $items
     */
    private function approvedOrderForStockIn(User $manager, User $approver, ?array $items = null): ConsumablePurchaseOrder
    {
        $order = $this->submitOrder($manager, $items);

        LeaderApprovePurchaseOrderAction::run($order, $approver->id, self::SIG_A, null);

        return $order->fresh()->load('items');
    }
}
