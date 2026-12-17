<?php

namespace App\Enums;

/**
 * 资产入库申请单状态（单个入库 / CSV 批量导入共用）。
 *
 *   submitted  已提交，待审批
 *   viewed     管理员已查看，待审批
 *   approved   审批通过，资产已生成（终态）
 *   returned   退回修改，提交人可修改后重新提交
 *   rejected   拒绝（终态，不生成资产）
 *
 * status 列为 varchar，后续可扩展状态而无需改表。
 */
enum AssetStockInFormState: string
{
    case Submitted = 'submitted';
    case Viewed = 'viewed';
    case Approved = 'approved';
    case Returned = 'returned';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Submitted => '已提交（待审批）',
            self::Viewed => '已查看（待审批）',
            self::Approved => '已入库',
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
            self::Submitted => 'info',
            self::Viewed => 'warning',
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
     * 提交人可编辑/重新提交的状态。
     */
    public function isEditableByApplicant(): bool
    {
        return $this === self::Returned;
    }

    /**
     * 等待管理员处理的状态（用于待办列表/角标）。
     */
    public function isAwaitingAdmin(): bool
    {
        return in_array($this, [self::Submitted, self::Viewed], true);
    }
}
