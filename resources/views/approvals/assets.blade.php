@extends('layouts.default')

@section('title')
    审批 - 资产
@stop

@section('content')
<div class="row">
    <div class="col-md-12">
        <h2>审批中心</h2>
        <p class="text-muted">领用申请单与退还单的审批处理。分类入口：</p>
        <ul class="nav nav-pills" style="margin-bottom: 15px;">
            <li class="active"><a href="{{ route('approvals.assets') }}">资产</a></li>
            @can('create', \App\Models\Accessory::class)
                <li><a href="{{ route('approvals.accessories') }}">配件</a></li>
            @endcan
            @can('create', \App\Models\Consumable::class)
                <li><a href="{{ route('approvals.consumables') }}">耗材</a></li>
            @endcan
            @can('create', \App\Models\Component::class)
                <li><a href="{{ route('approvals.components') }}">组件</a></li>
            @endcan
        </ul>
    </div>
</div>

@if (session('success'))
    <div class="row"><div class="col-md-12"><div class="alert alert-success">{{ session('success') }}</div></div></div>
@endif
@if (session('error'))
    <div class="row"><div class="col-md-12"><div class="alert alert-danger">{{ session('error') }}</div></div></div>
@endif

<div class="row">
    <div class="col-md-12">
        <div class="box box-default">
            <div class="box-header with-border">
                <h3 class="box-title">待处理领用申请单（{{ $requests->count() }}）</h3>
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
                                <th>设备类型</th>
                                <th>签字</th>
                                <th>状态</th>
                                <th>提交时间</th>
                                <th style="width: 360px;">操作</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($requests as $r)
                                @php
                                    $statusValue = $r->status->value;
                                    $options = $assignable[$r->id] ?? collect();
                                @endphp
                                <tr>
                                    <td>{{ $r->form_no ?: '#'.$r->id }} @if(($r->source ?? null) === 'qr')<span class="label label-info" style="font-size:10px">扫码</span>@endif</td>
                                    <td>
                                        {{ $r->applicant_name }}
                                        <br><small class="text-muted">{{ $r->employee_number }} / {{ $r->phone }}</small>
                                    </td>
                                    <td>{{ $r->department }}</td>
                                    <td>{{ $r->requested_category_name ?: optional($r->requestedCategory)->name }}</td>
                                    <td>
                                        @if ($r->signature_data)
                                            <span class="label label-success">已签字</span>
                                            @if ($r->signed_at)<br><small class="text-muted">{{ $r->signed_at->format('m-d H:i') }}</small>@endif
                                        @else
                                            <span class="text-muted">未签字</span>
                                        @endif
                                    </td>
                                    <td><span class="label label-{{ $r->status->color() }}">{{ $r->status->label() }}</span></td>
                                    <td>{{ optional($r->created_at)->toDateTimeString() }}</td>
                                    <td>
                                        <a href="{{ route('approvals.request-forms.show', [$r, 'return_to' => route('approvals.assets')]) }}" class="btn btn-sm btn-primary">查看</a>

                                        @if ($statusValue === 'viewed')
                                            <form method="POST" action="{{ route('approvals.request-forms.action', [$r, 'assign']) }}" class="form-inline" style="margin-bottom: 6px;">
                                                @csrf
                                                <select name="asset_id" class="form-control input-sm">
                                                    <option value="">选择资产</option>
                                                    @foreach ($options as $a)
                                                        @php
                                                            $modelName = optional($a->model)->name;
                                                        @endphp
                                                        <option value="{{ $a->id }}">{{ $a->asset_tag }}{{ $modelName ? ' / '.$modelName : '' }}</option>
                                                    @endforeach
                                                </select>
                                                <button type="submit" class="btn btn-sm btn-primary" @disabled($options->isEmpty())>分配</button>
                                            </form>
                                            @if ($options->isEmpty())
                                                <p class="text-muted" style="margin: 0;"><small>该分类下暂无可用资产</small></p>
                                            @endif
                                        @endif

                                        @if ($statusValue === 'assigned')
                                            <p class="text-muted" style="margin: 0;">
                                                <small>已分配 {{ $r->assigned_asset_tag }}，等待申请人签字</small>
                                            </p>
                                        @endif

                                        @if ($statusValue === 'signed')
                                            <form method="POST" action="{{ route('approvals.request-forms.action', [$r, 'approve']) }}" style="display:inline">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-success">通过</button>
                                            </form>
                                        @endif

                                        @if (in_array($statusValue, ['submitted', 'viewed', 'assigned', 'signed'], true))
                                            <form method="POST" action="{{ route('approvals.request-forms.action', [$r, 'return']) }}" class="form-inline" style="margin-top: 6px;">
                                                @csrf
                                                <input type="text" name="review_note" class="form-control input-sm" placeholder="退回意见" style="width: 150px;" required>
                                                <button type="submit" class="btn btn-sm btn-warning">{{ $statusValue === 'signed' ? '退回签字' : '退回' }}</button>
                                            </form>
                                        @endif

                                        @if (in_array($statusValue, ['submitted', 'viewed', 'assigned', 'signed', 'returned'], true))
                                            <form method="POST" action="{{ route('approvals.request-forms.action', [$r, 'reject']) }}" class="form-inline" style="margin-top: 6px;">
                                                @csrf
                                                <input type="text" name="review_note" class="form-control input-sm" placeholder="拒绝原因" style="width: 150px;" required>
                                                <button type="submit" class="btn btn-sm btn-danger">拒绝并关闭</button>
                                            </form>
                                        @endif

                                        @if ($statusValue === 'returned')
                                            <p class="text-muted" style="margin-top: 6px;"><small>等待申请人修改后重新提交；也可拒绝并关闭。</small></p>
                                        @endif

                                        @if ($r->review_note)
                                            <p class="text-muted" style="margin-top: 6px;"><small>意见：{{ $r->review_note }}</small></p>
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
                                <th>签字</th>
                                <th>状态</th>
                                <th>提交时间</th>
                                <th style="width: 320px;">操作</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($returns as $r)
                                @php $statusValue = $r->status->value; @endphp
                                <tr>
                                    <td>{{ $r->form_no ?: '#'.$r->id }} @if(($r->source ?? null) === 'qr')<span class="label label-info" style="font-size:10px">扫码</span>@endif</td>
                                    <td>
                                        {{ $r->applicant_name }}
                                        <br><small class="text-muted">{{ $r->employee_number }} / {{ $r->phone }}</small>
                                    </td>
                                    <td>{{ $r->department }}</td>
                                    <td>
                                        {{ $r->asset_tag }}
                                        @if ($r->serial)
                                            <br><small class="text-muted">{{ $r->serial }}</small>
                                        @endif
                                    </td>
                                    <td>
                                        @if ($r->signature_data)
                                            <span class="label label-success">已签字</span>
                                            @if ($r->signed_at)<br><small class="text-muted">{{ $r->signed_at->format('m-d H:i') }}</small>@endif
                                        @else
                                            <span class="text-muted">未签字</span>
                                        @endif
                                    </td>
                                    <td><span class="label label-{{ $r->status->color() }}">{{ $r->status->label() }}</span></td>
                                    <td>{{ optional($r->created_at)->toDateTimeString() }}</td>
                                    <td>
                                        <a href="{{ route('approvals.return-forms.show', [$r, 'return_to' => route('approvals.assets')]) }}" class="btn btn-sm btn-primary">查看</a>

                                        @if ($statusValue === 'viewed')
                                            <form method="POST" action="{{ route('approvals.return-forms.action', [$r, 'approve']) }}" style="display:inline">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-success">通过并回收</button>
                                            </form>
                                        @endif

                                        <form method="POST" action="{{ route('approvals.return-forms.action', [$r, 'return']) }}" class="form-inline" style="margin-top: 6px;">
                                            @csrf
                                            <input type="text" name="review_note" class="form-control input-sm" placeholder="退回意见" style="width: 150px;">
                                            <button type="submit" class="btn btn-sm btn-warning">退回</button>
                                        </form>
                                        <form method="POST" action="{{ route('approvals.return-forms.action', [$r, 'reject']) }}" class="form-inline" style="margin-top: 6px;">
                                            @csrf
                                            <input type="text" name="review_note" class="form-control input-sm" placeholder="拒绝原因" style="width: 150px;">
                                            <button type="submit" class="btn btn-sm btn-danger">拒绝</button>
                                        </form>

                                        @if ($r->review_note)
                                            <p class="text-muted" style="margin-top: 6px;"><small>意见：{{ $r->review_note }}</small></p>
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
                <h3 class="box-title">待处理入库单（{{ $stockIns->count() }}）</h3>
            </div>
            <div class="box-body table-responsive no-padding">
                @if ($stockIns->isEmpty())
                    <p class="text-muted" style="padding: 15px;">暂无待处理入库单。</p>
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
                            @foreach ($stockIns as $form)
                                <tr>
                                    <td>{{ $form->form_no }}</td>
                                    <td>{{ $form->isImport() ? '批量导入' : '单个入库' }}</td>
                                    <td>{{ $form->item_count }}</td>
                                    <td>{{ optional($form->creator)->name ?: '-' }}</td>
                                    <td>
                                        <span class="label label-{{ $form->status->color() }}">{{ $form->status->label() }}</span>
                                    </td>
                                    <td>{{ optional($form->submitted_at ?? $form->created_at)->toDateTimeString() }}</td>
                                    <td>
                                        <a href="{{ route('approvals.asset-stockins.show', [$form, 'return_to' => route('approvals.assets')]) }}" class="btn btn-sm btn-primary">审批</a>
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

