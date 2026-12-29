{{-- 耗材记录 → 申请记录：打印范围选择页（字段口径与「申请记录」高级搜索一致）。
     提交后进入打印预览页 consumable-records/print-preview.blade.php。 --}}
@extends('layouts.default')

@section('title')
    打印申请记录
@stop

@section('content')
    <div class="row">
        <div class="col-md-10 col-md-offset-1">
            <h2 style="margin:10px 0 20px;">打印耗材申请记录</h2>
            <p class="text-muted">先确认要打印的数据范围，留空表示不限。确认后进入打印预览。</p>

            <form method="GET" action="{{ route('consumables.records.print.preview') }}">
                <div class="well well-sm">
                    <div class="row">
                        <div class="col-sm-3 form-group">
                            <label>单号</label>
                            <input type="text" name="form_no" class="form-control input-sm" placeholder="申请单编号" value="{{ $filters['form_no'] }}">
                        </div>
                        <div class="col-sm-3 form-group">
                            <label>申请人</label>
                            <input type="text" name="applicant_name" class="form-control input-sm" placeholder="申请人姓名" value="{{ $filters['applicant_name'] }}">
                        </div>
                        <div class="col-sm-3 form-group">
                            <label>部门</label>
                            <input type="text" name="department" class="form-control input-sm" placeholder="部门" value="{{ $filters['department'] }}">
                        </div>
                        <div class="col-sm-3 form-group">
                            <label>工号</label>
                            <input type="text" name="employee_number" class="form-control input-sm" placeholder="工号" value="{{ $filters['employee_number'] }}">
                        </div>

                        <div class="col-sm-3 form-group">
                            <label>耗材类型</label>
                            <input type="text" name="category" class="form-control input-sm" placeholder="耗材类型" value="{{ $filters['category'] }}">
                        </div>
                        <div class="col-sm-3 form-group">
                            <label>分配耗材</label>
                            <input type="text" name="assigned_consumable_name" class="form-control input-sm" placeholder="分配耗材名称" value="{{ $filters['assigned_consumable_name'] }}">
                        </div>
                        <div class="col-sm-3 form-group">
                            <label>状态</label>
                            <select name="status" class="form-control input-sm">
                                <option value="">全部</option>
                                @foreach ($statuses as $s)
                                    <option value="{{ $s->value }}" @selected($filters['status'] === $s->value)>{{ $s->label() }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-sm-3 form-group">
                            <label>关键字</label>
                            <input type="text" name="search" class="form-control input-sm" placeholder="单号 / 申请人" value="{{ $filters['search'] }}">
                        </div>

                        <div class="col-sm-3 form-group">
                            <label>提交时间起</label>
                            <input type="date" name="date_start" class="form-control input-sm" value="{{ $filters['date_start'] }}">
                        </div>
                        <div class="col-sm-3 form-group">
                            <label>提交时间止</label>
                            <input type="date" name="date_end" class="form-control input-sm" value="{{ $filters['date_end'] }}">
                        </div>
                    </div>
                </div>

                <div style="margin-bottom:20px;">
                    <button type="submit" class="btn btn-primary">
                        <i class="fa fa-print"></i> 生成打印预览
                    </button>
                    <a href="{{ route('consumables.records') }}" class="btn btn-default">返回记录列表</a>
                    <a href="{{ route('consumables.records.print') }}" class="btn btn-link">清空条件</a>
                </div>
            </form>
        </div>
    </div>
@stop
