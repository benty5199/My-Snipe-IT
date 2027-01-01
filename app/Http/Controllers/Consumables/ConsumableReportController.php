<?php

namespace App\Http\Controllers\Consumables;

use App\Enums\ConsumableRequestFormState;
use App\Helpers\Helper;
use App\Http\Controllers\Controller;
use App\Models\Consumable;
use App\Models\ConsumableRequestForm;
use App\Models\Setting;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Throwable;

/**
 * 耗材报表 —— 领用申请趋势统计。
 *
 * 统计口径（与 docs/耗材报表/QUICK_SPEC.md 一致）：
 *   - 仅统计终审通过（approved）的申请单；
 *   - 数量优先取实际分配量 assigned_quantity，为空回退申请量 requested_quantity；
 *   - 单价取耗材档案 consumables.default_purchase_cost（不含税），税率取 tax_rate；
 *   - 月份归属按提交时间 created_at；
 *   - 具备耗材管理（create Consumable）或采购审批（consumables.purchase.approve）
 *     权限的账号看全量，其他账号仅本人数据 —— 与耗材记录页口径一致。
 *
 * 两个入口：
 *   - index()：报表页面（表格 + 图表），首屏数据由服务端内联；
 *   - data()：JSON 数据端点，供前端切换维度 / 周期 / 含税口径时重新取数。
 */
class ConsumableReportController extends Controller
{
    /**
     * 分组维度白名单。
     *
     * 表格视图用单一维度（category / consumable / department），
     * 图表视图用两级组合维度（外层 → 内层）。
     */
    private const DIMENSIONS = ['category', 'consumable', 'department', 'category_consumable', 'department_category'];

    /** 维度中文名；有 inner 的即为两级组合维度。 */
    private const DIMENSION_LABELS = [
        'category' => ['outer' => '耗材类型'],
        'consumable' => ['outer' => '耗材名称'],
        'department' => ['outer' => '部门'],
        'category_consumable' => ['outer' => '耗材类型', 'inner' => '耗材名称'],
        'department_category' => ['outer' => '部门', 'inner' => '耗材类型'],
    ];

    /** 成本口径白名单：不含税 / 含税。 */
    private const TAX_MODES = ['exclusive', 'inclusive'];

    /** 默认统计月份数（表格固定 12 列）。 */
    private const DEFAULT_MONTHS = 12;

    /** 单次统计的最大月份跨度，避免超大区间拖慢查询。 */
    private const MAX_MONTHS = 36;

    /**
     * 报表页面。
     */
    public function index(Request $request): View
    {
        $filters = $this->normalizeFilters($request);

        return view('consumables.report.index', [
            'filters' => $filters,
            'payload' => $this->aggregate($filters),
            'colors' => $this->chartColors(),
            'currency' => Setting::getSettings()->default_currency ?: 'CNY',
        ]);
    }

    /**
     * 报表数据（JSON），参数与页面一致。
     */
    public function data(Request $request): JsonResponse
    {
        return response()->json($this->aggregate($this->normalizeFilters($request)));
    }

    /**
     * 报表色板。
     *
     * Helper::defaultChartColors() 的签名是按索引返回**单个**颜色字符串
     * （return $colors[$index]），因此这里取前 12 个索引组装成数组，
     * 供前端饼图 / 柱状图按维度项区分颜色。
     *
     * @return list<string>
     */
    private function chartColors(): array
    {
        $colors = [];

        for ($index = 0; $index < 12; $index++) {
            $colors[] = Helper::defaultChartColors($index);
        }

        return $colors;
    }

    /**
     * 归一化查询参数：维度/税口径白名单、日期回退、区间交换、月份上限。
     *
     * @return array{dimension:string,tax:string,months:int,start:CarbonImmutable,end:CarbonImmutable,canApprove:bool}
     */
    private function normalizeFilters(Request $request): array
    {
        $dimension = (string) $request->query('dimension', 'category');
        if (! in_array($dimension, self::DIMENSIONS, true)) {
            $dimension = 'category';
        }

        $tax = (string) $request->query('tax', 'exclusive');
        if (! in_array($tax, self::TAX_MODES, true)) {
            $tax = 'exclusive';
        }

        $months = (int) $request->query('months', self::DEFAULT_MONTHS);
        if ($months < 1) {
            $months = self::DEFAULT_MONTHS;
        }
        $months = min($months, self::MAX_MONTHS);

        $startMonth = $this->parseMonth($request->query('start_month'));
        $startDate = $this->parseDate($request->query('start'));
        $endDate = $this->parseDate($request->query('end'));

        if ($startMonth !== null) {
            // 表格模式：给定起始月份，固定统计 months 个月。
            $start = $startMonth->startOfMonth();
            $end = $start->addMonthsNoOverflow($months)->subDay()->endOfDay();
        } else {
            // 图表模式：给定日期区间；缺失或非法时回退「最近 months 个月」。
            $start = ($startDate ?? CarbonImmutable::now()->subMonthsNoOverflow($months - 1))->startOfMonth();
            $end = ($endDate ?? $start->addMonthsNoOverflow($months)->subDay())->endOfDay();

            // 起止颠倒时交换，避免空结果。
            if ($start->greaterThan($end)) {
                [$start, $end] = [$end->startOfMonth(), $start->endOfDay()];
            }

            // 跨度保护：最多 MAX_MONTHS 个月。
            $limitEnd = $start->addMonthsNoOverflow(self::MAX_MONTHS)->subDay()->endOfDay();
            if ($end->greaterThan($limitEnd)) {
                $end = $limitEnd;
            }
        }

        return [
            'dimension' => $dimension,
            'tax' => $tax,
            'months' => $months,
            'start' => $start,
            'end' => $end,
            'canApprove' => $this->canApprove(),
        ];
    }

