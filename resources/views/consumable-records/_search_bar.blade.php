{{-- 耗材记录：各页签通用的搜索框 + 高级搜索面板（GET 过滤，参数随分页透传）。
     由 consumable-records/index.blade.php 在表格上方引入。
     注意：高级面板字段全部使用独立参数名，绝不与顶部搜索框 name="search" 同名——
     折叠面板只是 CSS 隐藏，输入仍会随表单提交，同名会被后者空值覆盖，导致顶部搜索失效。 --}}
@php
    $resetUrl = route('consumables.records', array_filter(['tab' => $tab, 'consumable_id' => $filteredConsumable->id ?? null]));
    $dateLabel = $tab === 'stockins' ? '入库时间' : '提交时间';
    $val = fn (string $key): string => $filters[$key] ?? '';

    // 打印入口：把当前筛选条件带到打印范围选择页，省去重复输入
    $printUrl = route('consumables.records.print', array_filter(
        $filters,
        fn ($v) => $v !== null && $v !== '',
    ));

    // 各页签高级搜索的文本字段：[参数名, 标签, 占位符]
    $textFields = match ($tab) {
        'requests' => [
            ['form_no', '单号', '单号'],
            ['applicant_name', '申请人', '申请人'],
            ['department', '部门', '部门'],
            ['employee_number', '工号', '工号'],
            ['phone', '电话', '电话'],
            ['office_location', '办公地点', '办公地点'],
            ['category', '耗材类型', '耗材类型'],
            ['assigned_consumable_name', '分配耗材', '分配耗材'],
        ],
        'purchases' => [
            ['form_no', '单号', '单号'],
            ['applicant', '申请人', '申请人姓名 / 用户名'],
        ],
        'stockins' => [
            ['form_no', '单号', '采购单号'],
            ['receiver', '入库人', '入库人姓名'],
            ['consumable_name', '耗材名称', '耗材名称'],
            ['category', '耗材分类', '耗材分类'],
        ],
        default => [],
    };
@endphp
<form method="GET" action="{{ route('consumables.records') }}" class="consumable-records-search" style="padding: 10px 15px; border-bottom: 1px solid #f4f4f4;">
    <input type="hidden" name="tab" value="{{ $tab }}">
    @if (! empty($filteredConsumable))
        <input type="hidden" name="consumable_id" value="{{ $filteredConsumable->id }}">
    @endif

    <div class="row">
        <div class="col-sm-8">
            <div class="input-group input-group-sm" style="width: 100%; max-width: 420px;">
                <input type="text" name="search" class="form-control" placeholder="{{ $tab === 'stockins' ? '搜索耗材名称' : '搜索单号 / 申请人' }}" value="{{ $val('search') }}">
                <span class="input-group-btn">
                    <button type="submit" class="btn btn-primary btn-flat"><i class="fa fa-search"></i></button>
                </span>
            </div>
        </div>
        <div class="col-sm-4 text-right">
            @if ($tab === 'requests')
                <a href="{{ $printUrl }}" class="btn btn-default btn-sm">
                    <i class="fa fa-print"></i> 打印
                </a>
            @endif
            <button type="button" class="btn btn-default btn-sm" data-toggle="collapse" data-target="#advanced-search-{{ $tab }}">
                <i class="fa fa-sliders"></i> 高级搜索
            </button>
            <a href="{{ $resetUrl }}" class="btn btn-default btn-sm">重置</a>
        </div>
    </div>

    <div id="advanced-search-{{ $tab }}" class="collapse" style="margin-top: 10px;">
        <div class="well well-sm" style="margin-bottom: 0;">
            <div class="row">
                @foreach ($textFields as [$name, $label, $placeholder])
                    <div class="col-sm-3 form-group" style="margin-bottom: 8px;">
                        <label class="text-muted" style="font-weight: normal;">{{ $label }}</label>
                        <input type="text" name="{{ $name }}" class="form-control input-sm" placeholder="{{ $placeholder }}" value="{{ $val($name) }}">
                    </div>
                @endforeach

                <div class="col-sm-3 form-group" style="margin-bottom: 8px;">
                    <label class="text-muted" style="font-weight: normal;">状态</label>
                    <select name="status" class="form-control input-sm">
                        <option value="">全部</option>
                        @if ($tab === 'requests')
                            @foreach (\App\Enums\ConsumableRequestFormState::cases() as $s)
                                <option value="{{ $s->value }}" @selected($val('status') === $s->value)>{{ $s->label() }}</option>
                            @endforeach
                        @else
                            @foreach (\App\Enums\ConsumablePurchaseOrderState::cases() as $s)
                                <option value="{{ $s->value }}" @selected($val('status') === $s->value)>{{ $s->label() }}</option>
                            @endforeach
                        @endif
                    </select>
                </div>

                <div class="col-sm-3 form-group" style="margin-bottom: 8px;">
                    <label class="text-muted" style="font-weight: normal;">{{ $dateLabel }}起</label>
                    <input type="date" name="date_start" class="form-control input-sm" value="{{ $val('date_start') }}">
                </div>
                <div class="col-sm-3 form-group" style="margin-bottom: 8px;">
                    <label class="text-muted" style="font-weight: normal;">{{ $dateLabel }}止</label>
                    <input type="date" name="date_end" class="form-control input-sm" value="{{ $val('date_end') }}">
                </div>
            </div>
            <div class="text-right">
                <button type="submit" class="btn btn-primary btn-sm"><i class="fa fa-search"></i> 搜索</button>
                <a href="{{ $resetUrl }}" class="btn btn-default btn-sm">重置</a>
            </div>
        </div>
    </div>
</form>
