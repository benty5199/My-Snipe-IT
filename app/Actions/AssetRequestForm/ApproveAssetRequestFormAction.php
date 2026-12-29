<?php

namespace App\Actions\AssetRequestForm;

use App\Enums\AssetRequestFormState;
use App\Models\Asset;
use App\Models\AssetRequestForm;
use App\Models\CompanyableScope;
use App\Models\Department;
use App\Models\Location;
use App\Models\Statuslabel;
use App\Models\User;
use App\Support\SignatureNormalizer;
use App\Support\SignatureValidator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * 管理员终审通过（已签字 → 已发放）。
 * 状态置为 approved 即形成该资产的领用留痕（Web 资产历史据此查询）。
 *
 * 同时把申请人填写的部门/办公地点/员工号/手机回写到主数据：
 * 部门、办公地点不存在时自动补建，再更新该用户档案。
 *
 * 管理员电子签字为终审强制前置：
 *   - App 端原生画板签字随 approve 传入 $reviewerSignatureData，当场落库；
 *   - Web 端先扫码签字预存到 reviewer_signature_*，approve 时校验已存在。
 * 无签字一律抛 InvalidArgumentException（控制器映射为 422 / 错误提示），不签出资产。
 */
class ApproveAssetRequestFormAction
{
    public static function run(AssetRequestForm $form, User $reviewer, ?string $reviewerSignatureData = null): AssetRequestForm
    {
        $form->assertCanTransitionTo(AssetRequestFormState::Approved);

        return DB::transaction(function () use ($form, $reviewer, $reviewerSignatureData): AssetRequestForm {
            // 管理员签字校验 / 落库（必须在状态变更前，失败则事务回滚、资产不签出）。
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

            self::ensureApplicantUser($form, $reviewer);
            self::checkoutAssignedAsset($form, $reviewer);

            $form->status = AssetRequestFormState::Approved;
            $form->reviewed_by = $reviewer->id;
            $form->reviewed_at = now();
            $form->save();

            self::syncApplicantProfile($form);

            return $form;
        });
    }

    /**
     * 取申请人：显式去掉公司作用域。
     *
     * 扫码表单可能建出没有 company_id 的用户，走 $form->user 关联会被 FMCS 过滤成 null。
     */
    private static function applicant(AssetRequestForm $form): ?User
    {
        if (! $form->user_id) {
            return null;
        }

        $user = User::withoutGlobalScope(CompanyableScope::class)->find($form->user_id);

        if ($user) {
            $form->setRelation('user', $user);
        }

        return $user;
    }

    /**
     * 扫码提交且工号未匹配时，把申请人补录为系统用户（工号作 username）。
     *
     * 单据随即改挂到该用户，避免长期留在 guest 名下；
     * created_by 仍保留实际提交账号，审计链不变。
     */
    private static function ensureApplicantUser(AssetRequestForm $form, User $reviewer): void
    {
        if ($form->match_status !== 'unmatched') {
            return;
        }

        $employeeNumber = trim((string) $form->employee_number);
        $name = trim((string) $form->applicant_name);

        if ($employeeNumber === '') {
            throw new InvalidArgumentException('申请单缺少工号，无法建立申请人档案。');
        }

        $user = User::query()
            ->where('employee_num', $employeeNumber)
            ->orWhere('username', $employeeNumber)
            ->first();

        if (! $user) {
            // 公司归属按「单据公司 → 分配资产公司 → 审批人公司」回退，
            // 否则 FMCS 开启时会因公司不一致导致签出被拒。
            $companyId = $form->company_id;

            if (! $companyId && $form->assigned_asset_id) {
                $companyId = Asset::query()->whereKey($form->assigned_asset_id)->value('company_id');
            }

            if (! $companyId) {
                $companyId = $reviewer->company_id;
            }

            $user = new User;
            $user->username = self::uniqueUsername($employeeNumber);
            // User 模型要求 first_name 必填；中文姓名整体放入 first_name，
            // last_name 留空，展示时即为完整姓名。
            $user->first_name = $name !== '' ? $name : $employeeNumber;
            $user->last_name = '';
            $user->email = self::uniqueEmail($employeeNumber);
            $user->employee_num = $employeeNumber;
            $user->password = bcrypt(str()->random(32));
            $user->activated = 0;
            $user->show_in_list = 1;

            if (! $user->save()) {
                throw new InvalidArgumentException(
                    '自动创建申请人档案失败：'.implode(' ', $user->getErrors()->all() ?: ['未知错误']),
                );
            }

            // users 表没有 company_id 列，FMCS 归属写在 company_user 关联表。
            if ($companyId) {
                $user->companies()->syncWithoutDetaching([$companyId]);
            }

            if (! $form->company_id && $companyId) {
                $form->company_id = $companyId;
            }
        }

        $form->user_id = $user->id;
        $form->match_status = 'matched';
        $form->save();
        $form->setRelation('user', $user);
    }

