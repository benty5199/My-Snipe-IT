<?php

namespace App\Enums;

/**
 * 资产退还单状态（表单式退还）。
 *
 *   draft      草稿，申请人可编辑
 *   submitted  已提交，管理员未查看
 *   viewed     管理员已查看，待核准回收
 *   approved   核准通过，回收完成（生成退还留痕）
 *   returned   退回修改，申请人可编辑后重新提交
 *   rejected   拒绝（终态）
 *
 * status 列为 varchar，后续可扩展状态而无需改表。
 */
enum AssetReturnFormState: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case Viewed = 'viewed';
    case Approved = 'approved';
    case Returned = 'returned';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Draft => '草稿',
            self::Submitted => '已提交（待查看）',
            self::Viewed => '已查看（待核准）',
            self::Approved => '已回收',
            self::Returned => '已退回（待修改）',
            self::Rejected => '已拒绝',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Draft => 'default',
            self::Submitted => 'info',
            self::Viewed => 'warning',
            self::Approved => 'success',
            self::Returned => 'danger',
            self::Rejected => 'default',
        };
    }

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

    public function isAwaitingAdmin(): bool
    {
        return in_array($this, [self::Submitted, self::Viewed], true);
    }
}