@if ($handledStockIns->isNotEmpty())
    <div class="row">
        <div class="col-md-12">
            <div class="box box-default collapsed-box">
                <div class="box-header with-border">
                    <h3 class="box-title">最近处理的入库单（{{ $handledStockIns->count() }}）</h3>
                    <div class="box-tools pull-right">
                        <button type="button" class="btn btn-box-tool" data-widget="collapse"><i class="fa fa-plus"></i></button>
                    </div>
                </div>
                <div class="box-body table-responsive no-padding" style="display: none;">
                    <table class="table table-striped">
                        <thead>
                            <tr>
                                <th>入库单号</th>
                                <th>类型</th>
                                <th>数量</th>
                                <th>提交人</th>
                                <th>状态</th>
                                <th>审批人</th>
                                <th>审批时间</th>
                                <th style="width: 100px;">操作</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($handledStockIns as $form)
                                <tr>
                                    <td>{{ $form->form_no }}</td>
                                    <td>{{ $form->isImport() ? '批量导入' : '单个入库' }}</td>
                                    <td>{{ $form->item_count }}</td>
                                    <td>{{ optional($form->creator)->name ?: '-' }}</td>
                                    <td>
                                        <span class="label label-{{ $form->status->color() }}">{{ $form->status->label() }}</span>
                                    </td>
                                    <td>{{ optional($form->reviewer)->name ?: '-' }}</td>
                                    <td>{{ optional($form->reviewed_at)->toDateTimeString() ?: '-' }}</td>
                                    <td>
                                        <a href="{{ route('approvals.asset-stockins.show', [$form, 'return_to' => route('approvals.assets')]) }}" class="btn btn-sm btn-default">查看</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endif
@stop
