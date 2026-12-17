<?php

namespace Tests\Unit\Models;

use App\Enums\AssetRequestFormState;
use App\Enums\ConsumableRequestFormState;
use App\Exceptions\InvalidAssetFormTransition;
use App\Models\AssetRequestForm;
use App\Models\ConsumableRequestForm;
use Tests\TestCase;

/**
 * 资产与耗材申请单共用的流程状态机约束。
 */
class RequestFormFlowStateTest extends TestCase
{
    public function test_every_pre_final_processing_state_can_be_rejected(): void
    {
        foreach ($this->forms() as $module => [$form, $enumClass]) {
            foreach (['submitted', 'viewed', 'assigned', 'signed', 'returned'] as $status) {
                $form->status = $status;
                $form->assertCanTransitionTo($enumClass::Rejected);
                $this->assertTrue(true, $module.' '.$status.' 应允许审批员拒绝关闭。');
            }
        }
    }

    public function test_terminal_states_cannot_be_rejected_or_returned(): void
    {
        foreach ($this->forms() as $module => [$form, $enumClass]) {
            foreach (['approved', 'rejected'] as $status) {
                foreach (['Rejected', 'Returned'] as $target) {
                    $form->status = $status;

                    try {
                        $form->assertCanTransitionTo($enumClass::from(strtolower($target)));
                        $this->fail($module.' '.$status.' 不应允许流转到 '.$target);
                    } catch (InvalidAssetFormTransition $e) {
                        $this->assertSame($status, $e->from);
                    }
                }
            }
        }
    }

    public function test_only_submit_and_view_are_idempotent(): void
    {
        foreach ($this->forms() as $module => [$form, $enumClass]) {
            foreach (['Submitted', 'Viewed'] as $target) {
                $form->status = strtolower($target);
                $form->assertCanTransitionTo($enumClass::from(strtolower($target)));
                $this->assertTrue(true, $module.' '.$target.' 应允许幂等重试。');
            }

            foreach (['assigned', 'signed', 'approved', 'returned', 'rejected'] as $status) {
                $form->status = $status;

                try {
                    $form->assertCanTransitionTo($enumClass::from($status));
                    $this->fail($module.' 不应允许重复执行 '.$status.' 对应动作。');
                } catch (InvalidAssetFormTransition $e) {
                    $this->assertSame($status, $e->from);
                }
            }
        }
    }

    public function test_signed_forms_can_return_to_the_signing_step(): void
    {
        foreach ($this->forms() as $module => [$form, $enumClass]) {
            $form->status = 'signed';
            $form->assertCanTransitionTo($enumClass::Assigned);
            $this->assertTrue(true, $module.' 签字后应允许退回签字环节。');
        }
    }

    public function test_signed_forms_cannot_return_directly_to_applicant_editing(): void
    {
        foreach ($this->forms() as $module => [$form, $enumClass]) {
            $form->status = 'signed';

            try {
                $form->assertCanTransitionTo($enumClass::Returned);
                $this->fail($module.' 签字后只能退回签字环节，不能直接退回申请修改。');
            } catch (InvalidAssetFormTransition $e) {
                $this->assertSame('signed', $e->from);
                $this->assertSame('returned', $e->to);
            }
        }
    }

    public function test_applicant_can_only_edit_before_review_or_after_return(): void
    {
        foreach ([AssetRequestFormState::class, ConsumableRequestFormState::class] as $enumClass) {
            foreach (['draft', 'submitted', 'returned'] as $status) {
                $this->assertTrue($enumClass::from($status)->isEditableByApplicant());
            }

            foreach (['viewed', 'assigned', 'signed', 'approved', 'rejected'] as $status) {
                $this->assertFalse($enumClass::from($status)->isEditableByApplicant());
            }
        }
    }

    public function test_invalid_forward_transitions_are_rejected(): void
    {
        foreach ($this->forms() as $module => [$form, $enumClass]) {
            foreach ([['submitted', 'Approved'], ['assigned', 'Approved'], ['viewed', 'Signed']] as [$from, $target]) {
                $form->status = $from;

                try {
                    $form->assertCanTransitionTo($enumClass::from(strtolower($target)));
                    $this->fail($module.' 不应允许 '.$from.' → '.$target);
                } catch (InvalidAssetFormTransition $e) {
                    $this->assertSame($from, $e->from);
                }
            }
        }
    }

    /**
     * @return array<string, array{AssetRequestForm|ConsumableRequestForm, class-string}>
     */
    private function forms(): array
    {
        return [
            'asset' => [new AssetRequestForm, AssetRequestFormState::class],
            'consumable' => [new ConsumableRequestForm, ConsumableRequestFormState::class],
        ];
    }
}