    /**
     * 聚合：一次取数后在 PHP 侧按月 × 维度累计数量与成本。
     *
     * @param  array{dimension:string,tax:string,months:int,start:CarbonImmutable,end:CarbonImmutable,canApprove:bool}  $filters
     * @return array<string, mixed>
     */
    private function aggregate(array $filters): array
    {
        $months = $this->monthKeys($filters['start'], $filters['end']);

        $forms = $this->baseQuery($filters)->get([
            'id',
            'department',
            'requested_category_name',
            'assigned_consumable_id',
            'assigned_consumable_name',
            'assigned_quantity',
            'requested_quantity',
            'created_at',
        ]);

        /** @var array<string, array<string, mixed>> $series 外层维度分组 */
        $series = [];
        $missingPrice = [];
        $dimension = $filters['dimension'];

        foreach ($forms as $form) {
            $outerKey = $this->outerKey($form, $dimension);
            $innerKey = $this->innerKey($form, $dimension);
            $month = $form->created_at?->format('Y-m') ?? '';
            $qty = $this->quantity($form);
            $cost = $this->cost($form, $filters['tax']);

            if (! isset($series[$outerKey])) {
                $series[$outerKey] = $this->emptyBucket($outerKey, $months);
            }

            // 仅两级组合维度才生成子级明细
            if ($innerKey !== null && ! isset($series[$outerKey]['children'][$innerKey])) {
                $series[$outerKey]['children'][$innerKey] = $this->emptyBucket($innerKey, $months);
            }

            // 只在命中所选月份窗口内累计，确保「月度合计」与「总计」始终一致
            // （越界记录不计入，避免 KPI 总量大于表格合计）。
            if (isset($series[$outerKey]['monthly_qty'][$month])) {
                $this->accumulate($series[$outerKey], $month, $qty, $cost);

                if ($innerKey !== null) {
                    $this->accumulate($series[$outerKey]['children'][$innerKey], $month, $qty, $cost);
                }
            }

            $unit = $form->assignedConsumable?->default_purchase_cost;
            if ($unit === null || (float) $unit <= 0) {
                $name = $form->assigned_consumable_name
                    ?: ($form->requested_category_name ?: '未分配耗材');
                if (! in_array($name, $missingPrice, true)) {
                    $missingPrice[] = $name;
                }
            }
        }

        // 饼图与图例按数量从大到小，避免扇区杂乱；子层同样排序。
        $series = $this->sortSeries($series);

        $totals = [
            'monthly_qty' => array_fill_keys($months, 0),
            'monthly_cost' => array_fill_keys($months, 0.0),
            'total_qty' => 0,
            'total_cost' => 0.0,
        ];

        foreach ($series as $row) {
            foreach ($months as $month) {
                $totals['monthly_qty'][$month] += $row['monthly_qty'][$month];
                $totals['monthly_cost'][$month] += $row['monthly_cost'][$month];
            }
            $totals['total_qty'] += $row['total_qty'];
            $totals['total_cost'] += $row['total_cost'];
        }

        return [
            'months' => $months,
            'dimension' => $filters['dimension'],
            'labels' => self::DIMENSION_LABELS[$filters['dimension']],
            'tax' => $filters['tax'],
            'series' => array_values(array_map(fn (array $row): array => $this->roundRow($row), $series)),
            'totals' => $this->roundRow($totals),
            'missing_price' => [
                'count' => count($missingPrice),
                'names' => array_slice($missingPrice, 0, 5),
            ],
            'currency' => Setting::getSettings()->default_currency ?: 'CNY',
            'empty' => $forms->isEmpty(),
            'range' => [
                'start' => $filters['start']->toDateString(),
                'end' => $filters['end']->toDateString(),
            ],
        ];
    }

    /**
     * 报表基础查询：approved + 时间窗口 + 权限过滤。
     *
     * @param  array{dimension:string,tax:string,months:int,start:CarbonImmutable,end:CarbonImmutable,canApprove:bool}  $filters
     */
    private function baseQuery(array $filters): Builder
    {
        return ConsumableRequestForm::query()
            ->where('status', ConsumableRequestFormState::Approved->value)
            ->whereBetween('created_at', [$filters['start']->startOfDay(), $filters['end']->endOfDay()])
            ->when(! $filters['canApprove'], fn (Builder $query): Builder => $query->where('user_id', Auth::id()))
            ->with('assignedConsumable:id,name,default_purchase_cost,tax_rate')
            ->orderBy('created_at');
    }

