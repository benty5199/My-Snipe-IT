<?php

namespace Tests\Unit\Models;

use App\Enums\AssetStockInFormState;
use App\Exceptions\InvalidAssetFormTransition;
use App\Models\AssetStockInForm;
use Tests\TestCase;

/**
 * 资产入库单状态机：合法流转、终态不可逆、退回后可重新提交。
 */
class AssetStockInFormStateTest extends TestCase
{
    private function formInState(AssetStockInFormState $state): AssetStockInForm
    {
        $form = new AssetStockInForm;
        $form->status = $state;

        return $form;
    }

    public function test_submitted_can_be_approved_directly(): void
    {
        $this->formInState(AssetStockInFormState::Submitted)
            ->assertCanTransitionTo(AssetStockInFormState::Approved);

        $this->addToAssertionCount(1);
    }

    public function test_submitted_can_be_viewed_returned_or_rejected(): void
    {
        $form = $this->formInState(AssetStockInFormState::Submitted);

        foreach ([
            AssetStockInFormState::Viewed,
            AssetStockInFormState::Returned,
            AssetStockInFormState::Rejected,
        ] as $target) {
            $form->assertCanTransitionTo($target);
        }

        $this->addToAssertionCount(3);
    }

    public function test_returned_can_only_be_resubmitted(): void
    {
        $form = $this->formInState(AssetStockInFormState::Returned);

        $form->assertCanTransitionTo(AssetStockInFormState::Submitted);

        $this->expectException(InvalidAssetFormTransition::class);

        $form->assertCanTransitionTo(AssetStockInFormState::Approved);
    }

    public function test_approved_is_terminal(): void
    {
        $form = $this->formInState(AssetStockInFormState::Approved);

        $this->expectException(InvalidAssetFormTransition::class);

        $form->assertCanTransitionTo(AssetStockInFormState::Submitted);
    }

    public function test_only_returned_is_editable_by_applicant(): void
    {
        $this->assertTrue(AssetStockInFormState::Returned->isEditableByApplicant());
        $this->assertFalse(AssetStockInFormState::Submitted->isEditableByApplicant());
        $this->assertFalse(AssetStockInFormState::Approved->isEditableByApplicant());
    }
}
