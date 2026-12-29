<?php

namespace Tests\Feature\Consumables;

use App\Actions\ConsumableRequestForm\ApproveConsumableRequestFormAction;
use App\Enums\ConsumableRequestFormState;
use App\Models\Consumable;
use App\Models\ConsumableRequestForm;
use App\Models\User;
use App\Support\SignatureValidator;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use InvalidArgumentException;
use Tests\Support\InteractsWithAuthentication;
use Tests\TestCase;

/**
 * 耗材申请「管理员审批签字」环节。
 *
 * 覆盖：
 *   - 迁移加列
 *   - ApproveAction：无签字拒绝 / 随 approve 传入签字落库 / 已预签字直接通过
 *   - 扫码签字页（signed 路由）：渲染、签写入、状态轮询、非法签名 / 错误状态 / 非审批人 拒绝
 *   - Web 审批详情：二维码展示 + 通过按钮门控
 *   - API review approve：无签 422 / 有签通过
 */
class ConsumableRequestReviewerSignatureTest extends TestCase
{
    use InteractsWithAuthentication;

    /** 1x1 透明 PNG（合法电子签名 fixture）。 */
    private const SIG_A = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';

    /** 申请单审批人：门控为 can('create', Consumable)（与现有 ApprovalController/API 一致）。 */
    private function approver(): User
    {
        return User::factory()->createConsumables()->create();
    }

    public function test_signature_fixture_is_valid(): void
    {
        $this->assertTrue(SignatureValidator::isValid(self::SIG_A));
    }

    public function test_migration_adds_reviewer_signature_columns(): void
    {
        foreach (['reviewer_signature_data', 'reviewer_signed_by', 'reviewer_signed_at'] as $column) {
            $this->assertTrue(Schema::hasColumn('consumable_request_forms', $column), "缺少列 {$column}");
        }
    }

    /* --------------------------------- Action --------------------------------- */

    public function test_approve_without_signature_is_rejected_and_keeps_status(): void
    {
        $approver = $this->approver();
        $form = $this->signedForm();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('审批通过前请先完成管理员电子签字');

        ApproveConsumableRequestFormAction::run($form->fresh(), $approver);

        $this->assertSame(ConsumableRequestFormState::Signed, $form->fresh()->status);
        $this->assertNull($form->fresh()->reviewer_signature_data);
    }

    public function test_approve_with_inline_signature_succeeds_and_persists(): void
    {
        $approver = $this->approver();
        $consumable = Consumable::factory()->create(['qty' => 3]);
        $form = $this->signedForm(consumable: $consumable, assignedQty: 1);

        ApproveConsumableRequestFormAction::run($form->fresh(), $approver, self::SIG_A);

        $form = $form->fresh();
        $this->assertSame(ConsumableRequestFormState::Approved, $form->status);
        $this->assertNotNull($form->reviewer_signature_data);
        $this->assertSame($approver->id, (int) $form->reviewer_signed_by);
        $this->assertNotNull($form->reviewer_signed_at);
        // 库存扣减（签出 1 件，剩余 2）
        $this->assertSame(2, (int) $consumable->fresh()->numRemaining());
    }

    public function test_approve_with_presigned_signature_succeeds_without_inline_sig(): void
    {
        $approver = $this->approver();
        $form = $this->signedForm();
        $form->update([
            'reviewer_signature_data' => self::SIG_A,
            'reviewer_signed_by' => $approver->id,
            'reviewer_signed_at' => now(),
        ]);

        ApproveConsumableRequestFormAction::run($form->fresh(), $approver);

        $this->assertSame(ConsumableRequestFormState::Approved, $form->fresh()->status);
    }

    /**
     * 回归：申请单填写的员工号若已被其他用户占用（users.employee_num 唯一约束），
     * 终审时 syncApplicantProfile 回写档案会触发 1062 → 整个审批事务回滚 → 流程卡死。
     * 修复后应跳过冲突工号的回写，审批正常推进、库存正常扣减，申请人原工号不被覆盖。
     */
    public function test_approve_succeeds_when_form_employee_number_collides_with_another_user(): void
    {
        $approver = $this->approver();
        $consumable = Consumable::factory()->create(['qty' => 3]);

        $applicant = User::factory()->create(['employee_num' => 'W0000001']);
        // 另一个用户占用了 W0000002，申请单却填了这个工号（与申请人本人不符）。
        User::factory()->create(['employee_num' => 'W0000002']);

        $form = $this->signedForm(applicant: $applicant, consumable: $consumable, assignedQty: 1);
        $form->forceFill(['employee_number' => 'W0000002'])->save();

        ApproveConsumableRequestFormAction::run($form->fresh(), $approver, self::SIG_A);

        $form = $form->fresh();
        $this->assertSame(ConsumableRequestFormState::Approved, $form->status, '审批应正常推进');
        $this->assertSame(2, (int) $consumable->fresh()->numRemaining(), '库存应正常扣减');
        $this->assertSame('W0000001', $applicant->fresh()->employee_num, '冲突工号不应覆盖申请人原工号');
    }

    /* ---------------------------- 扫码签字页（signed 路由） ---------------------------- */

