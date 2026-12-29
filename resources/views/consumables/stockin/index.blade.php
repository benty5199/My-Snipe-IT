@extends('layouts.default')

@section('title')
    耗材入库
@stop

@section('content')
    <div class="row">
        <div class="col-md-12">
            <h2>耗材入库</h2>
            <p class="text-muted">展示未完成的耗材采购单。耗材管理员可登记分批到货，主管领导审批后库存自动累加。</p>
        </div>
    </div>

    @include('partials.forms.alerts')

    <div class="row">
        <div class="col-md-12">
            <div class="box box-default">
                <div class="box-header with-border">
                    <h3 class="box-title">未完成入库记录</h3>
                </div>
                <div class="box-body table-responsive no-padding">
                    @if ($orders->isEmpty())
                        <p class="text-muted" style="padding:30px 15px; text-align:center;">暂无待入库的采购单。</p>
                    @else
                        <table class="table table-striped">
                            <thead>
                                <tr>
                                    <th>单号</th>
                                    <th>申请人</th>
                                    <th>待入库行数</th>
                                    <th>要货总量</th>
                                    <th>已入库</th>
                                    <th>状态</th>
                                    <th>更新时间</th>
                                    <th style="width:160px;">操作</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($orders as $o)
                                    @php
                                        $canReceive = $canManage && in_array($o->status, [
                                            \App\Enums\ConsumablePurchaseOrderState::LeaderApproved,
                                            \App\Enums\ConsumablePurchaseOrderState::StockInSubmitted,
                                            \App\Enums\ConsumablePurchaseOrderState::Discrepancy,
                                        ], true);
                                        $canApproveStockIn = $canApprove && $o->status === \App\Enums\ConsumablePurchaseOrderState::StockInSubmitted;
                                    @endphp
                                    <tr>
                                        <td>{{ $o->form_no }}</td>
                                        <td>{{ optional($o->creator)->first_name }} {{ optional($o->creator)->last_name }}</td>
                                        <td>{{ $o->pending_items_count }}</td>
                                        <td>{{ $o->totalRequestedQty() }}</td>
                                        <td>{{ $o->totalStockedQty() }}</td>
                                        <td><span class="label label-{{ $o->status->color() }}">{{ $o->status->label() }}</span></td>
                                        <td>{{ optional($o->updated_at)->toDateTimeString() }}</td>
                                        <td>
                                            <a href="{{ route('consumables.purchase.show', $o) }}?return_to={{ urlencode(route('consumables.stockin')) }}" class="btn btn-xs btn-default">查看</a>
                                            @if ($canReceive)
                                                <a href="{{ route('consumables.stockin.receive', $o) }}?return_to={{ urlencode(route('consumables.stockin')) }}" class="btn btn-xs btn-warning">
                                                    {{ $o->status === \App\Enums\ConsumablePurchaseOrderState::Discrepancy ? '改量重签' : '登记到货' }}
                                                </a>
                                            @endif
                                            @if ($canApproveStockIn)
                                                <a href="{{ route('consumables.purchase.show', $o) }}?return_to={{ urlencode(route('consumables.stockin')) }}" class="btn btn-xs btn-success">审批入库</a>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                        <div class="box-footer">{{ $orders->links() }}</div>
                    @endif
                </div>
            </div>
        </div>
    </div>
@stop
