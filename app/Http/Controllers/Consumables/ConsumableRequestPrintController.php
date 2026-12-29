<?php

namespace App\Http\Controllers\Consumables;

use App\Enums\ConsumableRequestFormState;
use App\Http\Controllers\Controller;
use App\Models\Consumable;
use App\Models\ConsumableRequestForm;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * 耗材记录 → 申请记录打印。
 *
 * 两步流程：
 *   1. filter()  先确认打印数据范围（字段与「申请记录」高级搜索一致）；
 *   2. preview() 进入打印预览，按列表展示并内嵌申请/审批电子签名。
 *
 * 权限与记录列表保持一致：有耗材管理或采购审批权限者可见全部，
 * 其他账号仅能打印本人申请单。
 */
class ConsumableRequestPrintController extends Controller
{
    /** 单次打印行数上限：避免超大范围一次性渲染导致响应体积失控。 */
    public const MAX_ROWS = 500;

    /**
     * 打印范围选择页。
     */
    public function filter(Request $request): View
    {
        return view('consumable-records.print-filter', [
            'filters' => $this->filters($request),
            'statuses' => ConsumableRequestFormState::cases(),
        ]);
    }

    /**
     * 打印预览页。
     */
    public function preview(Request $request): View
    {
        $filters = $this->filters($request);
        $query = $this->buildQuery($filters);

        $total = (clone $query)->count();

        $forms = $query
            ->with([
                'reviewerSigner:id,first_name,last_name',
                'reviewer:id,first_name,last_name',
            ])
            ->orderByDesc('created_at')
            ->limit(self::MAX_ROWS)
            ->get();

        return view('consumable-records.print-preview', [
            'forms' => $forms,
            'filters' => $filters,
            'total' => $total,
            'truncated' => $total > self::MAX_ROWS,
            'statuses' => ConsumableRequestFormState::cases(),
        ]);
    }

    /**
     * 归一化查询参数（空白视为未填，非法日期置空）。
     *
     * @return array<string, string|null>
     */
    private function filters(Request $request): array
    {
        $str = static fn ($v): ?string => is_string($v) && trim($v) !== '' ? trim($v) : null;

        $filters = [
            'search' => $str($request->input('search')),
            'form_no' => $str($request->input('form_no')),
            'applicant_name' => $str($request->input('applicant_name')),
            'department' => $str($request->input('department')),
            'employee_number' => $str($request->input('employee_number')),
            'category' => $str($request->input('category')),
            'assigned_consumable_name' => $str($request->input('assigned_consumable_name')),
            'status' => $str($request->input('status')),
            'date_start' => $request->input('date_start'),
            'date_end' => $request->input('date_end'),
        ];

        $isValidDate = static fn ($v): bool => is_string($v)
            && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) === 1
            && strtotime($v) !== false;

        foreach (['date_start', 'date_end'] as $key) {
            $filters[$key] = $isValidDate($filters[$key]) ? $filters[$key] : '';
        }

        return $filters;
    }

    /**
     * 按筛选条件构造申请单查询（口径与记录列表「申请记录」页签一致）。
     *
     * @param  array<string, string|null>  $filters
     * @return Builder<ConsumableRequestForm>
     */
    private function buildQuery(array $filters): Builder
    {
        $user = auth()->user();
        $canApprove = $user->can('create', Consumable::class)
            || $user->can('consumables.purchase.approve');

        $query = ConsumableRequestForm::query();

        if (! $canApprove) {
            $query->where('user_id', $user->id);
        }

        return $query
            ->when($filters['search'], function ($q) use ($filters): void {
                $q->where(function ($q2) use ($filters): void {
                    $q2->where('form_no', 'like', "%{$filters['search']}%")
                        ->orWhere('applicant_name', 'like', "%{$filters['search']}%");
                });
            })
            ->when($filters['form_no'], fn ($q) => $q->where('form_no', 'like', "%{$filters['form_no']}%"))
            ->when($filters['applicant_name'], fn ($q) => $q->where('applicant_name', 'like', "%{$filters['applicant_name']}%"))
            ->when($filters['department'], fn ($q) => $q->where('department', 'like', "%{$filters['department']}%"))
            ->when($filters['employee_number'], fn ($q) => $q->where('employee_number', 'like', "%{$filters['employee_number']}%"))
            ->when($filters['category'], fn ($q) => $q->where('requested_category_name', 'like', "%{$filters['category']}%"))
            ->when($filters['assigned_consumable_name'], fn ($q) => $q->where('assigned_consumable_name', 'like', "%{$filters['assigned_consumable_name']}%"))
            ->when($filters['status'], fn ($q) => $q->where('status', $filters['status']))
            ->when($filters['date_start'], fn ($q) => $q->whereDate('created_at', '>=', $filters['date_start']))
            ->when($filters['date_end'], fn ($q) => $q->whereDate('created_at', '<=', $filters['date_end']));
    }
}
