@extends('layouts.default')

@section('title')
    审批 - 耗材申请单 {{ $form->form_no }}
@stop

@section('content')
    <div class="row">
        <div class="col-md-12">
            <h2>
                {{ $form->form_no ?: '#'.$form->id }}
                <small>耗材申请单</small>
                @php
                    // 从「审批中心 / 耗材记录」进入时带回该页地址（命名路由或同源 URL），否则回到耗材记录总表
                    $returnTo = request('return_to');
                    $backUrl = \App\Helpers\Helper::resolveReturnTo(is_string($returnTo) ? $returnTo : null, 'consumables.records');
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
    @if ($errors->any())
        <div class="row"><div class="col-md-12"><div class="alert alert-danger">{{ $errors->first() }}</div></div></div>
    @endif

    <div class="row">
        <div class="col-md-6">
            <div class="box box-default">
                <div class="box-header with-border">
                    <h3 class="box-title">申请人信息</h3>
                </div>
                <div class="box-body">
                    <table class="table table-condensed">
                        <tr><th style="width: 120px;">部门名称</th><td>{{ $form->department ?: '-' }}</td></tr>
                        <tr><th>姓名</th><td>{{ $form->applicant_name ?: '-' }}</td></tr>
                        <tr><th>员工号</th><td>{{ $form->employee_number ?: '-' }}</td></tr>
                        <tr><th>手机号码</th><td>{{ $form->phone ?: '-' }}</td></tr>
                        <tr><th>耗材使用地点</th><td>{{ $form->office_location ?: '-' }}</td></tr>
                    </table>
                </div>
            </div>

            <div class="box box-default">
                <div class="box-header with-border">
                    <h3 class="box-title">申请内容</h3>
                </div>
                <div class="box-body">
                    <table class="table table-condensed">
                        <tr><th style="width: 120px;">申请耗材类型</th><td>{{ $form->requested_category_name ?: optional($form->requestedCategory)->name ?: '-' }}</td></tr>
                        <tr><th>申请数量</th><td>{{ $form->requested_quantity }}</td></tr>
                        <tr><th>回收数量</th><td>{{ $form->recycle_quantity }}</td></tr>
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
                    <h3 class="box-title">分配信息（耗材管理员填写）</h3>
                </div>
                <div class="box-body">
                    <table class="table table-condensed">
                        <tr><th style="width: 120px;">耗材型号</th><td>{{ $form->assigned_consumable_name ?: optional($form->assignedConsumable)->name ?: '-' }}</td></tr>
                        <tr><th>分配数量</th><td>{{ $form->assigned_quantity ?: '-' }}</td></tr>
                        <tr><th>补充说明</th><td>{{ $form->extra_note ?: '-' }}</td></tr>
                    </table>
                </div>
            </div>

            <div class="box box-default">
                <div class="box-header with-border">
                    <h3 class="box-title">审批记录</h3>
                </div>
                <div class="box-body">
                    <table class="table table-condensed">
                        <tr><th style="width: 120px;">处理人</th><td>{{ optional($form->reviewer)->display_name ?: '-' }}</td></tr>
                        <tr><th>处理时间</th><td>{{ optional($form->reviewed_at)->toDateTimeString() ?: '-' }}</td></tr>
                        <tr><th>审批意见</th><td>{{ $form->review_note ?: '-' }}</td></tr>
                    </table>
                </div>
            </div>

            @if ($isApprover)
            <div class="box box-primary">
                <div class="box-header with-border">
                    <h3 class="box-title">审批操作</h3>
                </div>
                <div class="box-body">
                    @php
                        $statusValue = $form->status->value;
                    @endphp

                    @if ($statusValue === 'submitted')
                        <form method="POST" action="{{ route('approvals.consumable-request-forms.action', [$form, 'view']) }}">
                            @csrf
                            <button type="submit" class="btn btn-primary">标记已查看</button>
                        </form>
                    @endif

                    @if ($statusValue === 'viewed')
                        <form method="POST" action="{{ route('approvals.consumable-request-forms.action', [$form, 'assign']) }}">
                            @csrf
                            <div class="form-group">
                                <label>分配耗材型号</label>
                                <select name="assigned_consumable_id" class="form-control" required>
                                    <option value="">请选择耗材</option>
                                    @foreach ($consumables as $consumable)
                                        <option value="{{ $consumable->id }}">{{ $consumable->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="form-group">
                                <label>分配数量</label>
                                <input type="number" name="assigned_quantity" class="form-control" min="1" value="{{ $form->requested_quantity ?: 1 }}" required>
                            </div>
                            <div class="form-group">
                                <label>补充说明</label>
                                <textarea name="extra_note" class="form-control" rows="2" maxlength="2000">{{ $form->extra_note }}</textarea>
                            </div>
                            <button type="submit" class="btn btn-primary">保存分配</button>
                        </form>
                    @endif

                    @if ($statusValue === 'assigned')
                        <p class="text-muted">已分配 {{ $form->assigned_consumable_name ?: '耗材' }}（{{ $form->assigned_quantity }} 件），等待申请人签字。</p>
                    @endif

                    @if ($statusValue === 'signed')
                        {{-- 管理员扫码签字：手机扫码打开横版签字页，签完回写后「通过」按钮才可用 --}}
                        <div class="box box-warning" style="margin-bottom: 12px;">
                            <div class="box-header with-border">
                                <h3 class="box-title"><i class="fa fa-qrcode"></i> 管理员审批签字</h3>
                            </div>
                            <div class="box-body">
                                <div class="row">
                                    <div class="col-sm-4 text-center">
                                        <div style="display:inline-block; max-width:100%; background:#fff; border:1px solid #eee; border-radius:4px; padding:10px; line-height:0;">
                                            @php
                                                $qrSvg = preg_replace('/<svg\b/i', '<svg style="max-width:100%;height:auto;display:block;"', $reviewerMobileSignQr, 1);
                                            @endphp
                                            {!! $qrSvg !!}
                                        </div>
                                        <p class="text-muted small" style="margin-top:6px;"><i class="fa fa-clock-o"></i> 链接 24 小时内有效</p>
                                    </div>
                                    <div class="col-sm-8">
                                        @if ($reviewerHasSignature)
                                            <div class="alert alert-success" style="margin-bottom:10px;">
                                                <i class="fa fa-check-circle"></i>
                                                已完成管理员签字（{{ optional($form->reviewer_signed_at)->toDateTimeString() }}），可点击下方「通过」完成审批。如需修改可重新扫码签字覆盖。
                                            </div>
                                            <div style="background:#fff; border:1px solid #e0e0e0; border-radius:4px; padding:12px; text-align:center;">
                                                <img src="data:image/png;base64,{{ $form->reviewer_signature_data }}" style="max-height:120px; max-width:100%;" alt="管理员签字">
                                            </div>
                                            <p class="text-muted small" style="margin-top:6px; margin-bottom:0;">
                                                <i class="fa fa-user"></i> 签字人：{{ trim((optional($form->reviewerSigner)->first_name ?? '').' '.(optional($form->reviewerSigner)->last_name ?? '')) }}
                                            </p>
                                        @else
                                            <p style="margin-bottom:4px;"><i class="fa fa-mobile" style="font-size:18px; vertical-align:middle;"></i> 请使用手机扫描左侧二维码，打开横版签字页面完成管理员电子签字。</p>
                                            <p class="text-muted small" style="margin-bottom:4px;">签完保存后，本页将自动显示签名，随后点击「通过」即可完成审批。</p>
                                            <p class="text-muted small" id="reviewerSignPollingHint" style="margin-bottom:0;">
                                                <i class="fa fa-spinner fa-spin"></i> 等待手机签字完成，本页每 8 秒自动刷新状态…
                                            </p>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        </div>

                        @if ($reviewerHasSignature)
                            <form method="POST" action="{{ route('approvals.consumable-request-forms.action', [$form, 'approve']) }}">
                                @csrf
                                <button type="submit" class="btn btn-success">通过</button>
                            </form>
                        @else
                            <button type="button" class="btn btn-success" disabled title="请先完成管理员电子签字">通过（请先签字）</button>
                        @endif
                    @endif

                    @if (in_array($statusValue, ['submitted', 'viewed', 'assigned', 'signed'], true))
                        <hr>
                        <form method="POST" action="{{ route('approvals.consumable-request-forms.action', [$form, 'return']) }}" class="form-inline">
                            @csrf
                            <input type="text" name="review_note" class="form-control" placeholder="退回意见（必填）" style="width: 60%;" required>
                            <button type="submit" class="btn btn-warning">{{ $statusValue === 'signed' ? '退回签字' : '退回修改' }}</button>
                        </form>
                    @endif

                    @if (in_array($statusValue, ['submitted', 'viewed', 'assigned', 'signed', 'returned'], true))
                        <form method="POST" action="{{ route('approvals.consumable-request-forms.action', [$form, 'reject']) }}" class="form-inline" style="margin-top: 8px;">
                            @csrf
                            <input type="text" name="review_note" class="form-control" placeholder="拒绝原因（必填）" style="width: 60%;" required>
                            <button type="submit" class="btn btn-danger">拒绝并关闭</button>
                        </form>
                    @endif

                    @if ($statusValue === 'returned')
                        <p class="text-muted">该申请单已退回，等待申请人修改后重新提交；也可拒绝并关闭。</p>
                    @endif

                    @if (in_array($statusValue, ['approved', 'rejected'], true))
                        <p class="text-muted">该申请单已结束，无可执行操作。</p>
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