    public function test_mobile_sign_writes_reviewer_signature_and_status_polls(): void
    {
        $approver = $this->approver();
        $form = $this->signedForm();
        $params = ['consumable_request_form' => $form->id, 'approver' => $approver->id];
        $showUrl = URL::temporarySignedRoute('consumables.request.mobile-sign.show', now()->addHours(24), $params);
        $signUrl = URL::temporarySignedRoute('consumables.request.mobile-sign.sign', now()->addHours(24), $params);
        $statusUrl = URL::temporarySignedRoute('consumables.request.mobile-sign.status', now()->addHours(24), $params);

        // 签字页渲染
        $this->get($showUrl)->assertOk()->assertSee('管理员审批签字');
        // 签前状态
        $this->getJson($statusUrl)->assertOk()->assertJsonPath('has_signature', false);
        // 提交有效签字
        $this->postJson($signUrl, ['signature_data' => 'data:image/png;base64,'.self::SIG_A])
            ->assertOk()
            ->assertJsonPath('status', 'ok');

        $form = $form->fresh();
        $this->assertNotNull($form->reviewer_signature_data);
        $this->assertSame($approver->id, (int) $form->reviewer_signed_by);
        $this->assertSame(ConsumableRequestFormState::Signed, $form->status, '签字不应改变状态，approve 才推进');
        // 签后状态轮询
        $this->getJson($statusUrl)->assertOk()->assertJsonPath('has_signature', true);
    }

    public function test_mobile_sign_rejects_invalid_sig_wrong_state_and_non_approver(): void
    {
        $approver = $this->approver();
        $form = $this->signedForm();
        $signUrl = URL::temporarySignedRoute('consumables.request.mobile-sign.sign', now()->addHours(24), [
            'consumable_request_form' => $form->id, 'approver' => $approver->id,
        ]);

        // 非法签名
        $this->postJson($signUrl, ['signature_data' => 'data:image/png;base64,NOTPNG'])->assertStatus(422);

        // 错误状态（已通过则不可再签）
        $form->update(['status' => ConsumableRequestFormState::Approved->value]);
        $this->postJson($signUrl, ['signature_data' => 'data:image/png;base64,'.self::SIG_A])->assertStatus(422);

        // 非审批人（用全新 signed 单，避免上面把状态改成 Approved 后命中状态校验 422 而非权限 403）
        $stranger = User::factory()->create();
        $freshForm = $this->signedForm();
        $badUrl = URL::temporarySignedRoute('consumables.request.mobile-sign.sign', now()->addHours(24), [
            'consumable_request_form' => $freshForm->id, 'approver' => $stranger->id,
        ]);
        $this->postJson($badUrl, ['signature_data' => 'data:image/png;base64,'.self::SIG_A])->assertStatus(403);
    }

    /* ------------------------------ Web 审批详情门控 ------------------------------ */

    public function test_web_approval_detail_gates_approve_button_on_signature(): void
    {
        $approver = $this->approver();
        $form = $this->signedForm();
        $approveAction = route('approvals.consumable-request-forms.action', [$form, 'approve']);

        // 未签字：二维码区展示，通过按钮禁用，无可用的通过表单
        $html = $this->actingAs($approver)
            ->get(route('approvals.consumable-request-forms.show', $form))
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString('管理员审批签字', $html);
        $this->assertStringContainsString('通过（请先签字）', $html);
        $this->assertStringNotContainsString("action=\"{$approveAction}\"", $html);

        // 已签字：通过表单可用
        $form->update([
            'reviewer_signature_data' => self::SIG_A,
            'reviewer_signed_by' => $approver->id,
            'reviewer_signed_at' => now(),
        ]);
        $html2 = $this->actingAs($approver)
            ->get(route('approvals.consumable-request-forms.show', $form))
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString("action=\"{$approveAction}\"", $html2);
        $this->assertStringNotContainsString('通过（请先签字）', $html2);
    }

    /* --------------------------------- API --------------------------------- */

    public function test_api_approve_requires_signature_then_succeeds_with_one(): void
    {
        $approver = $this->approver();
        $consumable = Consumable::factory()->create(['qty' => 3]);
        $form = $this->signedForm(consumable: $consumable, assignedQty: 1);

        // 无签字 → 422，状态不变、库存不动
        $this->actingAsForApi($approver)
            ->postJson(route('api.consumable-request-forms.review', $form), ['action' => 'approve'])
            ->assertStatus(422);
        $this->assertSame(ConsumableRequestFormState::Signed, $form->fresh()->status);
        $this->assertSame(3, (int) $consumable->fresh()->numRemaining());

        // 有签字 → 成功
        $this->actingAsForApi($approver)
            ->postJson(route('api.consumable-request-forms.review', $form), [
                'action' => 'approve',
                'reviewer_signature_data' => 'data:image/png;base64,'.self::SIG_A,
            ])
            ->assertStatus(200);
        $this->assertSame(ConsumableRequestFormState::Approved, $form->fresh()->status);
        $this->assertSame(2, (int) $consumable->fresh()->numRemaining());
    }

    /* -------------------------------- 辅助 -------------------------------- */

    /**
     * 造一个「已签字 / 待终审」状态的申请单（绕过前面流程，直接测终审环节）。
     */
    private function signedForm(?User $applicant = null, ?Consumable $consumable = null, int $assignedQty = 0): ConsumableRequestForm
    {
        $applicant ??= User::factory()->create();
        // 始终提供一个耗材：requested_category_id 为 NOT NULL，且为分配/库存扣减提供目标。
        $consumable ??= Consumable::factory()->create();

        return ConsumableRequestForm::create([
            'form_no' => 'RF-'.strtoupper(uniqid()),
            'user_id' => $applicant->id,
            'applicant_name' => trim(($applicant->first_name ?? '').' '.($applicant->last_name ?? '')),
            'department' => '测试部',
            'employee_number' => 'E'.random_int(1000, 9999),
            'requested_category_id' => $consumable->category_id,
            'requested_category_name' => $consumable->category?->name ?? '测试耗材',
            'requested_quantity' => 1,
            'assigned_consumable_id' => $assignedQty > 0 ? $consumable->id : null,
            'assigned_consumable_name' => $assignedQty > 0 ? $consumable->name : null,
            'assigned_quantity' => $assignedQty,
            'status' => ConsumableRequestFormState::Signed->value,
        ]);
    }
}