    /**
     * 生成月份键列表（YYYY-MM）。
     *
     * @return list<string>
     */
    private function monthKeys(CarbonImmutable $start, CarbonImmutable $end): array
    {
        $keys = [];
        $cursor = $start->startOfMonth();
        $last = $end->startOfMonth();

        while ($cursor->lessThanOrEqualTo($last) && count($keys) < self::MAX_MONTHS) {
            $keys[] = $cursor->format('Y-m');
            $cursor = $cursor->addMonthNoOverflow();
        }

        return $keys;
    }

    /**
     * 外层分组键：单一维度直接取其本身，组合维度取第一级。
     */
    private function outerKey(ConsumableRequestForm $form, string $dimension): string
    {
        return match ($dimension) {
            'department', 'department_category' => $form->department ?: '未填写部门',
            'consumable' => $form->assigned_consumable_name
                ?: ($form->requested_category_name ?: '未分配耗材'),
            default => $form->requested_category_name ?: '未填写类型',
        };
    }

    /**
     * 内层分组键：仅两级组合维度返回，单一维度返回 null。
     */
    private function innerKey(ConsumableRequestForm $form, string $dimension): ?string
    {
        return match ($dimension) {
            'category_consumable' => $form->assigned_consumable_name
                ?: ($form->requested_category_name ?: '未分配耗材'),
            'department_category' => $form->requested_category_name ?: '未填写类型',
            default => null,
        };
    }

    /**
     * 初始化一个分组桶（月度数量/成本按月份键预填 0）。
     *
     * @param  list<string>  $months
     * @return array<string, mixed>
     */
    private function emptyBucket(string $key, array $months): array
    {
        return [
            'key' => $key,
            'monthly_qty' => array_fill_keys($months, 0),
            'monthly_cost' => array_fill_keys($months, 0.0),
            'total_qty' => 0,
            'total_cost' => 0.0,
        ];
    }

    /**
     * 向分组桶累加一个月的数量与成本。
     *
     * @param  array<string, mixed>  $bucket
     */
    private function accumulate(array &$bucket, string $month, int $qty, float $cost): void
    {
        $bucket['monthly_qty'][$month] += $qty;
        $bucket['monthly_cost'][$month] += $cost;
        $bucket['total_qty'] += $qty;
        $bucket['total_cost'] += $cost;
    }

    /**
     * 外层与内层均按数量降序排序，供饼图与柱状图稳定取色。
     *
     * @param  array<string, array<string, mixed>>  $series
     * @return array<string, array<string, mixed>>
     */
    private function sortSeries(array $series): array
    {
        uasort($series, static fn (array $a, array $b): int => $b['total_qty'] <=> $a['total_qty']);

        foreach ($series as &$row) {
            if (isset($row['children'])) {
                uasort($row['children'], static fn (array $a, array $b): int => $b['total_qty'] <=> $a['total_qty']);
                $row['children'] = array_values($row['children']);
            }
        }
        unset($row);

        return $series;
    }

    /**
     * 数量口径：实际分配量优先，为空回退申请量。
     */
    private function quantity(ConsumableRequestForm $form): int
    {
        return (int) ($form->assigned_quantity ?: $form->requested_quantity ?: 0);
    }

    /**
     * 成本：数量 × 不含税单价；含税口径再乘 (1 + 税率/100)。
     */
    private function cost(ConsumableRequestForm $form, string $tax): float
    {
        $unit = (float) ($form->assignedConsumable?->default_purchase_cost ?? 0);

        if ($unit <= 0) {
            return 0.0;
        }

        $cost = $this->quantity($form) * $unit;

        if ($tax === 'inclusive') {
            $rate = (float) ($form->assignedConsumable?->tax_rate ?? 0);
            $cost *= 1 + $rate / 100;
        }

        return $cost;
    }

    /**
     * 成本保留 2 位小数，避免浮点累计误差进入前端。
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function roundRow(array $row): array
    {
        foreach ($row['monthly_cost'] as $month => $value) {
            $row['monthly_cost'][$month] = round((float) $value, 2);
        }
        $row['total_cost'] = round((float) $row['total_cost'], 2);

        if (isset($row['children'])) {
            $row['children'] = array_map(fn (array $child): array => $this->roundRow($child), $row['children']);
        }

        return $row;
    }

    /**
     * 解析 YYYY-MM 月份；非法返回 null。
     */
    private function parseMonth(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}$/', $value) !== 1) {
            return null;
        }

        try {
            $parsed = CarbonImmutable::createFromFormat('Y-m-d', $value.'-01');

            return $parsed instanceof CarbonImmutable ? $parsed->startOfMonth() : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * 解析 YYYY-MM-DD 日期；非法返回 null。
     */
    private function parseDate(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }

        try {
            return CarbonImmutable::parse($value);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * 是否具备全量数据权限（与耗材记录页同一口径）。
     */
    private function canApprove(): bool
    {
        return Gate::allows('create', Consumable::class)
            || Gate::allows('consumables.purchase.approve');
    }
}
