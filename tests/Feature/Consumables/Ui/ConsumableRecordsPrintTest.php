<?php

namespace Tests\Feature\Consumables\Ui;

use App\Enums\ConsumableRequestFormState;
use App\Models\ConsumableRequestForm;
use App\Models\User;
use Tests\TestCase;

/**
 * 耗材记录 → 申请记录打印：入口按钮、范围选择页、打印预览（含签名与主管签字位）。
 */
class ConsumableRecordsPrintTest extends TestCase
{
    private function privilegedUser(): User
    {
        return User::factory()->createConsumables()->create();
    }

    private function makeForm(User $applicant, array $overrides = []): ConsumableRequestForm
    {
        return ConsumableRequestForm::create(array_merge([
            'form_no' => 'RF-'.strtoupper(uniqid()),
            'user_id' => $applicant->id,
            'applicant_name' => trim(($applicant->first_name ?? '').' '.($applicant->last_name ?? '')),
            'department' => '体系数字化',
            'employee_number' => 'W'.random_int(100000, 999999),
            'requested_category_name' => '色带架',
            'requested_quantity' => 2,
            'assigned_consumable_name' => 'N705/P8西文加长色带',
            'assigned_quantity' => 2,
            'status' => ConsumableRequestFormState::Approved->value,
            'signature_data' => 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
            'reviewer_signature_data' => 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
        ], $overrides));
    }

    public function test_print_entry_is_shown_only_on_requests_tab(): void
    {
        $user = $this->privilegedUser();

        $this->actingAs($user)
            ->get(route('consumables.records', ['tab' => 'requests']))
            ->assertOk()
            ->assertSee(route('consumables.records.print'), false);

        $this->actingAs($user)
            ->get(route('consumables.records', ['tab' => 'purchases']))
            ->assertOk()
            ->assertDontSee(route('consumables.records.print'), false);
    }

    public function test_print_range_page_renders_and_prefills_current_filters(): void
    {
        $this->actingAs($this->privilegedUser())
            ->get(route('consumables.records.print', ['department' => '体系数字化']))
            ->assertOk()
            ->assertSee('打印耗材申请记录')
            ->assertSee('生成打印预览')
            ->assertSee('value="体系数字化"', false);
    }

    public function test_preview_renders_columns_signatures_and_supervisor_signature_line(): void
    {
        $applicant = User::factory()->create();
        $form = $this->makeForm($applicant);

        $this->actingAs($this->privilegedUser())
            ->get(route('consumables.records.print.preview'))
            ->assertOk()
            ->assertSee('申请单编号')
            ->assertSee('申请人签名')
            ->assertSee('审批人签名')
            ->assertSee('提交时间')
            ->assertSee($form->form_no)
            ->assertSee('data:image/png;base64,', false)
            ->assertSee('主管负责人签字：');
    }

    public function test_preview_is_scoped_to_own_forms_for_non_privileged_user(): void
    {
        $mine = User::factory()->create();
        $other = User::factory()->create();

        $ownForm = $this->makeForm($mine);
        $othersForm = $this->makeForm($other);

        $this->actingAs($mine)
            ->get(route('consumables.records.print.preview'))
            ->assertOk()
            ->assertSee($ownForm->form_no)
            ->assertDontSee($othersForm->form_no);
    }

    public function test_preview_applies_date_range_filter(): void
    {
        $user = $this->privilegedUser();

        $inside = $this->makeForm($user);
        $inside->forceFill(['created_at' => '2026-04-10 10:00:00'])->save();

        $outside = $this->makeForm($user);
        $outside->forceFill(['created_at' => '2026-05-10 10:00:00'])->save();

        $this->actingAs($user)
            ->get(route('consumables.records.print.preview', [
                'date_start' => '2026-04-01',
                'date_end' => '2026-04-30',
            ]))
            ->assertOk()
            ->assertSee($inside->form_no)
            ->assertDontSee($outside->form_no);
    }
}
