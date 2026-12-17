@extends('layouts.default')

@section('title')
    资产申领/退还记录 - {{ $asset->asset_tag }}
@stop

@section('content')
    <div class="row">
        <div class="col-md-12">
            <h2>
                {{ $asset->asset_tag }}
                <small>{{ optional($asset->model)->name }} · 序列号 {{ $asset->serial ?: '-' }}</small>
                <a href="{{ url('hardware') }}" class="btn btn-sm btn-default pull-right">返回资产列表</a>
            </h2>
            <ul class="nav nav-pills" style="margin-bottom: 15px;">
                <li class="{{ $tab === 'requests' ? 'active' : '' }}">
                    <a href="{{ route('assets.records.asset', [$asset]) }}">资产领用记录</a>
                </li>
                <li class="{{ $tab === 'returns' ? 'active' : '' }}">
                    <a href="{{ route('assets.records.asset', [$asset, 'tab' => 'returns']) }}">资产退还记录</a>
                </li>
            </ul>
        </div>
    </div>

    <div class="row">
        <div class="col-md-12">
            <div class="box box-default">
                <div class="box-header with-border">
                    <h3 class="box-title">
                        {{ $tab === 'returns' ? '资产退还记录' : '资产领用记录' }}
                        （{{ $tab === 'returns' ? $returns->total() : $requests->total() }}）
                    </h3>
                </div>
                <div class="box-body table-responsive no-padding">
                    @php($rows = $tab === 'returns' ? $returns : $requests)

                    @if ($rows->isEmpty())
                        <p class="text-muted" style="padding: 15px;">
                            {{ $tab === 'returns' ? '该资产暂无退还记录。' : '该资产暂无领用记录。' }}
                        </p>
                    @else
                        <table class="table table-striped">
                            <thead>
                                <tr>
                                    <th>{{ $tab === 'returns' ? '退还单编号' : '申请单编号' }}</th>
                                    <th>申请人</th>
                                    <th>部门</th>
                                    @if ($tab === 'returns')
                                        <th>资产号</th>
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
                                            <td>{{ $r->asset_tag ?: '-' }}</td>
                                        @else
                                            <td>{{ $r->requested_category_name ?: optional($r->requestedCategory)->name ?: '-' }}</td>
                                        @endif
                                        <td>
                                            <span class="label label-{{ $r->status->color() }}">{{ $r->status->label() }}</span>
                                        </td>
                                        <td>{{ optional($r->created_at)->toDateTimeString() }}</td>
                                        <td>
                                            <a href="{{ $tab === 'returns'
                                                    ? route('approvals.return-forms.show', [$r, 'return_to' => url()->full()])
                                                    : route('approvals.request-forms.show', [$r, 'return_to' => url()->full()]) }}"
                                               class="btn btn-sm btn-default">查看</a>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                </div>
                @if (! $rows->isEmpty())
                    <div class="box-footer">
                        {{ $rows->links() }}
                    </div>
                @endif
            </div>
        </div>
    </div>
@stop
