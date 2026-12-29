<?php

namespace App\Services;

use App\Enums\AssetRequestFormState;
use App\Enums\AssetReturnFormState;
use App\Enums\AssetStockInFormState;
use App\Enums\ConsumablePurchaseOrderState;
use App\Enums\ConsumableRequestFormState;
use App\Models\Asset;
use App\Models\AssetRequestForm;
use App\Models\AssetReturnForm;
use App\Models\AssetStockInForm;
use App\Models\Company;
use App\Models\Consumable;
use App\Models\ConsumablePurchaseOrder;
use App\Models\ConsumableRequestForm;
use App\Models\User;

/**
 * 顶部小旗子的待审批提醒。
 *
 * 统计口径与审批中心各列表一致：只统计当前账号有审批权限
 * （对应模型的 create 权限）的流程，无权限的流程不出现在提醒里。
 * 各板块数量相加即小旗子角标上的待审批总数。
 */
class PendingApprovalService
{
    /**
     * 当前用户可审批的待办，按审批中心板块分组（只返回有待办的板块）。
     *
     * @return array<int, array{label: string, count: int, route: string}>
     */
    public static function sectionsFor(User $user): array
    {
        $sections = [];

        if ($user->can('create', Asset::class)) {
            $count = self::assetPendingCount();

            if ($count > 0) {
                $sections[] = [
                    'label' => '资产审批（领用 / 退还 / 入库）',
                    'count' => $count,
                    'route' => route('approvals.assets'),
                ];
            }
        }

        if ($user->can('create', Consumable::class)) {
            $count = Company::scopeCompanyables(ConsumableRequestForm::query())
                ->whereIn('status', [
                    ConsumableRequestFormState::Submitted->value,
                    ConsumableRequestFormState::Viewed->value,
                    ConsumableRequestFormState::Assigned->value,
                    ConsumableRequestFormState::Signed->value,
                    ConsumableRequestFormState::Returned->value,
                ])
                ->count();

            if ($count > 0) {
                $sections[] = [
                    'label' => '耗材审批',
                    'count' => $count,
                    'route' => route('approvals.consumables'),
                ];
            }
        }

        // 耗材采购审批：采购单待主管审批 / 入库待审批 / 入库差异待确认。
        // 权限与状态口径与 Approvals\ApprovalController::consumables() 保持一致。
        if ($user->can('consumables.purchase.approve')) {
            $count = Company::scopeCompanyables(ConsumablePurchaseOrder::query())
                ->whereIn('status', [
                    ConsumablePurchaseOrderState::Submitted->value,
                    ConsumablePurchaseOrderState::StockInSubmitted->value,
                    ConsumablePurchaseOrderState::Discrepancy->value,
                ])
                ->count();

            if ($count > 0) {
                $sections[] = [
                    'label' => '耗材采购审批',
                    'count' => $count,
                    'route' => route('approvals.consumables').'#consumable-purchase-pending',
                ];
            }
        }

        return $sections;
    }

    /**
     * 资产板块待办 = 领用申请 + 退还申请 + 入库申请。
     */
    private static function assetPendingCount(): int
    {
        $requests = AssetRequestForm::query()
            ->whereIn('status', [
                AssetRequestFormState::Submitted->value,
                AssetRequestFormState::Viewed->value,
                AssetRequestFormState::Assigned->value,
                AssetRequestFormState::Signed->value,
                AssetRequestFormState::Returned->value,
            ])
            ->count();

        $returns = AssetReturnForm::query()
            ->whereIn('status', [
                AssetReturnFormState::Submitted->value,
                AssetReturnFormState::Viewed->value,
            ])
            ->count();

        $stockIns = Company::scopeCompanyables(AssetStockInForm::query())
            ->whereIn('status', [
                AssetStockInFormState::Submitted->value,
                AssetStockInFormState::Viewed->value,
            ])
            ->count();

        return $requests + $returns + $stockIns;
    }
}
