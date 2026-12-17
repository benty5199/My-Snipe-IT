@extends('layouts.default')

@section('title')
    资产记录
@stop

@section('content')
    @php
        // 当前页签对应的分页器 / 空态文案（四项均为真实数据）
        if ($tab === 'audits') {
            $paginator = $audits;
            $emptyText = '暂无盘点记录。';
            $titleText = '盘点记录';
        } elseif ($tab === 'returns') {
            $paginator = $returns;
            $emptyText = '暂无退还记录。';
            $titleText = '资产退还记录';
        } elseif ($tab === 'stockins') {
            $paginator = $stockins;
            $emptyText = '暂无入库记录。';
            $titleText = '入库记录';
        } elseif ($tab === 'requests') {
            $paginator = $requests;
            $emptyText = '暂无领用记录。';
            $titleText = '资产领用记录';
        } else {
            $paginator = null;
            $titleText = '入库记录';
        }
    @endphp
    <div class="row">
        <div class="col-md-12">
            <h2>资产记录</h2>
            <ul class="nav nav-pills" style="margin-bottom: 15px;">
                <li class="{{ $tab === 'requests' ? 'active' : '' }}">
                    <a href="{{ route('assets.records') }}">资产领用记录</a>
                </li>
                <li class="{{ $tab === 'returns' ? 'active' : '' }}">
                    <a href="{{ route('assets.records', ['tab' => 'returns']) }}">资产退还记录</a>
                </li>
                <li class="{{ $tab === 'stockins' ? 'active' : '' }}">
                    <a href="{{ route('assets.records', ['tab' => 'stockins']) }}">入库记录</a>
                </li>
                <li class="{{ $tab === 'audits' ? 'active' : '' }}">
                    <a href="{{ route('assets.records', ['tab' => 'audits']) }}">盘点记录</a>
                </li>
            </ul>
        </div>
    </div>

    <div class="row">
        <div class="col-md-12">
            <div class="box box-default">
                <div class="box-header with-border">
                    <h3 class="box-title">
                        {{ $titleText }}@if ($paginator)（{{ $paginator->total() }}）@endif
                    </h3>
                </div>
                <div class="box-body table-responsive no-padding">
                    @if ($tab === 'stockins')
                        @if ($paginator->isEmpty())
                            <p class="text-muted" style="padding: 15px;">{{ $emptyText }}</p>
                        @else
                            <table class="table table-striped">
                                <thead>
                                    <tr>
                                        <th>入库单号</th>
                                        <th>类型</th>
                                        <th>数量</th>
                                        <th>提交人</th>
                                        <th>状态</th>
                                        <th>提交时间</th>
                                        <th style="width: 100px;">操作</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($paginator as $s)
                                        <tr>
                                            <td>{{ $s->form_no }}</td>
                                            <td>{{ $s->isImport() ? '批量导入' : '单个入库' }}</td>
                                            <td>{{ $s->item_count }}</td>
                                            <td>{{ optional($s->creator)->name ?: '-' }}</td>
                                            <td>
                                                <span class="label label-{{ $s->status->color() }}">{{ $s->status->label() }}</span>
                                            </td>
                                            <td>{{ optional($s->submitted_at ?? $s->created_at)->toDateTimeString() }}</td>
                                            <td>
                                                <a href="{{ route('assets.stockin.show', $s) }}" class="btn btn-sm btn-default">查看</a>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @endif
                    @elseif ($tab === 'audits')
                        @if ($paginator->isEmpty())
                            <p class="text-muted" style="padding: 15px;">{{ $emptyText }}</p>
                        @else
                            <table class="table table-striped">
                                <thead>
                                    <tr>
                                        <th>资产名称</th>
                                        <th>资产号</th>
                                        <th>盘点人</th>
                                        <th>备注</th>
                                        <th>时间</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($paginator as $a)
                                        <tr>
                                            <td>{{ optional($a->item)->name ?: '-' }}</td>
                                            <td>{{ optional($a->item)->asset_tag ?: '-' }}</td>
                                            <td>{{ optional($a->adminuser)->full_name ?: optional($a->adminuser)->username ?: '-' }}</td>
                                            <td>{{ $a->note ?: '-' }}</td>
                                            <td>{{ optional($a->created_at)->toDateTimeString() }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @endif
                    @else
                        @php($rows = $paginator)
                        @if ($rows->isEmpty())
                            <p class="text-muted" style="padding: 15px;">{{ $emptyText }}</p>
                        @else
                            <table class="table table-striped">
                                <thead>
                                    <tr>
                                        <th>{{ $tab === 'returns' ? '退还单编号' : '申请单编号' }}</th>
                                        <th>申请人</th>
                                        <th>部门</th>
                                        @if ($tab === 'returns')
                                            <th>退还设备</th>
                                        @else
                                            <th>设备类型</th>
                                        @endif
                                        <th>状态</th>
                                        <th>提交时间</th>
                                        <th style="width: 100px;">操作</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($rows as $r)
                                        <tr>
                                            <td>{{ $r->form_no ?: '#'.$r->id }} @if(($r->source ?? null) === 'qr')<span class="label label-info" style="font-size:10px">扫码</span>@endif</td>
                                            <td>
                                                {{ $r->applicant_name }}
                                                <br><small class="text-muted">{{ $r->employee_number ?: '-' }}</small>
                                            </td>
                                            <td>{{ $r->department ?: '-' }}</td>
                                            @if ($tab === 'returns')
                                                <td>
                                                    {{ $r->device_model ?: '-' }}
                                                    <br><small class="text-muted">{{ $r->asset_tag ?: '-' }}</small>
                                                </td>
                                            @else
                                                <td>
                                                    {{ $r->requested_category_name ?: optional($r->requestedCategory)->name ?: '-' }}
                                                </td>
                                            @endif
                                            <td>
                                                <span class="label label-{{ $r->status->color() }}">{{ $r->status->label() }}</span>
                                            </td>
                                            <td>{{ optional($r->created_at)->toDateTimeString() }}</td>
                                            <td>
                                                <a href="{{ $tab === 'returns'
                                                        ? route('approvals.return-forms.show', $r)
                                                        : route('approvals.request-forms.show', $r) }}"
                                                   class="btn btn-sm btn-default">查看</a>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @endif
                    @endif
                </div>
                @if ($paginator && ! $paginator->isEmpty())
                    <div class="box-footer">
                        {{ $paginator->links() }}
                    </div>
                @endif
            </div>
        </div>
    </div>
@stop
