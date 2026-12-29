@extends('layouts.default')

@section('title')
    打印 - 采购单 {{ $order->form_no }}
@stop

@section('content')
    @php
        $returnTo = request('return_to');
        $returnToQuery = \App\Helpers\Helper::returnToQuery(is_string($returnTo) ? $returnTo : null);
    @endphp
    <div class="row no-print">
        <div class="col-md-12" style="margin-bottom:10px;">
            <a href="{{ route('consumables.purchase.show', $order) }}{{ $returnToQuery }}" class="btn btn-default btn-sm">
                <i class="fa fa-arrow-left"></i> 返回详情
            </a>
            <button type="button" class="btn btn-primary btn-sm pull-right" onclick="window.print()">
                <i class="fa fa-print"></i> 打印
            </button>
        </div>
    </div>

    <div class="print-area">
        <div class="row">
            <div class="col-md-10 col-md-offset-1">
                <h2 style="text-align:center; margin:20px 0 5px;">耗材采购申请单</h2>
                <p style="text-align:center; color:#666; margin-bottom:20px;">单号：{{ $order->form_no }}</p>

                <table class="table table-bordered" style="margin-bottom:15px;">
                    <tr>
                        <th style="width:120px;">申请人</th>
                        <td style="width:30%;">{{ optional($order->creator)->first_name }} {{ optional($order->creator)->last_name }}</td>
                        <th style="width:120px;">申请时间</th>
                        <td>{{ optional($order->created_at)->format('Y-m-d H:i') }}</td>
                    </tr>
                    <tr>
                        <th>补充说明</th>
                        <td colspan="3">{{ $order->applicant_note ?: '—' }}</td>
                    </tr>
                </table>

                <table class="table table-bordered">
                    <thead>
                        <tr>
                            <th style="width:50px;">序号</th>
                            <th>耗材名称</th>
                            <th>分类</th>
                            <th style="width:120px;">要货量</th>
                            <th style="width:120px;">已入库</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($order->items as $i => $item)
                            <tr>
                                <td>{{ $i + 1 }}</td>
                                <td>{{ $item->consumable_name }}</td>
                                <td>{{ $item->category_name ?: '—' }}</td>
                                <td>{{ $item->requested_qty }}</td>
                                <td>{{ $item->stocked_qty }}</td>
                            </tr>
                        @endforeach
                        <tr>
                            <td colspan="3" style="text-align:right;"><strong>合计</strong></td>
                            <td><strong>{{ $order->totalRequestedQty() }}</strong></td>
                            <td><strong>{{ $order->totalStockedQty() }}</strong></td>
                        </tr>
                    </tbody>
                </table>

                <div class="row" style="margin-top:30px;">
                    <div class="col-xs-6">
                        <p><strong>主管领导签字：</strong></p>
                        @if ($order->leader_signature_data)
                            <img src="data:image/png;base64,{{ $order->leader_signature_data }}" style="max-height:70px;">
                            <p class="text-muted" style="margin-top:4px;">
                                {{ optional($order->leaderSigner)->first_name }} {{ optional($order->leaderSigner)->last_name }}
                                （{{ optional($order->leader_signed_at)->format('Y-m-d H:i') }}）
                            </p>
                        @else
                            <div style="height:70px; border-bottom:1px solid #ccc;"></div>
                        @endif
                    </div>
                    <div class="col-xs-6">
                        <p><strong>收货人签字：</strong></p>
                        @if ($order->receiver_signature_data)
                            <img src="data:image/png;base64,{{ $order->receiver_signature_data }}" style="max-height:70px;">
                            <p class="text-muted" style="margin-top:4px;">
                                {{ optional($order->receiverSigner)->first_name }} {{ optional($order->receiverSigner)->last_name }}
                                （{{ optional($order->receiver_signed_at)->format('Y-m-d H:i') }}）
                            </p>
                        @else
                            <div style="height:70px; border-bottom:1px solid #ccc;"></div>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>
@stop

@section('moar_scripts')
<style nonce="{{ csrf_token() }}">
@media print {
    .main-header, .main-sidebar, .main-footer, .content-header, .no-print, .navbar, .left-side { display: none !important; }
    .content-wrapper, .right-side, .wrapper { min-height: 0 !important; margin: 0 !important; }
    .print-area { padding: 0; }
    body { background: #fff; }
    a[href]:after { content: none; }
}
</style>
<script nonce="{{ csrf_token() }}">
$(function () { setTimeout(function () { window.print(); }, 500); });
</script>
@stop
