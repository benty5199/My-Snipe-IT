<?php

namespace Tests\Unit\Services;

use App\Enums\AssetStockInFormState;
use App\Models\AssetStockInForm;
use App\Models\User;
use App\Services\PendingApprovalService;
use Tests\TestCase;

class PendingApprovalServiceTest extends TestCase
{
    private function makeStockInForm(User $user, AssetStockInFormState $status): AssetStockInForm
    {
        return AssetStockInForm::create([
            'form_no' => 'RK-'.strtoupper(uniqid()),
            'type' => AssetStockInForm::TYPE_SINGLE,
            'status' => $status,
            'created_by' => $user->id,
            'submitted_at' => now(),
            'item_count' => 1,
        ]);
    }

    public function test_user_without_approve_permission_gets_no_sections(): void
    {
        $user = User::factory()->create();
        $this->makeStockInForm($user, AssetStockInFormState::Submitted);

        $this->assertSame([], PendingApprovalService::sectionsFor($user));
    }

    public function test_pending_stock_in_is_counted_for_approver(): void
    {
        $admin = User::factory()->superuser()->create();
        $this->makeStockInForm($admin, AssetStockInFormState::Submitted);
        $this->makeStockInForm($admin, AssetStockInFormState::Viewed);

        $sections = PendingApprovalService::sectionsFor($admin);

        $this->assertCount(1, $sections);
        $this->assertSame(2, $sections[0]['count']);
        $this->assertSame(route('approvals.assets'), $sections[0]['route']);
    }

    public function test_handled_forms_are_not_counted(): void
    {
        $admin = User::factory()->superuser()->create();
        $this->makeStockInForm($admin, AssetStockInFormState::Approved);
        $this->makeStockInForm($admin, AssetStockInFormState::Rejected);
        $this->makeStockInForm($admin, AssetStockInFormState::Returned);

        $this->assertSame([], PendingApprovalService::sectionsFor($admin));
    }

    public function test_zero_pending_returns_empty_sections_even_with_permission(): void
    {
        $admin = User::factory()->superuser()->create();

        $this->assertSame([], PendingApprovalService::sectionsFor($admin));
    }
}
