<?php

namespace App\Actions\ConsumableRequestForm;

use App\Enums\ConsumableRequestFormState;
use App\Events\CheckoutableCheckedOut;
use App\Models\CompanyableScope;
use App\Models\Consumable;
use App\Models\ConsumableRequestForm;
use App\Models\Department;
use App\Models\Location;
use App\Models\User;
use App\Support\SignatureNormalizer;
use App\Support\SignatureValidator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * 管理员终审通过（已签字 → 已发放）。
 *
 * 发放时按分配数量把耗材正式签出给申请人，扣减实际库存
 * （镜像原生耗材签出：写 consumables_users 关联 + 派发签出事件）；
 * 同时把申请单填写的部门/耗材使用地点/员工号/手机回写到申请人档案。
 * 回收数量仅记录在单据上，不回补库存。
 *
 * 管理员电子签字为终审强制前置：
 *   - App 端原生画板签字随 approve 传入 $reviewerSignatureData，当场落库；
 *   - Web 端先扫码签字预存到 reviewer_signature_*，approve 时校验已存在。
 * 无签字一律抛 InvalidArgumentException（控制器映射为 422 / 错误提示），不扣库存。
 */
class ApproveConsumableRequestFormAction
{
    public static function run(ConsumableRequestForm $form, User $reviewer, ?string $reviewerSignatureData = null): ConsumableRequestForm
    {
        $form->assertCanTransitionTo(ConsumableRequestFormState::Approved);

        $eventPayload = null;

        $form = DB::transaction(function () use ($form, $reviewer, &$eventPayload, $reviewerSignatureData): ConsumableRequestForm {
            // 管理员签字校验 / 落库（必须在状态变更前，失败则事务回滚、库存不动）。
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

            $form->status = ConsumableRequestFormState::Approved;
            $form->reviewed_by = $reviewer->id;
            $form->reviewed_at = now();
            $form->save();

            self::syncApplicantProfile($form);

            // 库存扣减与状态变更在同一事务：库存不足时整体回滚，单据状态不变。
            $eventPayload = self::checkoutAssignedConsumable($form, $reviewer);

            return $form;
        });

        // 事务外派发签出事件：写入 ActionLog 审计记录并发送通知（与原生耗材签出一致）。
        // 事件失败不影响已发放的单据，仅记录告警。
        if ($eventPayload !== null) {
            try {
                event(new CheckoutableCheckedOut(
                    $eventPayload['checkoutable'],
                    $eventPayload['target'],
                    $reviewer,
                    $eventPayload['note'],
                    [],
                    $eventPayload['qty'],
                ));
            } catch (\Throwable $e) {
                Log::warning('耗材申请单 #'.$form->id.' 发放后签出事件派发失败：'.$e->getMessage());
            }
        }

        return $form;
    }

    /**
     * 终审通过时把分配的耗材按分配数量签出给申请人，扣减实际库存。
     *
     * 镜像 ResolveCheckoutRequestAction::writeConsumableCheckout 的写入核心：
     * 锁行校验剩余库存 → 逐件写入 consumables_users 关联（numRemaining 随之减少）。
     * 库存不足/耗材不存在/申请人缺失/公司不一致时抛 InvalidArgumentException，
     * 由外层事务回滚；控制器已把该异常映射为 422。
     *
     * @return array{checkoutable: Consumable, target: User, qty: int, note: string}|null
     *                                                                                    未分配耗材或数量为 0 时返回 null（不触发签出事件）。
     */
    private static function checkoutAssignedConsumable(ConsumableRequestForm $form, User $reviewer): ?array
    {
        $consumableId = (int) $form->assigned_consumable_id;
        $qty = (int) $form->assigned_quantity;

        if ($consumableId <= 0 || $qty <= 0) {
            return null;
        }

        $consumable = Consumable::query()->whereKey($consumableId)->lockForUpdate()->first();

        if (! $consumable) {
            throw new InvalidArgumentException('分配的耗材不存在或已被删除。');
        }

        $remaining = $consumable->numRemaining();
        if ($remaining < $qty) {
            throw new InvalidArgumentException(sprintf(
                '耗材「%s」库存不足：分配 %d 件，当前剩余 %d 件。',
                $consumable->name,
                $qty,
                $remaining,
            ));
        }

        $applicant = self::applicant($form);

        if (! $applicant) {
            throw new InvalidArgumentException('申请单对应申请人不存在，无法发放耗材。');
        }

        if (! $consumable->canCheckoutTo($applicant)) {
            throw new InvalidArgumentException('耗材与申请人不在同一公司，无法发放。');
        }

        $note = '耗材领用申请单 '.$form->form_no;

        for ($i = 0; $i < $qty; $i++) {
            $consumable->users()->attach($consumable->id, [
                'consumable_id' => $consumable->id,
                'created_by' => $reviewer->id,
                'assigned_to' => $applicant->id,
                'note' => $note,
            ]);
        }

        return ['checkoutable' => $consumable, 'target' => $applicant, 'qty' => $qty, 'note' => $note];
    }

    /**
     * 取申请人：显式去掉公司作用域（FMCS 下避免被过滤成 null）。
     */
    private static function applicant(ConsumableRequestForm $form): ?User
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
     * 按申请单内容补建/回写申请人主数据（用户档案最终以申请单填写为准）。
     */
    private static function syncApplicantProfile(ConsumableRequestForm $form): void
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
            // 其余档案字段（部门/地点/电话）仍正常同步，审批主流程不被阻断。
            $occupiedByOther = User::withoutGlobalScope(CompanyableScope::class)
                ->where('employee_num', $employeeNumber)
                ->whereKeyNot($user->id)
                ->exists();
            if ($occupiedByOther) {
                Log::warning("耗材申请单 #{$form->id} 终审：申请单员工号 {$employeeNumber} 已被其他用户占用，跳过档案工号回写以避免唯一约束冲突。");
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
