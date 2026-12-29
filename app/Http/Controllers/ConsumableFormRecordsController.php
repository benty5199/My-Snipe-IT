<?php

namespace App\Http\Controllers;

use App\Enums\ConsumablePurchaseOrderState;
use App\Models\Consumable;
use App\Models\ConsumablePurchaseOrder;
use App\Models\ConsumablePurchaseOrderItem;
use App\Models\ConsumableRequestForm;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * 耗材 → 耗材记录（Web）。
 *
 * 顶部三个页签：
 *   - 申请记录：耗材领用申请单（出库）
 *   - 采购记录：耗材采购申请单全生命周期
 *   - 入库记录：已进入入库流程的采购单，按耗材明细行拆开展示（含行级入库时间）
 *
 * 每个页签支持搜索框 + 高级搜索（单号/申请人/状态/耗材类型/分类 + 时间范围），
 * 过滤参数随分页透传（withQueryString）。
 *
 * 具备耗材管理权限（consumables.create）或耗材审批权限
 * （consumables.purchase.approve）的账号可查看全部记录，其他人仅看本人记录。
 */
class ConsumableFormRecordsController extends Controller
{
    /**
     * 记录列表，`?tab=purchases|stockins` 切换页签。
     * `?consumable_id=X` 时，申请记录页签仅展示分配了该耗材的申请单
     * （由耗材库存列表每行的「记录」图标入口带入）。
     *
     * 搜索参数（GET，均可选）：
     *   - search       搜索框关键字（按页签匹配不同字段）
     *   - status       状态精确筛选
     *   - category     耗材类型/分类模糊筛选
     *   - date_start   起始日期（Y-m-d）
     *   - date_end     截止日期（Y-m-d）
     */
    public function index(Request $request): View
    {
        $user = auth()->user();
        $canApprove = $user->can('create', Consumable::class) || $user->can('consumables.purchase.approve');
        $tab = in_array($request->query('tab'), ['requests', 'purchases', 'stockins'], true)
            ? $request->query('tab')
            : 'requests';

        // 搜索参数（GET，均可选）。
        // 高级面板各字段用独立参数名，避免与顶部搜索框的 name="search" 重复提交
        // （折叠面板只是 CSS 隐藏，输入仍会随表单提交，同名会被后者空值覆盖）。
        $str = static fn ($v): ?string => is_string($v) && trim($v) !== '' ? trim($v) : null;
        $filters = [
            'search' => $str($request->input('search')),
            'status' => $str($request->input('status')),
            'category' => $str($request->input('category')),
            'form_no' => $str($request->input('form_no')),
            'applicant_name' => $str($request->input('applicant_name')),
            'department' => $str($request->input('department')),
            'employee_number' => $str($request->input('employee_number')),
            'phone' => $str($request->input('phone')),
            'office_location' => $str($request->input('office_location')),
            'assigned_consumable_name' => $str($request->input('assigned_consumable_name')),
            'applicant' => $str($request->input('applicant')),   // 采购记录：申请人
            'consumable_name' => $str($request->input('consumable_name')), // 入库记录：耗材名称（高级）
            'receiver' => $str($request->input('receiver')),       // 入库记录：入库人
            'date_start' => $request->input('date_start'),
            'date_end' => $request->input('date_end'),
        ];

        $isValidDate = static function ($v): bool {
            return is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) === 1 && strtotime($v) !== false;
        };
        // 回显用日期：非法值置空，避免污染表单
        $filters['date_start'] = $isValidDate($filters['date_start']) ? $filters['date_start'] : '';
        $filters['date_end'] = $isValidDate($filters['date_end']) ? $filters['date_end'] : '';

        $consumableId = $request->query('consumable_id');
        $filteredConsumable = null;
        $requests = null;
        $purchases = null;
        $stockins = null;

        $scopeVisibility = function ($query) use ($user, $canApprove) {
            if (! $canApprove) {
                $query->where('created_by', $user->id);
            }

            return $query;
        };

