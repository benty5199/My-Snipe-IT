@extends('layouts.default')

@section('title')
    资产入库
@stop

@section('content')
<div class="row">
    <div class="col-md-12">
        <h2>资产入库</h2>
        <p class="text-muted">
            所有新增资产需先提交入库申请，经「审批 → 资产入库」审批通过后才会正式写入资产列表。
        </p>
        @if ($canCreate)
            <div class="btn-group" style="margin-bottom: 15px;">
                <a href="{{ route('assets.stockin.create') }}" class="btn btn-warning">
                    <i class="fa fa-plus"></i> 单个资产入库
                </a>
                <a href="{{ route('assets.stockin.import') }}" class="btn btn-default">
                    <i class="fa-solid fa-file-csv"></i> 批量导入（CSV）
                </a>
                @can('create', \App\Models\Asset::class)
                    <a href="{{ route('approvals.assets') }}" class="btn btn-default">
                        <i class="fa fa-check"></i> 去审批
                    </a>
                @endcan
            </div>
        @endif
    </div>
</div>

@if (session('success'))
    <div class="row"><div class="col-md-12"><div class="alert alert-success">{{ session('success') }}</div></div></div>
@endif
@if (session('error'))
    <div class="row"><div class="col-md-12"><div class="alert alert-danger">{{ session('error') }}</div></div></div>
@endif
@if ($errors->any())
    <div class="row"><div class="col-md-12"><div class="alert alert-danger">{{ $errors->first() }}</div></div></div>
@endif

<div class="row">
    <div class="col-md-12">
        <div class="box box-default">
            <div class="box-header with-border">
                <h3 class="box-title">我的入库申请（{{ $forms->total() }}）</h3>
            </div>
            <div class="box-body table-responsive no-padding">
                @if ($forms->isEmpty())
                    <p class="text-muted" style="padding: 15px;">暂无入库申请。</p>
                @else
                    <table class="table table-striped">
                        <thead>
                            <tr>
                                <th>入库单号</th>
                                <th>类型</th>
                                <th>数量</th>
                                <th>状态</th>
                                <th>提交时间</th>
                                <th>审批人</th>
                                <th style="width: 100px;">操作</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($forms as $form)
                                <tr>
                                    <td>{{ $form->form_no }}</td>
                                    <td>{{ $form->isImport() ? '批量导入' : '单个入库' }}</td>
                                    <td>{{ $form->item_count }}</td>
                                    <td>
                                        <span class="label label-{{ $form->status->color() }}">{{ $form->status->label() }}</span>
                                    </td>
                                    <td>{{ optional($form->submitted_at ?? $form->created_at)->toDateTimeString() }}</td>
                                    <td>{{ optional($form->reviewer)->name ?: '-' }}</td>
                                    <td>
                                        <a href="{{ route('assets.stockin.show', $form) }}" class="btn btn-sm btn-default">查看</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </div>
            @if (! $forms->isEmpty())
                <div class="box-footer">{{ $forms->links() }}</div>
            @endif
        </div>
    </div>
</div>
@stop
