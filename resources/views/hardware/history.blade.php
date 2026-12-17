@extends('layouts.default')

@section('title')
    领用/退还历史
@stop

@section('content')
<div class="row">
    <div class="col-md-12">
        <h2>
            {{ $asset->name }}
            <small>{{ $asset->asset_tag }}</small>
        </h2>
        <p>
            <a href="{{ route('hardware.show', $asset) }}" class="btn btn-default btn-sm">
                <i class="fas fa-arrow-left"></i> 返回资产
            </a>
        </p>
    </div>
</div>

<div class="row">
    <div class="col-md-12">
        <div class="box box-default">
            <div class="box-header with-border">
                <h3 class="box-title">资产领用记录（{{ $requests->count() }}）</h3>
            </div>
            <div class="box-body table-responsive no-padding">
                @if ($requests->isEmpty())
                    <p class="text-muted" style="padding: 15px;">暂无领用记录。</p>
                @else
                    <table class="table table-striped">
                        <thead>
                            <tr>
                                <th>申请单编号</th>
                                <th>申请人</th>
                                <th>部门</th>
                                <th>员工号</th>
                                <th>申请设备类型</th>
                                <th>资产号</th>
                                <th>发放时间</th>
                                <th>签名</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($requests as $r)
                                @php
                                    $sig = $r->signature_data;
                                    $mime = 'image/png';
                                    if ($sig) {
                                        $decoded = base64_decode($sig);
                                        if ($decoded && ! str_starts_with($decoded, "\x89PNG")) {
                                            $mime = 'image/webp';
                                        }
                                    }
                                @endphp
                                <tr>
                                    <td>{{ $r->form_no ?: '#'.$r->id }} @if(($r->source ?? null) === 'qr')<span class="label label-info" style="font-size:10px">扫码</span>@endif</td>
                                    <td>{{ $r->applicant_name }}</td>
                                    <td>{{ $r->department }}</td>
                                    <td>{{ $r->employee_number }}</td>
                                    <td>{{ $r->requested_category_name ?: $r->requested_model_name }}</td>
                                    <td>{{ $r->assigned_asset_tag }}</td>
                                    <td>{{ optional($r->reviewed_at)->toDateTimeString() }}</td>
                                    <td>
                                        @if ($sig)
                                            <img src="data:{{ $mime }};base64,{{ $sig }}"
                                                 alt="签名" style="max-height: 50px; max-width: 160px;">
                                        @else
                                            <span class="text-muted">—</span>
                                        @endif
                                    </td>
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
                <h3 class="box-title">资产退还记录（{{ $returns->count() }}）</h3>
            </div>
            <div class="box-body table-responsive no-padding">
                @if ($returns->isEmpty())
                    <p class="text-muted" style="padding: 15px;">暂无退还记录。</p>
                @else
                    <table class="table table-striped">
                        <thead>
                            <tr>
                                <th>退还单编号</th>
                                <th>申请人</th>
                                <th>部门</th>
                                <th>资产号</th>
                                <th>序列号</th>
                                <th>回收时间</th>
                                <th>签名</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($returns as $r)
                                @php
                                    $sig = $r->signature_data;
                                    $mime = 'image/png';
                                    if ($sig) {
                                        $decoded = base64_decode($sig);
                                        if ($decoded && ! str_starts_with($decoded, "\x89PNG")) {
                                            $mime = 'image/webp';
                                        }
                                    }
                                @endphp
                                <tr>
                                    <td>{{ $r->form_no ?: '#'.$r->id }} @if(($r->source ?? null) === 'qr')<span class="label label-info" style="font-size:10px">扫码</span>@endif</td>
                                    <td>{{ $r->applicant_name }}</td>
                                    <td>{{ $r->department }}</td>
                                    <td>{{ $r->asset_tag }}</td>
                                    <td>{{ $r->serial }}</td>
                                    <td>{{ optional($r->returned_at)->toDateTimeString() }}</td>
                                    <td>
                                        @if ($sig)
                                            <img src="data:{{ $mime }};base64,{{ $sig }}"
                                                 alt="签名" style="max-height: 50px; max-width: 160px;">
                                        @else
                                            <span class="text-muted">—</span>
                                        @endif
                                    </td>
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