        if ($tab === 'requests') {
            $query = ConsumableRequestForm::query();

            if (! $canApprove) {
                $query->where('user_id', $user->id);
            }

            if ($consumableId) {
                $query->where('assigned_consumable_id', $consumableId);
                $filteredConsumable = Consumable::find($consumableId);
            }

            // 顶部 search：单号/申请人模糊 OR；高级各字段为独立 AND 过滤
            $query->when($filters['search'], function ($q) use ($filters): void {
                $q->where(function ($q2) use ($filters): void {
                    $q2->where('form_no', 'like', "%{$filters['search']}%")
                        ->orWhere('applicant_name', 'like', "%{$filters['search']}%");
                });
            })
                ->when($filters['form_no'], fn ($q) => $q->where('form_no', 'like', "%{$filters['form_no']}%"))
                ->when($filters['applicant_name'], fn ($q) => $q->where('applicant_name', 'like', "%{$filters['applicant_name']}%"))
                ->when($filters['department'], fn ($q) => $q->where('department', 'like', "%{$filters['department']}%"))
                ->when($filters['employee_number'], fn ($q) => $q->where('employee_number', 'like', "%{$filters['employee_number']}%"))
                ->when($filters['phone'], fn ($q) => $q->where('phone', 'like', "%{$filters['phone']}%"))
                ->when($filters['office_location'], fn ($q) => $q->where('office_location', 'like', "%{$filters['office_location']}%"))
                ->when($filters['category'], fn ($q) => $q->where('requested_category_name', 'like', "%{$filters['category']}%"))
                ->when($filters['assigned_consumable_name'], fn ($q) => $q->where('assigned_consumable_name', 'like', "%{$filters['assigned_consumable_name']}%"))
                ->when($filters['status'], fn ($q) => $q->where('status', $filters['status']))
                ->when($filters['date_start'], fn ($q) => $q->whereDate('created_at', '>=', $filters['date_start']))
                ->when($filters['date_end'], fn ($q) => $q->whereDate('created_at', '<=', $filters['date_end']));

            $requests = $query->orderByDesc('created_at')->paginate(30)->withQueryString();
        } elseif ($tab === 'purchases') {
            $query = $scopeVisibility(ConsumablePurchaseOrder::query())
                ->with(['creator:id,first_name,last_name,username', 'items']);

            $query->when($filters['search'], function ($q) use ($filters): void {
                $q->where(function ($q2) use ($filters): void {
                    $q2->where('form_no', 'like', "%{$filters['search']}%")
                        ->orWhereHas('creator', function ($q3) use ($filters): void {
                            $q3->where('first_name', 'like', "%{$filters['search']}%")
                                ->orWhere('last_name', 'like', "%{$filters['search']}%")
                                ->orWhere('username', 'like', "%{$filters['search']}%");
                        });
                });
            })
                ->when($filters['form_no'], fn ($q) => $q->where('form_no', 'like', "%{$filters['form_no']}%"))
                ->when($filters['applicant'], fn ($q) => $q->whereHas('creator', function ($q2) use ($filters): void {
                    $q2->where('first_name', 'like', "%{$filters['applicant']}%")
                        ->orWhere('last_name', 'like', "%{$filters['applicant']}%")
                        ->orWhere('username', 'like', "%{$filters['applicant']}%");
                }))
                ->when($filters['status'], fn ($q) => $q->where('status', $filters['status']))
                ->when($filters['date_start'], fn ($q) => $q->whereDate('created_at', '>=', $filters['date_start']))
                ->when($filters['date_end'], fn ($q) => $q->whereDate('created_at', '<=', $filters['date_end']));

            $purchases = $query->orderByDesc('id')
                ->paginate(30)
                ->withQueryString();
        } elseif ($tab === 'stockins') {
            // 按耗材明细行拆开展示：主单范围同现有（已进入入库流程 / 已完成）。
            $query = ConsumablePurchaseOrderItem::query()
                ->with(['order.creator:id,first_name,last_name,username', 'order.receiverSigner:id,first_name,last_name,username'])
                ->whereHas('order', function ($q) use ($user, $canApprove): void {
                    $q->whereIn('status', [
                        ConsumablePurchaseOrderState::LeaderApproved->value,
                        ConsumablePurchaseOrderState::StockInSubmitted->value,
                        ConsumablePurchaseOrderState::Discrepancy->value,
                        ConsumablePurchaseOrderState::Completed->value,
                    ]);
                    if (! $canApprove) {
                        $q->where('created_by', $user->id);
                    }
                });

            // 耗材名称：顶部 search 与高级 consumable_name 合并为 OR（都指向同一列）
            $nameFilter = array_values(array_filter([$filters['search'], $filters['consumable_name']]));
            $query->when($nameFilter !== [], function ($q) use ($nameFilter): void {
                $q->where(function ($q2) use ($nameFilter): void {
                    foreach ($nameFilter as $kw) {
                        $q2->orWhere('consumable_name', 'like', "%{$kw}%");
                    }
                });
            })
                ->when($filters['category'], fn ($q) => $q->where('category_name', 'like', "%{$filters['category']}%"))
                ->when($filters['form_no'], fn ($q) => $q->whereHas('order', fn ($q2) => $q2->where('form_no', 'like', "%{$filters['form_no']}%")))
                ->when($filters['receiver'], fn ($q) => $q->whereHas('order.receiverSigner', function ($q2) use ($filters): void {
                    $q2->where('first_name', 'like', "%{$filters['receiver']}%")
                        ->orWhere('last_name', 'like', "%{$filters['receiver']}%")
                        ->orWhere('username', 'like', "%{$filters['receiver']}%");
                }))
                ->when($filters['date_start'], fn ($q) => $q->whereDate('stocked_at', '>=', $filters['date_start']))
                ->when($filters['date_end'], fn ($q) => $q->whereDate('stocked_at', '<=', $filters['date_end']));

            // 已入库行（有时间）按时间倒序在前，未入库行（null）在后；再按 id 倒序。
            $stockins = $query->orderByDesc('stocked_at')
                ->orderByDesc('id')
                ->paginate(30)
                ->withQueryString();
        }

        return view('consumable-records.index', [
            'tab' => $tab,
            'requests' => $requests,
            'purchases' => $purchases,
            'stockins' => $stockins,
            'canApprove' => $canApprove,
            'filteredConsumable' => $filteredConsumable,
            'filters' => $filters,
        ]);
    }
}
