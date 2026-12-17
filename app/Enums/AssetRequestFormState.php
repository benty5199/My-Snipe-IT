<?php

namespace App\Enums;

/**
 * 资产领用申请单状态（表单式申请，与 checkout_requests 快速申请并存）。
 *
 *   draft      草稿，申请人可编辑
 *   submitted  已提交，管理员未查看
 *   viewed     管理员已查看，待分配设备
 *   assigned   已分配设备，待申请人签字
 *   signed     申请人已签字，待管理员终审
 *   approved   终审通过，已发放（生成领用留痕）
 *   returned   退回修改，申请人可编辑后重新提交
 *   rejected   拒绝（终态）
 *
 * status 列为 varchar，后续可扩展状态而无需改表。
 * 说明：label() 暂以中文直出，便于当前中文用户；后续如需国际化再迁移到 trans()。
 */
enum AssetRequestFormState: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case Viewed = 'viewed';
    case Assigned = 'assigned';
    case Signed = 'signed';
    case Approved = 'approved';
    case Returned = 'returned';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Draft => '草稿',
            self::Submitted => '已提交（待查看）',
            self::Viewed => '已查看（待分配）',
            self::Assigned => '已分配（待签字）',
            self::Signed => '已签字（待终审）',
            self::Approved => '已发放',
            self::Returned => '已退回（待修改）',
            self::Rejected => '已拒绝',
        };
    }

    /**
     * Bootstrap 3 标签颜色类，用于列表状态徽章。
     */
    public function color(): string
    {
        return match ($this) {
            self::Draft => 'default',
            self::Submitted => 'info',
            self::Viewed => 'warning',
            self::Assigned => 'warning',
            self::Signed => 'primary',
            self::Approved => 'success',
            self::Returned => 'danger',
            self::Rejected => 'default',
        };
    }

    /**
     * 终态不可再流转。
     */
    public function isTerminal(): bool
    {
        return in_array($this, [self::Approved, self::Rejected], true);
    }

    /**
     * 申请人可编辑的状态。
     *
     * 已提交但管理员未查看前仍可修改；管理员查看（viewed）后锁定，
     * 只由管理员退回（returned）才能再次修改。
     */
    public function isEditableByApplicant(): bool
    {
        return in_array($this, [self::Draft, self::Submitted, self::Returned], true);
    }

    /**
     * 等待管理员处理的状态（用于待办列表/角标）。
     */
    public function isAwaitingAdmin(): bool
    {
        return in_array($this, [self::Submitted, self::Viewed, self::Signed], true);
    }
}
