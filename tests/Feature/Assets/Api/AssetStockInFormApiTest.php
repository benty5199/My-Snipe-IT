<?php

namespace Tests\Feature\Assets\Api;

use App\Enums\AssetRequestFormState;
use App\Enums\AssetStockInFormState;
use App\Models\Asset;
use App\Models\AssetModel;
use App\Models\AssetRequestForm;
use App\Models\AssetStockInForm;
use App\Models\Statuslabel;
use App\Models\User;
use Tests\TestCase;

/**
 * 资产入库申请单 API（App 端审批）。
 *
 * 覆盖：待审列表权限与过滤、pending-count 含 stockin_count、详情自动标记已查看、
 * 审批通过生成资产、禁止自审、退回必填意见。
 */
class AssetStockInFormApiTest extends TestCase
{
    private function approver(): User
    {
        return User::factory()->createAssets()->create();
    }

    private function submitter(): User
    {
        // 入库提交也复用 assets.create 权限。
        return User::factory()->createAssets()->create();
    }

    /**
     * 走 Web 单个入库提交流程，构造一张数据完整的 submitted 入库单（approve 可生成资产）。
     */
    private function submitStockInForm(User $submitter, string $tag): AssetStockInForm
    {
        $model = AssetModel::factory()->create();
        $status = Statuslabel::factory()->create([
            'name' => '可部署-'.uniqid(),
            'deployable' => 1,
            'pending' => 0,
            'archived' => 0,
        ]);

        $this->actingAs($submitter)
            ->post(route('assets.stockin.store'), [
                'asset_tag' => $tag,
                'name' => '入库测试资产',
                'category_id' => $model->category_id,
                'model_id' => $model->id,
                'status_id' => $status->id,
                'serial' => 'SN-'.$tag,
            ])
            ->assertSessionHasNoErrors();

        return AssetStockInForm::query()->latest('id')->firstOrFail();
    }

    public function test_pending_requires_asset_create_permission(): void
    {
        $this->actingAsForApi(User::factory()->create())
            ->getJson(route('api.asset-stock-in-forms.pending'))
            ->assertForbidden();
    }

    public function test_pending_lists_only_awaiting_admin_forms(): void
    {
        $approver = $this->approver();
        $submitter = $this->submitter();

        $awaiting = $this->submitStockInForm($submitter, 'TAG-AWAIT-'.uniqid());
        $done = $this->submitStockInForm($submitter, 'TAG-DONE-'.uniqid());
        $done->update(['status' => AssetStockInFormState::Approved->value]);

        $response = $this->actingAsForApi($approver)
            ->getJson(route('api.asset-stock-in-forms.pending'))
            ->assertOk();

        $ids = collect($response->json('payload.rows'))->pluck('id');
        $this->assertContains($awaiting->id, $ids->all());
        $this->assertNotContains($done->id, $ids->all());
        $this->assertSame(1, $response->json('payload.total'));
    }

    public function test_pending_count_exposes_stockin_count(): void
    {
        $approver = $this->approver();
        $this->submitStockInForm($this->submitter(), 'TAG-COUNT-'.uniqid());

        $response = $this->actingAsForApi($approver)
            ->getJson(route('api.asset-request-forms.pending-count'))
            ->assertOk();

        $payload = $response->json('payload');
        $this->assertArrayHasKey('stockin_count', $payload);
        $this->assertGreaterThanOrEqual(1, $payload['stockin_count']);
        $this->assertSame(
            $payload['request_count'] + $payload['return_count'] + $payload['stockin_count'],
            $payload['total']
        );
    }

    public function test_show_marks_submitted_as_viewed_for_approver(): void
    {
        $approver = $this->approver();
        $form = $this->submitStockInForm($this->submitter(), 'TAG-SHOW-'.uniqid());
        $this->assertSame(AssetStockInFormState::Submitted, $form->fresh()->status);

        $this->actingAsForApi($approver)
            ->getJson(route('api.asset-stock-in-forms.show', $form))
            ->assertOk();

        $this->assertSame(AssetStockInFormState::Viewed, $form->fresh()->status);
        // ViewAssetStockInFormAction 仅推进状态，不记录审批人（查看非审批动作，与 Web 端一致）。
    }

