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
                    // 从「审批中心 / 资产记录」进入时带回该页地址（命名路由或同源 URL），否则回到退还记录总表
                    $returnTo = request('return_to');
                    $backUrl = \App\Helpers\Helper::resolveReturnTo(is_string($returnTo) ? $returnTo : null, 'assets.records', ['tab' => 'returns']);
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

            <div class="box box-default">
                <div class="box-header with-border">
                    <h3 class="box-title">电子签名（管理员审批签字）</h3>
                </div>
                <div class="box-body">
                    @if ($form->reviewer_signature_data)
                        <img src="data:image/png;base64,{{ $form->reviewer_signature_data }}" alt="管理员签名"
                             style="max-width: 100%; border: 1px solid #ddd; background: #fff;">
                        <p class="text-muted" style="margin-top: 8px;">
                            签字人：{{ trim((optional($form->reviewerSigner)->first_name ?? '').' '.(optional($form->reviewerSigner)->last_name ?? '')) ?: '-' }}
                            ｜签字时间：{{ optional($form->reviewer_signed_at)->toDateTimeString() ?: '-' }}
                        </p>
                    @else
                        <p class="text-muted">管理员尚未签字。</p>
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
                        {{-- 管理员扫码签字：手机扫码打开横版签字页，签完回写后「通过并回收」按钮才可用 --}}
                        <div class="box box-warning" style="margin-bottom: 12px;">
                            <div class="box-header with-border">
                                <h3 class="box-title"><i class="fa fa-qrcode"></i> 管理员审批签字</h3>
                            </div>
                            <div class="box-body">
                                <div class="row">
                                    <div class="col-sm-4 text-center">
                                        <div style="display:inline-block; max-width:100%; background:#fff; border:1px solid #eee; border-radius:4px; padding:10px; line-height:0;">
                                            {!! $reviewerMobileSignQr !!}
                                        </div>
                                        <p class="text-muted small" style="margin-top:6px;"><i class="fa fa-clock-o"></i> 链接 24 小时内有效（{{ optional($reviewerSigningExpiry)->format('m-d H:i') }} 前）</p>
                                    </div>
                                    <div class="col-sm-8">
                                        @if ($reviewerHasSignature)
                                            <div class="alert alert-success" style="margin-bottom:10px;">
                                                <i class="fa fa-check-circle"></i>
                                                已完成管理员签字（{{ optional($form->reviewer_signed_at)->toDateTimeString() }}），可点击下方「通过并回收」完成核准回收。如需修改可重新扫码签字覆盖。
                                            </div>
                                            <div style="background:#fff; border:1px solid #e0e0e0; border-radius:4px; padding:12px; text-align:center;">
                                                <img src="data:image/png;base64,{{ $form->reviewer_signature_data }}" style="max-height:120px; max-width:100%;" alt="管理员签字">
                                            </div>
                                            <p class="text-muted small" style="margin-top:6px; margin-bottom:0;">
                                                <i class="fa fa-user"></i> 签字人：{{ trim((optional($form->reviewerSigner)->first_name ?? '').' '.(optional($form->reviewerSigner)->last_name ?? '')) }}
                                            </p>
                                        @else
                                            <p style="margin-bottom:4px;"><i class="fa fa-mobile" style="font-size:18px; vertical-align:middle;"></i> 请使用手机扫描左侧二维码，打开横版签字页面完成管理员电子签字。</p>
                                            <p class="text-muted small" style="margin-bottom:4px;">签完保存后，本页将自动显示签名，随后点击「通过并回收」即可完成核准回收。</p>
                                            <p class="text-muted small" id="reviewerSignPollingHint" style="margin-bottom:0;">
                                                <i class="fa fa-spinner fa-spin"></i> 等待手机签字完成，本页每 8 秒自动刷新状态…
                                            </p>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        </div>

                        @if ($reviewerHasSignature)
                            <form method="POST" action="{{ route('approvals.return-forms.action', [$form, 'approve']) }}">
                                @csrf
                                <button type="submit" class="btn btn-success">通过并回收</button>
                            </form>
                        @else
                            <button type="button" class="btn btn-success" disabled title="请先完成管理员电子签字">通过并回收（请先签字）</button>
                        @endif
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

@section('moar_scripts')
    @if (! empty($reviewerSignPolling))
        <script nonce="{{ csrf_token() }}">
            $(function () {
                var pollUrl = @json($reviewerSignPollUrl);
                var attempts = 0;
                var hint = document.getElementById('reviewerSignPollingHint');
                var timer = setInterval(function () {
                    attempts++;
                    $.getJSON(pollUrl).done(function (data) {
                        if (data && data.has_signature) {
                            clearInterval(timer);
                            window.location.reload();
                        }
                    }).fail(function () { /* 静默，下一轮继续 */ });
                    if (attempts > 150 && hint) { // 约 20 分钟后停止，避免长期挂起
                        clearInterval(timer);
                        hint.innerHTML = '<i class="fa fa-info-circle"></i> 已停止自动刷新，手机签字后请手动刷新本页。';
                    }
                }, 8000);
            });
        </script>
    @endif
@stop
