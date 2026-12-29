@extends('layouts.default')

@section('title')
    资产入库 - 入库单详情
@stop

@section('content')
@php
    $status = $form->status;
    $isAwaiting = $status->isAwaitingAdmin();
    // 优先回到入口传入的 return_to（命名路由或同源 URL），否则按角色回退到对应列表
    $backUrl = \App\Helpers\Helper::resolveReturnTo(request('return_to'), $isApprover ? 'approvals.assets' : 'assets.stockin');
@endphp

<div class="row">
    <div class="col-md-12">
        <h2>
            入库单 {{ $form->form_no }}
            <span class="label label-{{ $status->color() }}">{{ $status->label() }}</span>
        </h2>
        <p class="text-muted">
            <a href="{{ $backUrl }}">{{ $isApprover ? '返回审批列表' : '返回入库列表' }}</a>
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
    <div class="col-md-12">
        <div class="box box-default">
            <div class="box-header with-border">
                <h3 class="box-title">单据信息</h3>
            </div>
            <div class="box-body">
                <table class="table table-condensed" style="margin-bottom: 0;">
                    <tr>
                        <th style="width: 120px;">类型</th>
                        <td>{{ $form->isImport() ? '批量导入' : '单个入库' }}</td>
                        <th style="width: 120px;">数量</th>
                        <td>{{ $form->item_count }}</td>
                    </tr>
                    <tr>
                        <th>提交人</th>
                        <td>{{ optional($form->creator)->name ?: '-' }}</td>
                        <th>提交时间</th>
                        <td>{{ optional($form->submitted_at ?? $form->created_at)->toDateTimeString() }}</td>
                    </tr>
                    @if ($form->isImport())
                        <tr>
                            <th>源文件</th>
                            <td colspan="3">{{ $form->source_file_name ?: '-' }}</td>
                        </tr>
                    @endif
                    @if ($form->note)
                        <tr>
                            <th>入库说明</th>
                            <td colspan="3">{{ $form->note }}</td>
                        </tr>
                    @endif
                    @if ($form->reviewed_at)
                        <tr>
                            <th>审批人</th>
                            <td>{{ optional($form->reviewer)->name ?: '-' }}</td>
                            <th>审批时间</th>
                            <td>{{ $form->reviewed_at->toDateTimeString() }}</td>
                        </tr>
                        <tr>
                            <th>审批意见</th>
                            <td colspan="3">{{ $form->review_note ?: '-' }}</td>
                        </tr>
                    @endif
                </table>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <div class="col-md-12">
        <div class="box box-default">
            <div class="box-header with-border">
                <h3 class="box-title">入库明细（{{ $form->items->count() }}）</h3>
            </div>
            <div class="box-body table-responsive no-padding">
                <table class="table table-striped">
                    <thead>
                        <tr>
                            <th>行号</th>
                            <th>资产号</th>
                            <th>名称</th>
                            <th>设备类型</th>
                            <th>型号</th>
                            <th>状态</th>
                            <th>序列号</th>
                            <th>采购日期</th>
                            <th>采购成本</th>
                            <th>供应商</th>
                            <th>位置</th>
                            <th>领用人</th>
                            <th>结果</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($form->items as $line)
                            <tr>
                                <td>{{ $line->row_number ?: '-' }}</td>
                                <td>{{ $line->asset_tag }}</td>
                                <td>{{ $line->name ?: '-' }}</td>
                                <td>{{ $line->category_name ?: '-' }}</td>
                                <td>{{ $line->model_name ?: '-' }}</td>
                                <td>{{ $line->status_name ?: '-' }}</td>
                                <td>{{ $line->serial ?: '-' }}</td>
                                <td>{{ $line->purchase_date?->format('Y-m-d') ?: '-' }}</td>
                                <td>{{ $line->purchase_cost !== null ? number_format((float) $line->purchase_cost, 2) : '-' }}</td>
                                <td>{{ $line->supplier_name ?: '-' }}</td>
                                <td>{{ $line->current_location_name ?: ($line->location_name ?: '-') }}</td>
                                <td>{{ $line->assigned_user_name ?: '-' }}</td>
                                <td>
                                    @if ($line->asset_id)
                                        <a href="{{ route('hardware.show', $line->asset_id) }}" target="_blank">已入库</a>
                                    @elseif ($line->error_message)
                                        <span class="text-danger">{{ $line->error_message }}</span>
                                    @else
                                        <span class="text-muted">待入库</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