    public function test_review_approve_generates_assets(): void
    {
        $approver = $this->approver();
        $form = $this->submitStockInForm($this->submitter(), 'TAG-APPROVE-'.uniqid());
        $before = Asset::count();

        $this->actingAsForApi($approver)
            ->postJson(route('api.asset-stock-in-forms.review', $form), [
                'action' => 'approve',
            ])
            ->assertOk();

        $form = $form->fresh();
        $this->assertSame(AssetStockInFormState::Approved, $form->status);
        $this->assertSame($before + 1, Asset::count());
        $this->assertNotNull($form->items->first()->asset_id);
    }

    public function test_review_forbids_self_approval(): void
    {
        $submitter = $this->submitter();
        $form = $this->submitStockInForm($submitter, 'TAG-SELF-'.uniqid());

        $this->actingAsForApi($submitter)
            ->postJson(route('api.asset-stock-in-forms.review', $form), [
                'action' => 'approve',
            ])
            ->assertForbidden();

        $this->assertSame(AssetStockInFormState::Submitted, $form->fresh()->status);
    }

    public function test_review_return_requires_review_note(): void
    {
        $approver = $this->approver();
        $form = $this->submitStockInForm($this->submitter(), 'TAG-RETURN-'.uniqid());

        $response = $this->actingAsForApi($approver)
            ->postJson(route('api.asset-stock-in-forms.review', $form), [
                'action' => 'return',
            ]);

        // 项目约定：API 验证失败返回 HTTP 200，body 中 status=error（见 App\Exceptions\Handler::invalidJson）。
        $response->assertStatus(200)
            ->assertJsonPath('status', 'error')
            ->assertJsonPath('messages.review_note', ['The review note field is required.']);

        $this->assertSame(AssetStockInFormState::Submitted, $form->fresh()->status);
    }

    /* ---------------------- 角标：pending-count 口径 ---------------------- */

    /**
     * 普通员工（无 assets.create 权限）也必须拿到自己的申请待办角标：
     * 领用单 assigned（待我签字）/ returned（待我修改重提）+ 退还单 returned（待我修改重提）。
     * 旧实现直接 403，导致普通员工环境下资产角标恒为 0。
     */
    public function test_pending_count_reports_applicant_todo_for_non_manager(): void
    {
        $applicant = User::factory()->create();
        $other = User::factory()->create();

        AssetRequestForm::factory()->for($applicant)->create(['status' => AssetRequestFormState::Assigned->value]);
        AssetRequestForm::factory()->for($applicant)->returned()->create();
        \App\Models\AssetReturnForm::factory()->for($applicant)->create(['status' => \App\Enums\AssetReturnFormState::Returned->value]);
        // 他人的审批侧单据不应计入我的待办
        AssetRequestForm::factory()->for($other)->submitted()->create();
        \App\Models\AssetReturnForm::factory()->for($other)->submitted()->create();

        $this->actingAsForApi($applicant)
            ->getJson(route('api.asset-request-forms.pending-count'))
            ->assertOk()
            ->assertJsonPath('payload.my_request_todo_count', 2)
            ->assertJsonPath('payload.my_return_todo_count', 1)
            ->assertJsonPath('payload.request_count', 0)
            ->assertJsonPath('payload.return_count', 0)
            ->assertJsonPath('payload.total', 0);
    }

    /**
     * 资产管理员同时拿到审批侧待办与自己的申请待办，两个口径互不污染
     * （total 仍只表示审批侧合计，供审批页角标沿用）。
     */
    public function test_pending_count_separates_admin_lane_and_my_todo_for_manager(): void
    {
        $manager = $this->approver();
        $other = User::factory()->create();

        AssetRequestForm::factory()->for($other)->submitted()->create();
        \App\Models\AssetReturnForm::factory()->for($other)->submitted()->create();
        AssetRequestForm::factory()->for($manager)->create(['status' => AssetRequestFormState::Assigned->value]);
        \App\Models\AssetReturnForm::factory()->for($manager)->create(['status' => \App\Enums\AssetReturnFormState::Returned->value]);

        $response = $this->actingAsForApi($manager)
            ->getJson(route('api.asset-request-forms.pending-count'))
            ->assertOk();

        $payload = $response->json('payload');
        $this->assertGreaterThanOrEqual(1, $payload['request_count']);
        $this->assertGreaterThanOrEqual(1, $payload['return_count']);
        $this->assertSame(1, $payload['my_request_todo_count']);
        $this->assertSame(1, $payload['my_return_todo_count']);
        $this->assertSame(
            $payload['request_count'] + $payload['return_count'] + $payload['stockin_count'],
            $payload['total'],
            'total 必须只等于审批侧合计，不能混入申请侧待办'
        );
    }
}
