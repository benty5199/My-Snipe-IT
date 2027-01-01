{{--
    耗材报表 —— 领用申请趋势统计。

    两种形式：
      - 表格：行 = 维度项（耗材类型 / 具体耗材 / 部门），列 = 12 个月 + 合计；
      - 图表：饼图 1（申请量）、饼图 2（成本）、柱状图 + 总量趋势线。

    口径见 App\Http\Controllers\Consumables\ConsumableReportController。
    首屏数据由服务端内联（$payload），前端切换维度/周期/税口径时走
    consumables.report.data 重新取数。
--}}
@extends('layouts/default')

@section('title')
    耗材报表
    @parent
@stop

@section('content')
    <style>
        /* 报表视觉层：精炼数据仪表盘 —— 冷灰底 + 单一强调色，靠层次与密度取胜 */
        .rpt-page {
            --rpt-accent: #2f7fb8;
            --rpt-accent-soft: #eaf3fa;
            --rpt-ink: #243447;
            --rpt-muted: #8896a6;
            --rpt-line: #e8edf2;
        }

        .rpt-page .rpt-head { margin-bottom: 12px; }
        .rpt-page .rpt-head h2 { margin: 0 0 4px; font-size: 22px; font-weight: 600; letter-spacing: .01em; color: var(--rpt-ink); }
        .rpt-page .rpt-head p { margin: 0; font-size: 12px; color: var(--rpt-muted); }

        /* KPI 概览 */
        .rpt-kpi-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 12px; margin-bottom: 14px; }
        .rpt-kpi {
            position: relative; padding: 14px 16px 13px; background: #fff;
            border: 1px solid var(--rpt-line); border-radius: 10px; overflow: hidden;
            transition: transform .18s ease, box-shadow .18s ease;
        }
        .rpt-kpi::before { content: ''; position: absolute; top: 0; bottom: 0; left: 0; width: 3px; background: var(--rpt-accent); }
        .rpt-kpi:hover { transform: translateY(-2px); box-shadow: 0 10px 22px rgba(36, 52, 71, .09); }
        .rpt-kpi-label { font-size: 11px; letter-spacing: .08em; text-transform: uppercase; color: var(--rpt-muted); }
        .rpt-kpi-value { margin-top: 4px; font-size: 24px; font-weight: 600; line-height: 1.15; color: var(--rpt-ink); font-variant-numeric: tabular-nums; }
        .rpt-kpi-sub { margin-top: 2px; font-size: 11px; color: var(--rpt-muted); }

        /* 工具栏 */
        .report-toolbar-row { display: flex; flex-wrap: wrap; align-items: center; gap: 10px 14px; }
        .report-toolbar-row + .report-toolbar-row { margin-top: 10px; padding-top: 10px; border-top: 1px dashed var(--rpt-line); }
        .report-opt { display: inline-flex; align-items: center; gap: 6px; }
        .report-opt > label { margin: 0; font-weight: normal; font-size: 12px; color: var(--rpt-muted); white-space: nowrap; }
        .report-opt .unit { font-size: 12px; color: var(--rpt-muted); }
        .rpt-page .box { border-radius: 10px; box-shadow: 0 1px 2px rgba(16, 36, 54, .05); }

        /* 表格：粘性表头 + 斑马纹 + 峰值高亮 */
        .report-table { font-size: 12px; margin-bottom: 0; font-variant-numeric: tabular-nums; }
        .report-table th, .report-table td { white-space: nowrap; vertical-align: middle; }
        .report-table thead th {
            position: sticky; top: 0; z-index: 2;
            background: #f7fafc; color: #5a6b7c; font-weight: 600;
            border-bottom: 2px solid #e2e9f0 !important;
        }
        .report-table tbody tr:nth-child(even) { background: #fbfdff; }
        .report-table tbody tr:hover { background: #f3f9ff; }
        .report-table .dim-col { min-width: 140px; font-weight: 600; color: var(--rpt-ink); }
        .report-table td.cell-peak { background: var(--rpt-accent-soft); color: #1f6fa8; font-weight: 600; }
        .report-table tbody tr:hover td.cell-peak { background: #dceefc; }
        .report-table tr.total-row td { background: #f0f6fb; font-weight: 600; color: #2c4356; border-top: 2px solid #dbe6f0; }

        /* 卡片 */
        .rpt-card-head { display: flex; align-items: center; justify-content: space-between; }
        .rpt-card-title { display: inline-flex; align-items: center; font-size: 13px !important; font-weight: 600 !important; color: #41546a !important; }
        .rpt-dot { display: inline-block; width: 8px; height: 8px; margin-right: 8px; border-radius: 50%; background: var(--rpt-accent); box-shadow: 0 0 0 3px rgba(47, 127, 184, .14); }
        .rpt-card-hint { font-size: 11px; color: var(--rpt-muted); }

        /* 双列饼图卡片等高（标题长短、空态提示不同也不塌陷） */
        .rpt-card-row { display: flex; flex-wrap: wrap; }
        .rpt-card-row > [class*="col-"] { display: flex; }
        .rpt-card-row .rpt-card { display: flex; flex-direction: column; width: 100%; }
        .rpt-card-row .rpt-card > .box-body { flex: 1; }
        .rpt-empty { padding: 30px 0; text-align: center; color: var(--rpt-muted); }

        /* 入场动画 */
        @keyframes rptRise { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: none; } }
        .rpt-anim { animation: rptRise .45s cubic-bezier(.22, .61, .36, 1) both; }
        .rpt-anim[data-delay="1"] { animation-delay: .06s; }
        .rpt-anim[data-delay="2"] { animation-delay: .12s; }
        .rpt-anim[data-delay="3"] { animation-delay: .18s; }
        .rpt-anim[data-delay="4"] { animation-delay: .24s; }

        /* 深色模式 */
        [data-theme="dark"] .rpt-page .rpt-head h2 { color: #e6edf3; }
        [data-theme="dark"] .rpt-kpi { background: #1f2933; border-color: #2c3947; }
        [data-theme="dark"] .rpt-kpi-value { color: #e6edf3; }
        [data-theme="dark"] .report-table thead th { background: #243140; color: #a9b7c6; border-bottom-color: #334556 !important; }
        [data-theme="dark"] .report-table tbody tr:nth-child(even) { background: #22303e; }
        [data-theme="dark"] .report-table tbody tr:hover { background: #283a4b; }
        [data-theme="dark"] .report-table td.cell-peak { background: #1d3b52; color: #7fc3f0; }
        [data-theme="dark"] .report-table tr.total-row td { background: #243140; color: #cfdae5; border-top-color: #334556; }
    </style>

    <div class="rpt-page">
    <div class="row rpt-head">
        <div class="col-md-12">
            <h2>耗材报表</h2>
            <p>统计口径：仅统计终审通过的耗材领用申请；数量按实际分配量（为空时取申请量）；成本 = 数量 × 耗材档案单价（不含税），含税口径再乘（1 + 税率）。</p>
        </div>
    </div>

    {{-- KPI 概览：随维度/周期/税口径实时刷新 --}}
    <div class="rpt-kpi-grid rpt-anim" id="rpt-kpi">
        <div class="rpt-kpi">
            <div class="rpt-kpi-label">总领用量</div>
            <div class="rpt-kpi-value" id="kpi-qty">—</div>
            <div class="rpt-kpi-sub">实际分配量口径</div>
        </div>
        <div class="rpt-kpi">
            <div class="rpt-kpi-label">总成本</div>
            <div class="rpt-kpi-value" id="kpi-cost">—</div>
            <div class="rpt-kpi-sub" id="kpi-cost-sub">不含税</div>
        </div>
        <div class="rpt-kpi">
            <div class="rpt-kpi-label">维度项数</div>
            <div class="rpt-kpi-value" id="kpi-series">—</div>
            <div class="rpt-kpi-sub" id="kpi-series-sub">耗材类型</div>
        </div>
        <div class="rpt-kpi">
            <div class="rpt-kpi-label">统计月份</div>
            <div class="rpt-kpi-value" id="kpi-months">—</div>
            <div class="rpt-kpi-sub" id="kpi-months-sub">—</div>
        </div>
    </div>

    <div class="box box-default">
        <div class="box-body">
            {{-- 第一行：所有按钮（报表形式 / 维度 / 成本口径 / 柱状图指标） --}}
            <div class="report-toolbar-row">
                <div class="btn-group btn-group-sm" id="view-switch" role="group">
                    <button type="button" class="btn btn-primary" data-view="table">
                        <i class="fa fa-table"></i> 表格
                    </button>
                    <button type="button" class="btn btn-default" data-view="chart">
                        <i class="fa fa-pie-chart"></i> 图表
                    </button>
                </div>

                {{-- 表格视图：单一维度统计 --}}
                <span class="report-opt" id="dimension-single-wrap">
                    <label for="dimension">统计维度</label>
                    <select id="dimension" class="form-control input-sm" style="width: 130px;">
                        <option value="category">耗材类型</option>
                        <option value="consumable">耗材名称</option>
                        <option value="department">部门</option>
                    </select>
                </span>

                {{-- 图表视图：两级组合维度 --}}
                <span class="report-opt" id="dimension-switch-wrap" style="display: none;">
                    <label>统计维度</label>
                    <div class="btn-group btn-group-sm" id="dimension-switch" role="group">
                        <button type="button" class="btn btn-primary" data-dimension="category_consumable">耗材类型</button>
                        <button type="button" class="btn btn-default" data-dimension="department_category">部门</button>
                    </div>
                </span>

                <span class="report-opt" id="chart-options" style="display: none;">
                    <label>成本口径</label>
                    <div class="btn-group btn-group-sm" id="tax-switch" role="group">
                        <button type="button" class="btn btn-primary" data-tax="exclusive">不含税</button>
                        <button type="button" class="btn btn-default" data-tax="inclusive">含税</button>
                    </div>
                    <label style="margin-left: 8px;">柱状图指标</label>
                    <div class="btn-group btn-group-sm" id="metric-switch" role="group">
                        <button type="button" class="btn btn-primary" data-metric="qty">数量</button>
                        <button type="button" class="btn btn-default" data-metric="cost">成本</button>
                    </div>
                </span>
            </div>

            {{-- 第二行：时间范围 --}}
            <div class="report-toolbar-row">
                <span class="report-opt" id="table-period">
                    <label for="start_year">起始月份</label>
                    <select id="start_year" class="form-control input-sm" style="width: 100px;"></select>
                    <span class="unit">年</span>
                    <select id="start_month" class="form-control input-sm" style="width: 72px;"></select>
                    <span class="unit">月</span>
                </span>

                <span class="report-opt" id="chart-period" style="display: none;">
                    <label for="date_start">统计周期</label>
                    <input type="date" id="date_start" class="form-control input-sm" style="width: 150px;"
                           value="{{ $filters['start']->toDateString() }}">
                    <span class="unit">至</span>
                    <input type="date" id="date_end" class="form-control input-sm" style="width: 150px;"
                           value="{{ $filters['end']->toDateString() }}">
                </span>
            </div>
        </div>
    </div>

    {{-- 表格形式 --}}
    <div class="box box-default rpt-card rpt-anim" id="view-table" data-delay="1">
        <div class="box-header with-border rpt-card-head">
            <h3 class="box-title rpt-card-title"><span class="rpt-dot"></span>每月领用总量</h3>
            <span class="rpt-card-hint" id="table-range-hint"></span>
        </div>
        <div class="box-body table-responsive" id="report-table"></div>
    </div>

    {{-- 图表形式 --}}
    <div id="view-chart" style="display: none;">
        <div class="row rpt-card-row">
            <div class="col-md-6">
                <div class="box box-default rpt-card rpt-anim" data-delay="2">
                    <div class="box-header with-border rpt-card-head">
                        <h3 class="box-title rpt-card-title"><span class="rpt-dot"></span>耗材申请量占比</h3>
                        <span class="rpt-card-hint">按数量</span>
                    </div>
                    <div class="box-body">
                        <div style="display: flex; height: 320px;">
                            <div style="position: relative; flex: 1; min-width: 0;">
                                <canvas id="chart-pie-qty"></canvas>
                                <div class="rpt-pie-center" id="pie-qty-center" style="display: none; position: absolute; left: 50%; top: 50%; transform: translate(-50%, -50%); text-align: center; pointer-events: none; width: 96px;">
                                    <span class="rpt-pie-center-title" style="display: block; font-size: 11px; font-weight: 700; color: #999; line-height: 1.2; white-space: nowrap;">耗材领用量分布</span>
                                    <strong class="rpt-pie-center-value" id="pie-qty-center-value" style="display: block; font-size: 24px; font-weight: 800; line-height: 1.1; margin-top: 1px;"></strong>
                                </div>
                            </div>
                            <div class="rpt-pie-legend" id="chart-pie-qty-legend" style="flex: 0 0 128px; width: 128px; overflow-y: auto; padding: 6px 0 6px 10px;"></div>
                        </div>
                        <p class="rpt-empty" id="pie-qty-empty" style="display: none;">所选周期内暂无可统计的领用数量</p>
                    </div>
                </div>
            </div>

            <div class="col-md-6">
                <div class="box box-default rpt-card rpt-anim" data-delay="3">
                    <div class="box-header with-border rpt-card-head">
                        <h3 class="box-title rpt-card-title"><span class="rpt-dot"></span>耗材成本占比</h3>
                        <span class="rpt-card-hint" id="pie-cost-tax-label"></span>
                    </div>
                    <div class="box-body">
                        <div style="display: flex; height: 320px;">
                            <div style="position: relative; flex: 1; min-width: 0;">
                                <canvas id="chart-pie-cost"></canvas>
                                <div class="rpt-pie-center" id="pie-cost-center" style="display: none; position: absolute; left: 50%; top: 50%; transform: translate(-50%, -50%); text-align: center; pointer-events: none; width: 96px;">
                                    <span class="rpt-pie-center-title" style="display: block; font-size: 11px; font-weight: 700; color: #999; line-height: 1.2; white-space: nowrap;">耗材成本分布</span>
                                    <strong class="rpt-pie-center-value" id="pie-cost-center-value" style="display: block; font-size: 20px; font-weight: 800; line-height: 1.1; margin-top: 1px;"></strong>
                                </div>
                            </div>
                            <div class="rpt-pie-legend" id="chart-pie-cost-legend" style="flex: 0 0 128px; width: 128px; overflow-y: auto; padding: 6px 0 6px 10px;"></div>
                        </div>
                        <p class="rpt-empty" id="pie-cost-empty" style="display: none;">暂无可统计成本（耗材档案未维护单价）</p>
                    </div>
                </div>
            </div>
        </div>

        <div class="row">
            <div class="col-md-12">
                <div class="box box-default rpt-card rpt-anim" data-delay="4">
                    <div class="box-header with-border rpt-card-head">
                        <h3 class="box-title rpt-card-title"><span class="rpt-dot"></span>按月用量与总量趋势</h3>
                        <span class="rpt-card-hint" id="bar-metric-hint">数量</span>
                    </div>
                    <div class="box-body">
                        <div style="position: relative; height: 360px;">
                            <canvas id="chart-bar"></canvas>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    </div>
@stop

@push('js')
    <script src="{{ url(mix('js/dist/Chart.min.js')) }}"></script>
    <script nonce="{{ csrf_token() }}">

        var reportData = @json($payload);
        var palette = @json($colors);
        var currency = @json($currency ?? 'CNY');

        var state = {
            view: 'table',
            // 图表视图默认两级组合维度；表格视图默认单一维度
            dimension: 'category_consumable',
            dimensionSingle: reportData.dimension || 'category',
            tax: reportData.tax || 'exclusive',
            metric: 'qty',
            startMonth: '{{ $filters['start']->format('Y-m') }}',
            dateStart: '{{ $filters['start']->toDateString() }}',
            dateEnd: '{{ $filters['end']->toDateString() }}'
        };

        var charts = {};

        function esc(value) {
            return String(value).replace(/[&<>"']/g, function (c) {
                return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c];
            });
        }

        function fmtNumber(value) {
            return Number(value || 0).toLocaleString('zh-CN');
        }

        function fmtMoney(value) {
            return currency + ' ' + Number(value || 0).toLocaleString('zh-CN', {
                minimumFractionDigits: 2,
                maximumFractionDigits: 2
            });
        }

        function fontColor() {
            return document.documentElement.getAttribute('data-theme') === 'dark' ? '#cccccc' : '#666666';
        }

        var DIM_LABELS = {
            category: {outer: '耗材类型'},
            consumable: {outer: '耗材名称'},
            department: {outer: '部门'},
            category_consumable: {outer: '耗材类型', inner: '耗材名称'},
            department_category: {outer: '部门', inner: '耗材类型'}
        };

        function dimLabels(data) {
            if (data && data.labels && data.labels.outer) {
                return data.labels;
            }

            return DIM_LABELS[(data && data.dimension) || state.dimension] || {outer: '维度', inner: '子项'};
        }

        /* 内环统一使用 web 主色调；外环按外层分组分色调，见 renderPie。 */
        var MAIN_COLOR = '#3c8dbc';

        /**
         * 取第 index 个分组的颜色。
         * 前 N 个用项目色板保证品牌一致；超出后按黄金角生成色相，
         * 后续新增耗材类型 / 耗材 / 部门时不会出现撞色。
         */
        function colorAt(index) {
            if (index < palette.length) {
                return palette[index];
            }

            return 'hsl(' + Math.round((index * 137.508) % 360) + ', 62%, 48%)';
        }

        /* FontAwesome 4 图标码点：按类型名关键词匹配，未知类型兜底为标签图标。 */
        var TYPE_ICONS = [
            {match: ['硒鼓', '墨粉', '碳粉', '鼓', '粉盒'], icon: '\uf02f'},
            {match: ['色带', '碳带', 'ribbon'], icon: '\uf02a'},
            {match: ['墨水', 'ink', '水'], icon: '\uf043'},
            {match: ['盒', 'box'], icon: '\uf187'}
        ];

        function iconFor(name) {
            var text = String(name || '');

            for (var i = 0; i < TYPE_ICONS.length; i++) {
                for (var j = 0; j < TYPE_ICONS[i].match.length; j++) {
                    if (text.indexOf(TYPE_ICONS[i].match[j]) !== -1) {
                        return TYPE_ICONS[i].icon;
                    }
                }
            }

            return '\uf02b';
        }

        /* 在内环扇区内绘制「图标 + 类型名」，扇区过窄时只画图标避免重叠。 */
        Chart.plugins.register({
            afterDatasetsDraw: function (chart) {
                var items = chart.innerItems;
                if (!items || !items.length) {
                    return;
                }

                var meta = chart.getDatasetMeta(1);
                if (!meta || !meta.data || meta.hidden) {
                    return;
                }

                var ctx = chart.chart.ctx;
                ctx.save();
                ctx.textAlign = 'center';
                ctx.textBaseline = 'middle';
                ctx.fillStyle = '#ffffff';

                meta.data.forEach(function (arc, index) {
                    var item = items[index];
                    if (!item || !arc._model) {
                        return;
                    }

                    var model = arc._model;
                    var sweep = Math.abs(model.endAngle - model.startAngle);
                    var angle = (model.startAngle + model.endAngle) / 2;
                    var radius = (model.outerRadius + model.innerRadius) / 2;
                    var cx = model.x + Math.cos(angle) * radius;
                    var cy = model.y + Math.sin(angle) * radius;
                    var hasText = sweep > 0.38;

                    if (hasText) {
                        ctx.font = '13px "FontAwesome"';
                        ctx.fillText(item.icon, cx, cy - 8);
                        ctx.font = 'bold 12px "Microsoft YaHei", "PingFang SC", sans-serif';
                        ctx.fillText(item.text.length > 5 ? item.text.slice(0, 5) : item.text, cx, cy + 8);
                    } else {
                        ctx.font = '12px "FontAwesome"';
                        ctx.fillText(item.icon, cx, cy);
                    }
                });

                ctx.restore();
            }
        });

        /* 同色系明暗变体：父级取色板原色，子级在同一色相上递减亮度，眼睛能看出归属。 */
        function shadeColor(hex, factor) {
            var h = String(hex || '#008941').replace('#', '');
            if (h.length === 3) {
                h = h[0] + h[0] + h[1] + h[1] + h[2] + h[2];
            }

            var r = parseInt(h.substring(0, 2), 16);
            var g = parseInt(h.substring(2, 4), 16);
            var b = parseInt(h.substring(4, 6), 16);

            if (isNaN(r) || isNaN(g) || isNaN(b)) {
                return hex;
            }

            r = Math.max(0, Math.min(255, Math.round(r * factor)));
            g = Math.max(0, Math.min(255, Math.round(g * factor)));
            b = Math.max(0, Math.min(255, Math.round(b * factor)));

            return 'rgb(' + r + ',' + g + ',' + b + ')';
        }

        function childShades(count) {
            var out = [];
            var step = count > 1 ? 0.52 / (count - 1) : 0;

            for (var i = 0; i < count; i++) {
                out.push(1 - step * i);
            }

            return out;
        }

        /* ---------------- KPI ---------------- */
        function renderKpi(data) {
            $('#kpi-qty').text(fmtNumber(data.totals.total_qty));
            $('#kpi-cost').text(fmtMoney(data.totals.total_cost));
            $('#kpi-cost-sub').text(state.tax === 'inclusive' ? '含税成本' : '不含税成本');
            var kpiLabels = dimLabels(data);
            $('#kpi-series').text(fmtNumber(data.series.length));
            $('#kpi-series-sub').text(kpiLabels.outer + (kpiLabels.inner ? '分组' : '口径'));
            $('#kpi-months').text(fmtNumber(data.months.length));
            $('#kpi-months-sub').text(data.range.start + ' ~ ' + data.range.end);
        }

        /* ---------------- 表格 ---------------- */
        function renderTable(data) {
            var labels = dimLabels(data);
            var hasInner = !!labels.inner;

            // 每月峰值：两级维度在子级取最高值，单一维度直接在外层取
            var columnMax = {};
            data.months.forEach(function (month) {
                var max = 0;
                data.series.forEach(function (row) {
                    var rows = hasInner ? (row.children || []) : [row];

                    rows.forEach(function (item) {
                        max = Math.max(max, Number(item.monthly_qty[month] || 0));
                    });
                });
                columnMax[month] = max;
            });

            var html = '<table class="table table-bordered table-condensed report-table">';
            html += '<thead><tr><th class="dim-col">' + esc(labels.outer) +
                (hasInner ? ' / ' + esc(labels.inner) : '') + '</th>';

            data.months.forEach(function (month) {
                html += '<th class="text-center">' + esc(month) + '</th>';
            });
            html += '<th class="text-center">合计</th></tr></thead><tbody>';

            if (!data.series.length) {
                html += '<tr><td colspan="' + (data.months.length + 2) + '" class="rpt-empty">' +
                    '所选周期内暂无已通过的领用申请</td></tr>';
            } else {
                data.series.forEach(function (row) {
                    // 单一维度：一行一维度项
                    if (!hasInner) {
                        html += '<tr><td class="dim-col">' + esc(row.key) + '</td>';
                        data.months.forEach(function (month) {
                            var single = Number(row.monthly_qty[month] || 0);
                            var singlePeak = single > 0 && single === columnMax[month] ? ' cell-peak' : '';

                            html += '<td class="text-right' + singlePeak + '">' + fmtNumber(single) + '</td>';
                        });
                        html += '<td class="text-right"><strong>' + fmtNumber(row.total_qty) + '</strong></td></tr>';

                        return;
                    }

                    // 两级维度：外层分组行（加粗汇总）
                    html += '<tr class="group-row"><td class="dim-col"><strong>' + esc(row.key) + '</strong></td>';
                    data.months.forEach(function (month) {
                        html += '<td class="text-right"><strong>' + fmtNumber(row.monthly_qty[month]) + '</strong></td>';
                    });
                    html += '<td class="text-right"><strong>' + fmtNumber(row.total_qty) + '</strong></td></tr>';

                    // 内层明细行：缩进展示
                    (row.children || []).forEach(function (child) {
                        html += '<tr class="sub-row"><td class="dim-col" style="padding-left: 24px;">' + esc(child.key) + '</td>';
                        data.months.forEach(function (month) {
                            var value = Number(child.monthly_qty[month] || 0);
                            var peak = value > 0 && value === columnMax[month] ? ' cell-peak' : '';

                            html += '<td class="text-right' + peak + '">' + fmtNumber(value) + '</td>';
                        });
                        html += '<td class="text-right">' + fmtNumber(child.total_qty) + '</td></tr>';
                    });
                });

                html += '<tr class="total-row"><td>合计</td>';
                data.months.forEach(function (month) {
                    html += '<td class="text-right">' + fmtNumber(data.totals.monthly_qty[month]) + '</td>';
                });
                html += '<td class="text-right">' + fmtNumber(data.totals.total_qty) + '</td></tr>';
            }

            html += '</tbody></table>';
            $('#report-table').html(html);
            $('#table-range-hint').text(data.range.start + ' ~ ' + data.range.end);
        }

        /* ---------------- 图表 ---------------- */
        function destroyChart(id) {
            if (charts[id]) {
                charts[id].destroy();
                charts[id] = null;
            }
        }

        function renderPie(id, data, metric, emptyId, centerId, tooltipFormatter) {
            destroyChart(id);

            var isCost = metric === 'cost';
            var valueOf = function (row) {
                return isCost ? Number(row.total_cost || 0) : Number(row.total_qty || 0);
            };

            var outerRows = data.series || [];
            var outerKeys = outerRows.map(function (row) { return row.key; });
            var outerValues = outerRows.map(valueOf);
            // 内环统一主色调，类型靠扇区内的图标与文字识别
            var outerColors = outerRows.map(function () { return MAIN_COLOR; });

            // 二级维度：外环为子级明细；单一维度：扇区即分组本身
            // 部门维度在饼图上只保留部门单环（柱状图仍按类型堆叠）
            var hasInner = !!dimLabels(data).inner && data.dimension !== 'department_category';
            var ringKeys = [];
            var ringValues = [];
            var ringColors = [];
            var hueStep = 360 / Math.max(1, outerRows.length);
            var baseHue = 202;

            if (hasInner) {
                outerRows.forEach(function (row) {
                    var kids = (row.children && row.children.length) ? row.children : [row];

                    kids.forEach(function (child) {
                        ringKeys.push(child.key);
                        ringValues.push(valueOf(child));
                    });
                });

                // 每个外层分组独占一个色调，组内耗材在该色调附近渐变
                outerRows.forEach(function (row, outerIndex) {
                    var kids = (row.children && row.children.length) ? row.children : [row];
                    var groupHue = (baseHue + outerIndex * hueStep) % 360;

                    kids.forEach(function (child, childIndex) {
                        var spread = kids.length > 1 ? (childIndex - (kids.length - 1) / 2) * 10 : 0;
                        var hue = Math.round((groupHue + spread + 360) % 360);
                        var light = Math.round(58 - childIndex * 4);

                        ringColors.push('hsl(' + hue + ',58%,' + light + '%)');
                    });
                });
            } else {
                // 单一维度：每个分组独占一个色调，分组越多色调越密
                outerRows.forEach(function (row, index) {
                    ringKeys.push(row.key);
                    ringValues.push(valueOf(row));
                    ringColors.push('hsl(' + Math.round((baseHue + index * hueStep) % 360) + ',58%,52%)');
                });
            }

            var total = ringValues.reduce(function (a, b) { return a + Number(b || 0); }, 0);
            var emptyEl = document.getElementById(emptyId);
            var centerEl = document.getElementById(centerId);

            if (emptyEl) {
                emptyEl.style.display = total > 0 ? 'none' : 'block';
            }
            if (centerEl) {
                centerEl.style.display = total > 0 ? 'block' : 'none';
            }

            var canvas = document.getElementById(id);
            if (!canvas) {
                return;
            }
            canvas.style.display = total > 0 ? 'block' : 'none';

            if (total <= 0) {
                return;
            }

            var labels = dimLabels(data);

            // Chart.js v2 中 dataset[0] 位于最外圈：外环放明细，内环放外层分组
            charts[id] = new Chart(canvas, {
                type: 'doughnut',
                data: {
                    labels: ringKeys,
                    // 双环：外环明细 + 内环分组；单环：只有分组
                    datasets: hasInner ? [
                        {
                            label: labels.inner,
                            data: ringValues,
                            backgroundColor: ringColors,
                            borderWidth: 1,
                            borderColor: '#fff'
                        },
                        {
                            label: labels.outer,
                            data: outerValues,
                            backgroundColor: outerColors,
                            borderWidth: 1,
                            borderColor: '#fff'
                        }
                    ] : [
                        {
                            label: labels.outer,
                            data: ringValues,
                            backgroundColor: ringColors,
                            borderWidth: 1,
                            borderColor: '#fff'
                        }
                    ]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    cutoutPercentage: 34,
                    legend: {display: false},
                    tooltips: {
                        callbacks: {
                            label: function (item) {
                                var isOuterRing = item.datasetIndex === 0;
                                var name = isOuterRing ? ringKeys[item.index] : outerKeys[item.index];
                                var value = isOuterRing ? ringValues[item.index] : outerValues[item.index];
                                var pct = total > 0 ? (Number(value) / total * 100).toFixed(1) : '0.0';
                                var prefix = isOuterRing ? '' : '【' + labels.outer + '】';

                                return ' ' + prefix + name + '：' + tooltipFormatter(value) + '（' + pct + '%）';
                            }
                        }
                    }
                }
            });

            // 内环扇区标签：图标 + 类型名，交给上方注册的插件绘制（单环时不画）
            charts[id].innerItems = hasInner ? outerRows.map(function (row) {
                return {icon: iconFor(row.key), text: row.key};
            }) : [];
            charts[id].update(0);

            var centerValueEl = document.getElementById(centerId + '-value');
            if (centerValueEl) {
                centerValueEl.textContent = tooltipFormatter(total);
            }

            // HTML 图例：颜色块 + 外环项名称（重名只列一次，维度二时即类型列表）
            var legendEl = document.getElementById(id + '-legend');
            if (legendEl) {
                var seen = {};
                var legendHtml = '';

                ringKeys.forEach(function (key, index) {
                    if (seen[key]) {
                        return;
                    }
                    seen[key] = true;

                    legendHtml += '<div style="display:flex;align-items:center;margin-bottom:6px;font-size:12px;line-height:1.35;">'
                        + '<span style="display:inline-block;width:10px;height:10px;border-radius:2px;margin-right:6px;flex:0 0 10px;background:' + ringColors[index] + ';"></span>'
                        + '<span style="color:' + fontColor() + ';word-break:break-word;">' + esc(key) + '</span>'
                        + '</div>';
                });

                legendEl.innerHTML = legendHtml;
            }
        }

        function renderBar(data) {
            var id = 'chart-bar';
            destroyChart(id);

            var metric = state.metric;
            var isCost = metric === 'cost';

            $('#bar-metric-hint').text(isCost ? '成本' : '数量');

            // 每个外层分组一根堆叠柱：同一 stack 内堆叠，不同 stack 并排成组
            var datasets = [];
            var legendGroups = [];

            (data.series || []).forEach(function (row, index) {
                var base = colorAt(index);
                var kids = (row.children && row.children.length) ? row.children : [row];
                var shades = childShades(kids.length);

                legendGroups.push({key: row.key, color: base});

                kids.forEach(function (child, childIndex) {
                    datasets.push({
                        type: 'bar',
                        label: row.key + ' · ' + child.key,
                        data: data.months.map(function (month) {
                            return isCost ? Number(child.monthly_cost[month] || 0) : Number(child.monthly_qty[month] || 0);
                        }),
                        backgroundColor: shadeColor(base, shades[childIndex]),
                        stack: 'group-' + index
                    });
                });
            });

            datasets.push({
                type: 'line',
                label: isCost ? '成本总量趋势' : '数量总量趋势',
                data: data.months.map(function (month) {
                    return isCost ? Number(data.totals.monthly_cost[month] || 0) : Number(data.totals.monthly_qty[month] || 0);
                }),
                borderColor: '#dd4b39',
                backgroundColor: '#dd4b39',
                borderWidth: 2,
                fill: false,
                pointRadius: 3,
                pointHoverRadius: 5,
                tension: 0.3
            });

            charts[id] = new Chart(document.getElementById(id), {
                type: 'bar',
                data: {labels: data.months, datasets: datasets},
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    legend: {
                        position: 'bottom',
                        onClick: function () {},
                        labels: {
                            boxWidth: 12,
                            fontColor: fontColor(),
                            generateLabels: function () {
                                return legendGroups.map(function (group) {
                                    return {
                                        text: group.key,
                                        fillStyle: group.color,
                                        strokeStyle: group.color,
                                        lineWidth: 0
                                    };
                                });
                            }
                        }
                    },
                    tooltips: {
                        mode: 'index',
                        intersect: false,
                        callbacks: {
                            label: function (item, data) {
                                var value = data.datasets[item.datasetIndex].data[item.index];

                                return ' ' + data.datasets[item.datasetIndex].label + '：' + (isCost ? fmtMoney(value) : fmtNumber(value));
                            }
                        }
                    },
                    scales: {
                        xAxes: [{
                            stacked: false,
                            gridLines: {display: false},
                            ticks: {fontColor: fontColor()}
                        }],
                        yAxes: [{
                            stacked: true,
                            gridLines: {color: 'rgba(0,0,0,0.1)'},
                            ticks: {
                                beginAtZero: true,
                                fontColor: fontColor(),
                                callback: function (value) {
                                    return isCost ? fmtMoney(value) : fmtNumber(value);
                                }
                            }
                        }]
                    }
                }
            });
        }

        function renderCharts(data) {
            renderPie('chart-pie-qty', data, 'qty', 'pie-qty-empty', 'pie-qty-center', fmtNumber);
            renderPie('chart-pie-cost', data, 'cost', 'pie-cost-empty', 'pie-cost-center', fmtMoney);

            $('#pie-cost-tax-label').text('按金额 · ' + (state.tax === 'inclusive' ? '含税' : '不含税'));

            renderBar(data);
        }

        /* ---------------- 取数 ---------------- */
        function fetchData() {
            var params = {
                dimension: state.view === 'table' ? state.dimensionSingle : state.dimension,
                tax: state.tax
            };

            if (state.view === 'table') {
                params.start_month = state.startMonth;
                params.months = 12;
            } else {
                params.start = state.dateStart;
                params.end = state.dateEnd;
            }

            $.ajax({
                type: 'GET',
                url: '{{ route('consumables.report.data') }}',
                data: params,
                dataType: 'json',
                headers: {'X-Requested-With': 'XMLHttpRequest'},
                success: function (data) {
                    reportData = data;
                    renderKpi(data);

                    if (state.view === 'table') {
                        renderTable(data);
                    } else {
                        renderCharts(data);
                    }
                },
                error: function (xhr) {
                    if (xhr.status === 403) {
                        window.location.reload();
                    }
                }
            });
        }

        /* ---------------- 交互 ---------------- */
        function setActive(groupSelector, activeBtn) {
            $(groupSelector).find('button').removeClass('btn-primary').addClass('btn-default');
            $(activeBtn).removeClass('btn-default').addClass('btn-primary');
        }

        $('#view-switch').on('click', 'button', function () {
            var view = $(this).data('view');
            if (view === state.view) {
                return;
            }

            state.view = view;
            setActive('#view-switch', this);

            if (view === 'table') {
                $('#view-table').show();
                $('#view-chart').hide();
                $('#table-period').show();
                $('#chart-period').hide();
                $('#chart-options').hide();
                $('#dimension-single-wrap').show();
                $('#dimension-switch-wrap').hide();
            } else {
                $('#view-table').hide();
                $('#view-chart').show();
                $('#table-period').hide();
                $('#chart-period').show();
                $('#chart-options').show();
                $('#dimension-single-wrap').hide();
                $('#dimension-switch-wrap').show();
            }

            fetchData();
        });

        // 表格视图：单一维度
        $('#dimension').on('change', function () {
            state.dimensionSingle = $(this).val();
            fetchData();
        });

        // 图表视图：两级组合维度
        $('#dimension-switch').on('click', 'button', function () {
            var dimension = $(this).data('dimension');
            if (dimension === state.dimension) {
                return;
            }

            state.dimension = dimension;
            setActive('#dimension-switch', this);
            fetchData();
        });

        // 起始月份：年 + 月两个下拉（原生 month 控件无法直接切换年份）。
        (function initStartMonthPickers() {
            var yearSelect = $('#start_year');
            var monthSelect = $('#start_month');

            for (var year = 2010; year <= 2050; year++) {
                yearSelect.append($('<option>', {value: String(year), text: year}));
            }
            for (var month = 1; month <= 12; month++) {
                var value = (month < 10 ? '0' : '') + month;

                monthSelect.append($('<option>', {value: value, text: month}));
            }

            var parts = state.startMonth.split('-');
            yearSelect.val(parts[0]);
            monthSelect.val(parts[1]);
        })();

        $('#start_year, #start_month').on('change', function () {
            var year = $('#start_year').val();
            var month = $('#start_month').val();

            if (!year || !month) {
                return;
            }

            state.startMonth = year + '-' + month;
            fetchData();
        });

        $('#date_start, #date_end').on('change', function () {
            var start = $('#date_start').val();
            var end = $('#date_end').val();

            if (!start || !end) {
                return;
            }

            state.dateStart = start;
            state.dateEnd = end;
            fetchData();
        });

        $('#tax-switch').on('click', 'button', function () {
            var tax = $(this).data('tax');
            if (tax === state.tax) {
                return;
            }

            state.tax = tax;
            setActive('#tax-switch', this);
            fetchData();
        });

        $('#metric-switch').on('click', 'button', function () {
            var metric = $(this).data('metric');
            if (metric === state.metric) {
                return;
            }

            state.metric = metric;
            setActive('#metric-switch', this);
            renderBar(reportData);
        });

        // 首屏：服务端已内联数据，直接渲染 KPI 与表格。
        $('#dimension').val(state.dimensionSingle);
        renderKpi(reportData);
        renderTable(reportData);

    </script>
@endpush
