<?php

namespace App\Actions\AssetReturnForm;

use App\Enums\AssetReturnFormState;
use App\Events\CheckoutableCheckedIn;
use App\Models\AssetReturnForm;
use App\Models\Statuslabel;
use App\Models\User;
use App\Support\SignatureNormalizer;
use App\Support\SignatureValidator;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * 管理员核准退还（已查看 → 已回收）。
 *
 * 置为 approved 并记录 returned_at，形成该资产的退还留痕；
 * 同一事务内自动回收资产（checkin）：清空使用人、写入最后归还时间、
 * 必要时把状态切回可领用状态，并派发 CheckoutableCheckedIn 事件写入资产历史。
 *
 * 管理员电子签字为核准强制前置：
 *   - App 端原生画板签字随 approve 传入 $reviewerSignatureData，当场落库；
 *   - Web 端先扫码签字预存到 reviewer_signature_*，approve 时校验已存在。
 * 无签字一律抛 InvalidArgumentException（控制器映射为 422 / 错误提示），不回收资产。
 */
class ApproveAssetReturnFormAction
{
    public static function run(AssetReturnForm $form, User $reviewer, ?string $reviewerSignatureData = null): AssetReturnForm
    {
        $form->assertCanTransitionTo(AssetReturnFormState::Approved);

        return DB::transaction(function () use ($form, $reviewer, $reviewerSignatureData): AssetReturnForm {
            // 管理员签字校验 / 落库（必须在状态变更前，失败则事务回滚、资产不回收）。
            if (is_string($reviewerSignatureData) && trim($reviewerSignatureData) !== '') {
                $signature = SignatureNormalizer::normalize($reviewerSignatureData);
                if (! SignatureValidator::isValid($signature)) {
                    throw new InvalidArgumentException('电子签名无效，请重新签名。');
                }
                $form->reviewer_signature_data = $signature;
                $form->reviewer_signed_by = $reviewer->id;
                $form->reviewer_signed_at = now();
            } elseif (! $form->hasReviewerSignature()) {
                throw new InvalidArgumentException('审批通过前请先完成管理员电子签字。');
            }

            $form->status = AssetReturnFormState::Approved;
            $form->returned_at = now();
            $form->reviewed_by = $reviewer->id;
            $form->reviewed_at = now();
            $form->save();

            self::checkinAsset($form, $reviewer);

            return $form;
        });
    }

    /**
     * 自动回收资产：清空领用人并留痕。
     */
    private static function checkinAsset(AssetReturnForm $form, User $reviewer): void
    {
        $asset = $form->asset;

        if (! $asset) {
            return;
        }

        if (is_null($asset->assigned_to) && is_null($asset->assigned_type)) {
            return;
        }

        $target = $asset->assignedTo;
        $originalValues = $asset->getRawOriginal();

        $asset->expected_checkin = null;
        $asset->last_checkin = now();
        $asset->assigned_to = null;
        $asset->assigned_type = null;
        $asset->accepted = null;

        // 当前状态不可领用时，切回第一个可领用状态
        if (! $asset->status || ! $asset->status->deployable) {
            $defaultStatus = Statuslabel::deployable()->orderBy('id')->first();

            if ($defaultStatus) {
                $asset->status_id = $defaultStatus->id;
            }
        }

        if ($asset->save()) {
            event(new CheckoutableCheckedIn(
                $asset,
                $target,
                $reviewer,
                '退还单 '.($form->form_no ?: '#'.$form->id).' 审批通过，自动回收',
                now()->toDateTimeString(),
                $originalValues,
            ));
        }
    }
}
