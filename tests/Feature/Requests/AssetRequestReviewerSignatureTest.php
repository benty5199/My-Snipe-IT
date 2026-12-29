<?php

namespace Tests\Feature\Requests;

use App\Actions\AssetRequestForm\ApproveAssetRequestFormAction;
use App\Enums\AssetRequestFormState;
use App\Models\Asset;
use App\Models\AssetRequestForm;
use App\Models\User;
use App\Support\SignatureValidator;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * 资产领用申请「管理员审批签字」环节。
 *
 * 覆盖：
 *   - 迁移加列
 *   - ApproveAction：无签字拒绝 / 随 approve 传入签字落库 / 已预签字直接通过 / 非法签字拒绝
 *   - API review approve：无签 422（状态与资产均不变）/ 有签通过并签出资产
 *   - API show：详情返回管理员签字字段与签字人
 */
class AssetRequestReviewerSignatureTest extends TestCase
{
    /** 1x1 透明 PNG（合法电子签名 fixture）。 */
    private const SIG_A = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';

    public function test_signature_fixture_is_valid(): void
    {
        $this->assertTrue(SignatureValidator::isValid(self::SIG_A));
    }

    public function test_migration_adds_reviewer_signature_columns(): void
    {
        foreach (['reviewer_signature_data', 'reviewer_signed_by', 'reviewer_signed_at'] as $column) {
            $this->assertTrue(Schema::hasColumn('asset_request_forms', $column), "缺少列 {$column}");
        }
    }

    /* --------------------------------- Action --------------------------------- */

    public function test_approve_without_signature_is_rejected_and_keeps_status(): void
    {
        $approver = $this->approver();
        $applicant = User::factory()->create();
        $asset = Asset::factory()->create();
        $form = $this->signedForm($applicant, $asset);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('审批通过前请先完成管理员电子签字');

        try {
            ApproveAssetRequestFormAction::run($form->fresh(), $approver);
        } finally {
            $this->assertSame(AssetRequestFormState::Signed, $form->fresh()->status);
            $this->assertNull($form->fresh()->reviewer_signature_data);
            $this->assertNull($asset->fresh()->assigned_to, '未签字不应签出资产');
        }
    }

    public function test_approve_with_inline_signature_succeeds_and_persists(): void
    {
        $approver = $this->approver();
        $applicant = User::factory()->create();
        $asset = Asset::factory()->create();
        $form = $this->signedForm($applicant, $asset);

        ApproveAssetRequestFormAction::run($form->fresh(), $approver, 'data:image/png;base64,'.self::SIG_A);

        $form = $form->fresh();
        $this->assertSame(AssetRequestFormState::Approved, $form->status);
        $this->assertSame(self::SIG_A, $form->reviewer_signature_data, '签名应留存为纯 base64');
        $this->assertSame($approver->id, (int) $form->reviewer_signed_by);
        $this->assertNotNull($form->reviewer_signed_at);
        $this->assertTrue($form->hasReviewerSignature());
        $this->assertSame($applicant->id, (int) $asset->fresh()->assigned_to, '资产应签出给申请人');
    }

    public function test_approve_with_presigned_signature_succeeds_without_inline_sig(): void
    {
        $approver = $this->approver();
        $applicant = User::factory()->create();
        $asset = Asset::factory()->create();
        $form = $this->signedForm($applicant, $asset);
        $this->presign($form, $approver);

        ApproveAssetRequestFormAction::run($form->fresh(), $approver);

        $this->assertSame(AssetRequestFormState::Approved, $form->fresh()->status);
        $this->assertSame($applicant->id, (int) $asset->fresh()->assigned_to);
    }

    public function test_approve_with_invalid_signature_is_rejected(): void
    {
        $approver = $this->approver();
        $asset = Asset::factory()->create();
        $form = $this->signedForm(asset: $asset);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('电子签名无效，请重新签名');

        try {
            ApproveAssetRequestFormAction::run($form->fresh(), $approver, 'data:image/png;base64,NOTPNG');
        } finally {
            $this->assertSame(AssetRequestFormState::Signed, $form->fresh()->status);
            $this->assertNull($form->fresh()->reviewer_signature_data);
            $this->assertNull($asset->fresh()->assigned_to);
        }
    }

    /* --------------------------------- API --------------------------------- */

    public function test_api_approve_requires_signature_then_succeeds_with_one(): void
    {
        $approver = $this->approver();
        $applicant = User::factory()->create();
        $asset = Asset::factory()->create();
        $form = $this->signedForm($applicant, $asset);

        // 无签字 → 422，状态不变、资产不签出
        $this->actingAsForApi($approver)
            ->postJson(route('api.asset-request-forms.review', $form), ['action' => 'approve'])
            ->assertStatus(422)
            ->assertJsonPath('status', 'error');
        $this->assertSame(AssetRequestFormState::Signed, $form->fresh()->status);
        $this->assertNull($asset->fresh()->assigned_to);

        // 有签字 → 成功
        $this->actingAsForApi($approver)
            ->postJson(route('api.asset-request-forms.review', $form), [
                'action' => 'approve',
                'reviewer_signature_data' => 'data:image/png;base64,'.self::SIG_A,
            ])
            ->assertStatus(200)
            ->assertJsonPath('status', 'success');
        $this->assertSame(AssetRequestFormState::Approved, $form->fresh()->status);
        $this->assertSame($applicant->id, (int) $asset->fresh()->assigned_to);

        // 详情返回管理员签字字段与签字人
        $this->actingAsForApi($approver)
            ->getJson(route('api.asset-request-forms.show', $form))
            ->assertOk()
            ->assertJsonPath('payload.reviewer_has_signature', true)
            ->assertJsonPath('payload.reviewer_signature_data', self::SIG_A)
            ->assertJsonPath('payload.reviewer_signer.name', '审批 管理员');
    }

    /* -------------------------------- 辅助 -------------------------------- */

    /** 终审人：具备 assets.create 权限的管理员（API 门控与 ApprovalController 一致）。 */
    private function approver(): User
    {
        return User::factory()->superuser()->create([
            'first_name' => '审批',
            'last_name' => '管理员',
        ]);
    }

    /**
     * 造一个「已签字 / 待终审」状态且已分配资产的申请单（绕过前面流程，直接测终审环节）。
     */
    private function signedForm(?User $applicant = null, ?Asset $asset = null): AssetRequestForm
    {
        $applicant ??= User::factory()->create();
        $asset ??= Asset::factory()->create();

        return AssetRequestForm::factory()->signed()->create([
            'user_id' => $applicant->id,
            'company_id' => $asset->company_id,
            'assigned_asset_id' => $asset->id,
            'assigned_asset_tag' => $asset->asset_tag,
            'assigned_serial' => $asset->serial,
        ]);
    }

    /** Web 扫码路径：先落库管理员签字，再不带签字调用 approve。 */
    private function presign(AssetRequestForm $form, User $approver): void
    {
        $form->update([
            'reviewer_signature_data' => self::SIG_A,
            'reviewer_signed_by' => $approver->id,
            'reviewer_signed_at' => now(),
        ]);
    }
}