    /**
     * 用户名与工号重复时追加 -2/-3…，避免唯一索引冲突。
     */
    private static function uniqueUsername(string $base): string
    {
        $candidate = $base;
        $suffix = 1;

        while (User::query()->where('username', $candidate)->exists()) {
            $suffix++;
            $candidate = $base.'-'.$suffix;
        }

        return $candidate;
    }

    private static function uniqueEmail(string $employeeNumber): string
    {
        $domain = (string) config('arf.guest_email_domain', 'arf.local');
        $candidate = $employeeNumber.'@'.$domain;
        $suffix = 1;

        while (User::query()->where('email', $candidate)->exists()) {
            $suffix++;
            $candidate = $employeeNumber.'-'.$suffix.'@'.$domain;
        }

        return $candidate;
    }

    /**
     * 终审通过时把分配到的资产正式签出给申请人（App 与 Web 资产状态实时一致）。
     */
    private static function checkoutAssignedAsset(AssetRequestForm $form, User $reviewer): void
    {
        if (! $form->assigned_asset_id) {
            return;
        }

        $asset = Asset::query()->whereKey($form->assigned_asset_id)->lockForUpdate()->first();

        if (! $asset) {
            throw new InvalidArgumentException('分配的资产不存在或已被删除。');
        }

        if (! $asset->availableForCheckout()) {
            throw new InvalidArgumentException(sprintf(
                '资产 %s 当前不可领用（签出状态：%s，资产状态：%s，是否归档：%s）。',
                $asset->asset_tag,
                $asset->assigned_to ? '已签出' : '未签出',
                optional($asset->status)->name ?? '无',
                optional($asset->status)->archived ?? '无',
            ));
        }

        $applicant = self::applicant($form);

        if (! $applicant) {
            throw new InvalidArgumentException('申请单对应申请人不存在。');
        }

        if (! $asset->canCheckoutTo($applicant)) {
            throw new InvalidArgumentException('资产与申请人不在同一公司，无法领用。');
        }

        if (! $asset->status || ! $asset->status->deployable) {
            $deployable = Statuslabel::query()->where('deployable', 1)->orderBy('id')->first();

            if ($deployable) {
                $asset->status_id = $deployable->id;
                $asset->save();
            }
        }

        $checkedOut = $asset->checkOut(
            $applicant,
            $reviewer,
            now()->format('Y-m-d H:i:s'),
            null,
            '资产领用申请单 '.$form->form_no,
        );

        if (! $checkedOut) {
            $errors = $asset->getErrors()->all();

            throw new InvalidArgumentException(
                '资产领用登记失败（资产号 '.$asset->asset_tag.'）：'.($errors === [] ? '未知错误' : implode(' ', $errors)),
            );
        }
    }

    /**
     * 按申请单内容补建/回写申请人主数据（用户档案最终以申请单填写为准）。
     */
    private static function syncApplicantProfile(AssetRequestForm $form): void
    {
        $user = self::applicant($form);

        if (! $user) {
            return;
        }

        $companyId = $form->company_id ?: $user->company_id;

        $updates = [];

        $departmentName = trim((string) $form->department);
        if ($departmentName !== '') {
            $department = Department::query()
                ->where('name', $departmentName)
                ->when(! is_null($companyId), fn ($q) => $q->where('company_id', $companyId))
                ->first();

            if (! $department) {
                $department = Department::create([
                    'name' => $departmentName,
                    'company_id' => $companyId,
                    'created_by' => $user->id,
                ]);
            }

            $updates['department_id'] = $department->id;
        }

        $locationName = trim((string) $form->office_location);
        if ($locationName !== '') {
            $location = Location::query()
                ->where('name', $locationName)
                ->when(! is_null($companyId), fn ($q) => $q->where('company_id', $companyId))
                ->first();

            if (! $location) {
                $location = Location::create([
                    'name' => $locationName,
                    'company_id' => $companyId,
                ]);
            }

            $updates['location_id'] = $location->id;
        }

        $employeeNumber = trim((string) $form->employee_number);
        if ($employeeNumber !== '') {
            // users.employee_num 存在唯一约束：若申请单填写的工号已被「其他用户」占用，
            // 强制回写会触发 1062 导致整个审批事务回滚、流程卡死。此时跳过工号回写（记日志），
            // 其余档案字段仍正常同步，审批主流程不被阻断。
            $occupiedByOther = User::withoutGlobalScope(CompanyableScope::class)
                ->where('employee_num', $employeeNumber)
                ->whereKeyNot($user->id)
                ->exists();
            if ($occupiedByOther) {
                Log::warning("资产申请单 #{$form->id} 终审：申请单员工号 {$employeeNumber} 已被其他用户占用，跳过档案工号回写以避免唯一约束冲突。");
            } else {
                $updates['employee_num'] = $employeeNumber;
            }
        }

        $phone = trim((string) $form->phone);
        if ($phone !== '') {
            $updates['mobile'] = $phone;
        }

        if ($updates !== []) {
            $user->forceFill($updates)->save();
        }
    }
}
