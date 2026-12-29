@extends('layouts.default')

@section('title')
    耗材记录
@stop

@section('content')
    <div class="row">
        <div class="col-md-12">
            <h2>耗材记录</h2>
            <ul class="nav nav-pills" style="margin-bottom: 15px;">
                <li class="{{ $tab === 'requests' ? 'active' : '' }}">
                    <a href="{{ route('consumables.records') }}">申请记录</a>
                </li>
                <li class="{{ $tab === 'purchases' ? 'active' : '' }}">
                    <a href="{{ route('consumables.records', ['tab' => 'purchases']) }}">采购记录</a>
                </li>
                <li class="{{ $tab === 'stockins' ? 'active' : '' }}">
                    <a href="{{ route('consumables.records', ['tab' => 'stockins']) }}">入库记录</a>
                </li>
            </ul>
        </div>
    </div>

    @if ($tab === 'requests' && $filteredConsumable)
        <div class="row">
            <div class="col-md-12">
                <div class="alert alert-info" style="margin-bottom: 15px;">
                    当前按耗材筛选：<strong>{{ $filteredConsumable->name }}</strong>
                    <a href="{{ route('consumables.records') }}" class="alert-link" style="margin-left: 10px;">清除筛选</a>
                </div>
            </div>
        </div>
    @endif

    <div class="row">
        <div class="col-md-12">
            <div class="box box-default">
                <div class="box-header with-border">
                    <h3 class="box-title">
                        @if ($tab === 'purchases')
                            采购记录
                        @elseif ($tab === 'stockins')
                            入库记录
                        @else
                            申请记录（{{ $requests->total() }}）
                        @endif
                    </h3>
                </div>
                @include('consumable-records._search_bar')
                <div class="box-body table-responsive no-padding">
                    @if ($tab === 'requests')
                        @if ($requests->isEmpty())
                            <p class="text-muted" style="padding: 15px;">暂无耗材申请记录。</p>
                        @else
                            <table class="table table-striped">
                                <thead>
                                    <tr>
                                        <th>申请单编号</th>
                                        <th>申请人</th>
                                        <th>部门</th>
                                        <th>耗材类型</th>
                                        <th>申请数量</th>
                                        <th>分配耗材</th>
                                        <th>状态</th>
                                        <th>提交时间</th>
                                        <th style="width: 100px;">操作</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($requests as $r)
                                        <tr>
                                            <td>{{ $r->form_no ?: '#'.$r->id }} @if(($r->source ?? null) === 'qr')<span class="label label-info" style="font-size:10px">扫码</span>@endif</td>
                                            <td>
                                                {{ $r->applicant_name }}
                                                <br><small class="text-muted">{{ $r->employee_number ?: '-' }}</small>
                                            </td>
                                            <td>{{ $r->department ?: '-' }}</td>
                                            <td>{{ $r->requested_category_name ?: optional($r->requestedCategory)->name ?: '-' }}</td>
                                            <td>{{ $r->requested_quantity }}</td>
                                            <td>
                                                {{ $r->assigned_consumable_name ?: '-' }}
                                                @if ($r->assigned_quantity)
                                                    <br><small class="text-muted">× {{ $r->assigned_quantity }}</small>
                                                @endif
                                            </td>
                                            <td><span class="label label-{{ $r->status->color() }}">{{ $r->status->label() }}</span></td>
                                            <td>{{ optional($r->created_at)->toDateTimeString() }}</td>
                                            <td>
                                                <a href="{{ route('approvals.consumable-request-forms.show', [$r, 'return_to' => request()->fullUrl()]) }}"
                                                   class="btn btn-sm btn-default">查看</a>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @endif
                    @elseif ($tab === 'purchases')
                        @if (! $purchases || $purchases->isEmpty())
                            <p class="text-muted" style="padding: 30px 15px; text-align: center;">暂无采购记录。</p>
                        @else
                            <table class="table table-striped">
                                <thead>
                                    <tr>
                                        <th>采购单号</th>
                                        <th>申请人</th>
                                        <th>明细行数</th>
                                        <th>要货总量</th>
                                        <th>已入库</th>
                                        <th>状态</th>
                                        <th>提交时间</th>
                                        <th style="width: 90px;">操作</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($purchases as $p)
                                        <tr>
                                            <td>{{ $p->form_no }}</td>
                                            <td>{{ optional($p->creator)->first_name }} {{ optional($p->creator)->last_name }}</td>
                                            <td>{{ $p->items->count() }}</td>
                                            <td>{{ $p->totalRequestedQty() }}</td>
                                            <td>{{ $p->totalStockedQty() }}</td>
                                            <td><span class="label label-{{ $p->status->color() }}">{{ $p->status->label() }}</span></td>
                                            <td>{{ optional($p->created_at)->toDateTimeString() }}</td>
                                            <td><a href="{{ route('consumables.purchase.show', $p) }}?return_to={{ urlencode(request()->fullUrl()) }}" class="btn btn-sm btn-default">查看</a></td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @endif
                    @elseif ($tab === 'stockins')
                        @if (! $stockins || $stockins->isEmpty())
                            <p class="text-muted" style="padding: 30px 15px; text-align: center;">暂无入库记录。</p>
                        @else
                            <table class="table table-striped">
                                <thead>
                                    <tr>
                                        <th>采购单号</th>
                                        <th>入库人</th>
                                        <th>耗材名称</th>
                                        <th>耗材分类</th>
                                        <th>要货数量</th>
                                        <th>实际入库数量</th>
                                        <th>入库时间</th>
                                        <th style="width: 90px;">操作</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($stockins as $row)
                                        @php
                                            $order = $row->order;
                                            $receiver = $order ? $order->receiverSigner : null;
                                        @endphp
                                        <tr>
                                            <td>
                                                @if ($order)
                                                    <a href="{{ route('consumables.purchase.show', $order) }}?return_to={{ urlencode(request()->fullUrl()) }}">{{ $order->form_no }}</a>
                                                @else
                                                    -
                                                @endif
                                            </td>
                                            <td>{{ $receiver ? trim(($receiver->first_name ?? '').' '.($receiver->last_name ?? '')) : '-' }}</td>
                                            <td>{{ $row->consumable_name ?: '-' }}</td>
                                            <td>{{ $row->category_name ?: '-' }}</td>
                                            <td>{{ $row->requested_qty }}</td>
                                            <td>{{ $row->stocked_qty }}</td>
                                            <td>{{ optional($row->stocked_at)->toDateTimeString() ?: '-' }}</td>
                                            <td>
                                                @if ($order)
                                                    <a href="{{ route('consumables.purchase.show', $order) }}?return_to={{ urlencode(request()->fullUrl()) }}" class="btn btn-sm btn-default">查看</a>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @endif
                    @endif
                </div>
                @php
                    $paginator = $tab === 'requests' ? $requests : ($tab === 'purchases' ? $purchases : $stockins);
                @endphp
                @if ($paginator && $paginator->hasPages())
                    <div class="box-footer">
                        {{ $paginator->links() }}
                    </div>
                @endif
            </div>
        </div>
    </div>
@stop