@if ($isOwner && $status->isEditableByApplicant())
    <div class="row">
        <div class="col-md-12">
            <div class="box box-warning">
                <div class="box-header with-border"><h3 class="box-title">重新提交</h3></div>
                <div class="box-body">
                    <p class="text-muted">
                        该入库单已被退回：{{ $form->review_note ?: '无审批意见' }}
                    </p>
                    @if ($form->isImport())
                        <p class="text-muted">批量导入的入库单不支持在线修改，请重新上传文件生成新的入库申请。</p>
                        <a href="{{ route('assets.stockin.import') }}" class="btn btn-default">重新上传 CSV</a>
                    @else
                        <a href="{{ route('assets.stockin.edit', $form) }}" class="btn btn-warning">修改明细</a>
                        <form method="POST" action="{{ route('assets.stockin.submit', $form) }}" style="display: inline-block;">
                            @csrf
                            <button type="submit" class="btn btn-default">不改动，直接重新提交</button>
                        </form>
                    @endif
                </div>
            </div>
        </div>
    </div>
@endif

@if ($isApprover && $isAwaiting)
    <div class="row">
        <div class="col-md-12">
            <div class="box box-primary">
                <div class="box-header with-border"><h3 class="box-title">审批处理</h3></div>
                <div class="box-body">
                    <div class="form-group">
                        <label for="review_note_shared">审批意见（退回 / 拒绝必填）</label>
                        <textarea class="form-control" id="review_note_shared" rows="2"
                                  placeholder="例如：型号与采购申请不一致，请核对后重新提交"></textarea>
                    </div>
                    <p class="help-block">通过后系统会按明细逐条生成资产，并写入资产的创建审计记录。</p>
                </div>
                <div class="box-footer">
                    <form method="POST" action="{{ route('approvals.asset-stockins.action', [$form, 'approve']) }}"
                          style="display: inline-block;" onsubmit="return confirm('确认通过该入库单并生成资产？');">
                        @csrf
                        <input type="hidden" name="review_note" class="js-review-note">
                        <button type="submit" class="btn btn-success">通过并入库</button>
                    </form>
                    <form method="POST" action="{{ route('approvals.asset-stockins.action', [$form, 'return']) }}"
                          style="display: inline-block;" class="js-require-note">
                        @csrf
                        <input type="hidden" name="review_note" class="js-review-note">
                        <button type="submit" class="btn btn-warning">退回修改</button>
                    </form>
                    <form method="POST" action="{{ route('approvals.asset-stockins.action', [$form, 'reject']) }}"
                          style="display: inline-block;" class="js-require-note">
                        @csrf
                        <input type="hidden" name="review_note" class="js-review-note">
                        <button type="submit" class="btn btn-danger">拒绝</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endif
@stop

@section('moar_scripts')
<script nonce="{{ csrf_token() }}">
    // 审批意见输入框与三个动作表单共用，提交前同步到对应隐藏域
    $(document).on('submit', 'form', function () {
        var note = $('#review_note_shared').val();
        $(this).find('.js-review-note').val(note);
    });

    $(document).on('submit', 'form.js-require-note', function () {
        if (! $.trim($('#review_note_shared').val())) {
            alert('退回或拒绝时请填写审批意见。');
            return false;
        }
        return true;
    });
</script>
@stop
