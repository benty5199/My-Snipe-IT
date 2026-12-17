@extends('layouts.default')

@section('title')
    审批 - 资产退还单 {{ $form->form_no }}
@stop

@section('content')
    <div class="row">
        <div class="col-md-12">
            <h2>
                {{ $form->form_no ?: '#'.$form->id }}
                <small>资产退还单</small>
                @php
                    // 从「某资产的申领/退还记录」进入时带回该页地址，否则回到退还记录总表
                    $returnTo = request('return_to');
                    $backUrl = ($returnTo && str_starts_with($returnTo, url('/'))) ? $returnTo : route('assets.records', ['tab' => 'returns']);
                @endphp
                <a href="{{ $backUrl }}" class="btn btn-sm btn-default pull-right">返回列表</a>
            </h2>
            <p>
                <span class="label label-{{ $form->status->color() }}">{{ $form->status->label() }}</span>
                <span class="text-muted">提交于 {{ optional($form->created_at)->toDateTimeString() }}</span>
            </p>
        </div>
    </div>

    @if (session('success'))
        <div class="row"><div class="col-md-12"><div class="alert alert-success">{{ session('success') }}</div></div></div>
    @endif
    @if (session('error'))
        <div class="row"><div class="col-md-12"><div class="alert alert-danger">{{ session('error') }}</div></div></div>
    @endif

    <div class="row">
        <div class="col-md-6">
            <div class="box box-default">
                <div class="box-header with-border">
                    <h3 class="box-title">申请人填写</h3>
                </div>
                <div class="box-body">
                    <table class="table table-condensed">
                        <tr><th style="width: 120px;">部门名称</th><td>{{ $form->department ?: '-' }}</td></tr>
                        <tr><th>姓名</th><td>{{ $form->applicant_name ?: '-' }}</td></tr>
                        <tr><th>员工号</th><td>{{ $form->employee_number ?: '-' }}</td></tr>
                        <tr><th>手机号码</th><td>{{ $form->phone ?: '-' }}</td></tr>
                        <tr><th>办公地点</th><td>{{ $form->office_location ?: '-' }}</td></tr>
                        <tr><th>补充说明</th><td>{{ $form->extra_note ?: '-' }}</td></tr>
                    </table>
                </div>
            </div>

            <div class="box box-default">
                <div class="box-header with-border">
                    <h3 class="box-title">电子签名（申请人签字）</h3>
                </div>
                <div class="box-body">
                    @if ($form->signature_data)
                        <img src="data:image/png;base64,{{ $form->signature_data }}" alt="申请人签名"
                             style="max-width: 100%; border: 1px solid #ddd; background: #fff;">
                        <p class="text-muted" style="margin-top: 8px;">
                            签字时间：{{ optional($form->signed_at)->toDateTimeString() ?: '-' }}
                        </p>
                    @else
                        <p class="text-muted">申请人尚未签字。</p>
                    @endif
                </div>
            </div>
        </div>

        <div class="col-md-6">
            <div class="box box-default">
                <div class="box-header with-border">
                    <h3 class="box-title">退还设备信息</h3>
                </div>
                <div class="box-body">
                    <table class="table table-condensed">
                        <tr><th style="width: 120px;">设备型号</th><td>{{ $form->device_model ?: '-' }}</td></tr>
                        <tr><th>资产号</th><td>{{ $form->asset_tag ?: '-' }}</td></tr>
                        <tr><th>序列号</th><td>{{ $form->serial ?: '-' }}</td></tr>
                        <tr><th>回收时间</th><td>{{ optional($form->returned_at)->toDateTimeString() ?: '-' }}</td></tr>
                    </table>
                    @if ($form->review_note)
                        <p class="text-muted">管理员意见：{{ $form->review_note }}</p>
                    @endif
                </div>
            </div>

            @if ($isApprover)
            <div class="box box-primary">
                <div class="box-header with-border">
                    <h3 class="box-title">审批操作</h3>
                </div>
                <div class="box-body">
                    @php($statusValue = $form->status->value)

                    @if ($statusValue === 'submitted')
                        <form method="POST" action="{{ route('approvals.return-forms.action', [$form, 'view']) }}">
                            @csrf
                            <button type="submit" class="btn btn-primary">标记已查看</button>
                        </form>
                    @endif

                    @if ($statusValue === 'viewed')
                        <form method="POST" action="{{ route('approvals.return-forms.action', [$form, 'approve']) }}">
                            @csrf
                            <button type="submit" class="btn btn-success">通过并回收</button>
                        </form>
                    @endif

                    @if (! in_array($statusValue, ['approved', 'rejected'], true))
                        <hr>
                        <form method="POST" action="{{ route('approvals.return-forms.action', [$form, 'return']) }}" class="form-inline">
                            @csrf
                            <input type="text" name="review_note" class="form-control" placeholder="退回意见" style="width: 60%;">
                            <button type="submit" class="btn btn-warning">退回修改</button>
                        </form>
                        <form method="POST" action="{{ route('approvals.return-forms.action', [$form, 'reject']) }}" class="form-inline" style="margin-top: 8px;">
                            @csrf
                            <input type="text" name="review_note" class="form-control" placeholder="拒绝原因" style="width: 60%;">
                            <button type="submit" class="btn btn-danger">拒绝</button>
                        </form>
                    @else
                        <p class="text-muted" style="margin-top: 12px;">该退还单已结束，无可执行操作。</p>
                    @endif
                </div>
            </div>
            @endif
        </div>
    </div>
@stop
