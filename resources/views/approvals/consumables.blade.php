@extends('layouts.default')

@section('title')
    审批 - 耗材
@stop

@section('content')
<div class="row">
    <div class="col-md-12">
        <h2>审批中心</h2>
        <p class="text-muted">耗材申请单的审批处理。分类入口：</p>
        <ul class="nav nav-pills" style="margin-bottom: 15px;">
            <li><a href="{{ route('approvals.assets') }}">资产</a></li>
            @can('create', \App\Models\Accessory::class)
                <li><a href="{{ route('approvals.accessories') }}">配件</a></li>
            @endcan
            @if (auth()->user()->can('create', \App\Models\Consumable::class) || auth()->user()->can('consumables.purchase.approve'))
                <li class="active"><a href="{{ route('approvals.consumables') }}">耗材</a></li>
            @endif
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
@if ($errors->any())
    <div class="row"><div class="col-md-12"><div class="alert alert-danger">{{ $errors->first() }}</div></div></div>
@endif

@if ($canRequestApprove)
<div class="row">
    <div class="col-md-12">
        <div class="box box-default">
            <div class="box-header with-border">
                <h3 class="box-title">待处理耗材申请单（{{ $pending->count() }}）</h3>
            </div>
            <div class="box-body table-responsive no-padding">
                @if ($pending->isEmpty())
                    <p class="text-muted" style="padding: 15px;">暂无待处理耗材申请单。</p>
                @else
                    <table class="table table-striped">
                        <thead>
                            <tr>
                                <th>申请单编号</th>
                                <th>申请人</th>
                                <th>部门</th>
                                <th>申请耗材类型</th>
                                <th>申请数量</th>
                                <th>状态</th>
                                <th>提交时间</th>
                                <th style="width: 100px;">操作</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($pending as $r)
                                <tr>
                                    <td>{{ $r->form_no ?: '#'.$r->id }}</td>
                                    <td>
                                        {{ $r->applicant_name }}
                                        <br><small class="text-muted">{{ $r->employee_number }} / {{ $r->phone }}</small>
                                    </td>
                                    <td>{{ $r->department }}</td>
                                    <td>{{ $r->requested_category_name ?: optional($r->requestedCategory)->name ?: '-' }}</td>
                                    <td>{{ $r->requested_quantity }}</td>
                                    <td><span class="label label-{{ $r->status->color() }}">{{ $r->status->label() }}</span></td>
                                    <td>{{ optional($r->created_at)->toDateTimeString() }}</td>
                                    <td>
                                        <a href="{{ route('approvals.consumable-request-forms.show', [$r, 'return_to' => route('approvals.consumables')]) }}" class="btn btn-sm btn-primary">查看</a>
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
                <h3 class="box-title">最近处理记录（{{ $handled->count() }}）</h3>
            </div>
            <div class="box-body table-responsive no-padding">
                @if ($handled->isEmpty())
                    <p class="text-muted" style="padding: 15px;">暂无最近处理记录。</p>
                @else
                    <table class="table table-striped">
                        <thead>
                            <tr>
                                <th>申请单编号</th>
                                <th>申请人</th>
                                <th>申请耗材类型</th>
                                <th>耗材型号</th>
                                <th>分配数量</th>
                                <th>状态</th>
                                <th>处理人</th>
                                <th>处理时间</th>
                                <th style="width: 100px;">操作</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($handled as $r)
                                <tr>
                                    <td>{{ $r->form_no ?: '#'.$r->id }}</td>
                                    <td>
                                        {{ $r->applicant_name }}
                                        <br><small class="text-muted">{{ $r->employee_number }}</small>
                                    </td>
                                    <td>{{ $r->requested_category_name ?: optional($r->requestedCategory)->name ?: '-' }}</td>
                                    <td>{{ $r->assigned_consumable_name ?: '-' }}</td>
                                    <td>{{ $r->assigned_quantity ?? '-' }}</td>
                                    <td><span class="label label-{{ $r->status->color() }}">{{ $r->status->label() }}</span></td>
                                    <td>{{ optional($r->reviewer)->display_name ?: '-' }}</td>
                                    <td>{{ optional($r->reviewed_at)->toDateTimeString() ?: '-' }}</td>
                                    <td>
                                        <a href="{{ route('approvals.consumable-request-forms.show', [$r, 'return_to' => route('approvals.consumables')]) }}" class="btn btn-sm btn-default">查看</a>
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
@endif

<div class="row">
    <div class="col-md-12">
        <div class="box box-warning" id="consumable-purchase-pending">
            <div class="box-header with-border">
                <h3 class="box-title"><i class="fa fa-shopping-cart"></i> 待处理耗材采购申请单（{{ $purchasePending->count() }}）</h3>
            </div>
            <div class="box-body table-responsive no-padding">
                @if ($purchasePending->isEmpty())
                    <p class="text-muted" style="padding: 15px;">暂无待处理耗材采购申请单。</p>
                @else
                    <table class="table table-striped">
                        <thead>
                            <tr>
                                <th>采购单号</th>
                                <th>申请人</th>
                                <th>明细行数</th>
                                <th>要货总量</th>
                                <th>状态</th>
                                <th>提交时间</th>
                                <th style="width: 100px;">操作</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($purchasePending as $o)
                                <tr>
                                    <td>{{ $o->form_no }}</td>
                                    <td>{{ optional($o->creator)->first_name }} {{ optional($o->creator)->last_name }}</td>
                                    <td>{{ $o->items->count() }}</td>
                                    <td>{{ $o->totalRequestedQty() }}</td>
                                    <td><span class="label label-{{ $o->status->color() }}">{{ $o->status->label() }}</span></td>
                                    <td>{{ optional($o->created_at)->toDateTimeString() }}</td>
                                    <td>
                                        <a href="{{ route('consumables.purchase.show', $o) }}?return_to={{ urlencode(route('approvals.consumables')) }}" class="btn btn-sm btn-primary">查看</a>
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
                <h3 class="box-title">最近处理的采购单（{{ $purchaseHandled->count() }}）</h3>
            </div>
            <div class="box-body table-responsive no-padding">
                @if ($purchaseHandled->isEmpty())
                    <p class="text-muted" style="padding: 15px;">暂无最近处理的采购单。</p>
                @else
                    <table class="table table-striped">
                        <thead>
                            <tr>
                                <th>采购单号</th>
                                <th>申请人</th>
                                <th>要货总量</th>
                                <th>状态</th>
                                <th>更新时间</th>
                                <th style="width: 100px;">操作</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($purchaseHandled as $o)
                                <tr>
                                    <td>{{ $o->form_no }}</td>
                                    <td>{{ optional($o->creator)->first_name }} {{ optional($o->creator)->last_name }}</td>
                                    <td>{{ $o->totalRequestedQty() }}</td>
                                    <td>
                                        @if (! empty($o->stockin_return_note) && $o->status === \App\Enums\ConsumablePurchaseOrderState::LeaderApproved)
                                            <span class="label label-warning">入库已退回（待重提）</span>
                                        @else
                                            <span class="label label-{{ $o->status->color() }}">{{ $o->status->label() }}</span>
                                        @endif
                                    </td>
                                    <td>{{ optional($o->updated_at)->toDateTimeString() }}</td>
                                    <td>
                                        <a href="{{ route('consumables.purchase.show', $o) }}?return_to={{ urlencode(route('approvals.consumables')) }}" class="btn btn-sm btn-default">查看</a>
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
