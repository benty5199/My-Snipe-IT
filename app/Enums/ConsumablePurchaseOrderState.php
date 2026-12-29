<?php

namespace App\Enums;

/**
 * 耗材采购申请单状态机。
 *
 *   submitted          已提交，待主管领导审批
 *   returned           主管领导退回，待耗材管理员修改后重新提交
 *   leader_approved    主管领导已审批，可打印采购单 / 分批到货入库
 *   stockin_submitted  有一批在途入库申请（pending_*），待主管领导审批
 *   discrepancy        在途批实际入库量 ≠ 剩余待入量，需重审
 *   completed          所有明细行完结（终态）
 *   rejected           主管领导驳回（终态）
 */
enum ConsumablePurchaseOrderState: string
{
    case Submitted = 'submitted';
    case Returned = 'returned';
    case LeaderApproved = 'leader_approved';
    case StockInSubmitted = 'stockin_submitted';
    case Discrepancy = 'discrepancy';
    case Completed = 'completed';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Submitted => '已提交（待审批）',
            self::Returned => '已退回（待修改）',
            self::LeaderApproved => '已审批（待入库）',
            self::StockInSubmitted => '入库申请待审批',
            self::Discrepancy => '入库差异待确认',
            self::Completed => '已完成',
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
            self::Returned => 'warning',
            self::LeaderApproved => 'primary',
            self::StockInSubmitted => 'warning',
            self::Discrepancy => 'danger',
            self::Completed => 'success',
            self::Rejected => 'default',
        };
    }

    /**
     * 终态不可再流转。
     */
    public function isTerminal(): bool
    {
        return in_array($this, [self::Completed, self::Rejected], true);
    }

    /**
     * 未完成（入库页列表展示范围）。
     */
    public function isUnfinished(): bool
    {
        return ! $this->isTerminal();
    }

    /**
     * 等待主管领导处理的状态（待办）。
     */
    public function isAwaitingLeader(): bool
    {
        return in_array($this, [self::Submitted, self::StockInSubmitted, self::Discrepancy], true);
    }

    /**
     * 收货人可登记到货（含手机扫码签字）的状态：
     * leader_approved（首次入库）/ stockin_submitted（覆盖重提）/ discrepancy（差异改量重签）。
     * submitted / returned / 终态在登记页被拦截，不可签字。
     */
    public function isReceiverSignable(): bool
    {
        return in_array($this, [self::LeaderApproved, self::StockInSubmitted, self::Discrepancy], true);
    }
}
