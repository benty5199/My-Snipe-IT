@extends('layouts.default')

@section('title')
    资产表单待办
@stop

@section('content')
<div class="row">
    <div class="col-md-12">
        <h2>资产领用/退还待办</h2>
        <p class="text-muted">查看并在 App 或后续 Web 表单页处理以下待办。</p>
    </div>
</div>

<div class="row">
    <div class="col-md-12">
        <div class="box box-default">
            <div class="box-header with-border">
                <h3 class="box-title">待处理申请单（{{ $requests->count() }}）</h3>
            </div>
            <div class="box-body table-responsive no-padding">
                @if ($requests->isEmpty())
                    <p class="text-muted" style="padding: 15px;">暂无待处理申请单。</p>
                @else
                    <table class="table table-striped">
                        <thead>
                            <tr>
                                <th>申请单编号</th>
                                <th>申请人</th>
                                <th>部门</th>
                                <th>申请设备类型</th>
                                <th>状态</th>
                                <th>提交时间</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($requests as $r)
                                <tr>
                                    <td>{{ $r->form_no ?: '#'.$r->id }}</td>
                                    <td>{{ $r->applicant_name }}</td>
                                    <td>{{ $r->department }}</td>
                                    <td>{{ $r->requested_category_name ?: $r->requested_model_name }}</td>
                                    <td><span class="label label-{{ $r->status->color() }}">{{ $r->status->label() }}</span></td>
                                    <td>{{ optional($r->created_at)->toDateTimeString() }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </div>
        </div>
    </div>
</div>

<div class="row">
    <div class="col-md-12">
        <div class="box box-default">
            <div class="box-header with-border">
                <h3 class="box-title">待处理退还单（{{ $returns->count() }}）</h3>
            </div>
            <div class="box-body table-responsive no-padding">
                @if ($returns->isEmpty())
                    <p class="text-muted" style="padding: 15px;">暂无待处理退还单。</p>
                @else
                    <table class="table table-striped">
                        <thead>
                            <tr>
                                <th>退还单编号</th>
                                <th>申请人</th>
                                <th>部门</th>
                                <th>资产号</th>
                                <th>状态</th>
                                <th>提交时间</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($returns as $r)
                                <tr>
                                    <td>{{ $r->form_no ?: '#'.$r->id }}</td>
                                    <td>{{ $r->applicant_name }}</td>
                                    <td>{{ $r->department }}</td>
                                    <td>{{ $r->asset_tag }}</td>
                                    <td><span class="label label-{{ $r->status->color() }}">{{ $r->status->label() }}</span></td>
                                    <td>{{ optional($r->created_at)->toDateTimeString() }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </div>
        </div>
    </div>
</div>
@stop
