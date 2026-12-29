@extends('layouts.default')

@section('title')
    修改采购申请 - {{ $order->form_no }}
@stop

@section('content')
    <div class="row">
        <div class="col-md-12">
            <h2>
                修改采购申请
                <small class="text-muted">{{ $order->form_no }}</small>
            </h2>
            <p class="text-muted">本采购单被主管领导退回，请修改明细后重新提交审批。</p>
        </div>
    </div>

    @include('partials.forms.alerts')

    @if (! empty($order->leader_review_note))
        <div class="row">
            <div class="col-md-12">
                <div class="alert alert-warning">
                    <strong><i class="fa fa-reply"></i> 退回理由：</strong>
                    {{ e($order->leader_review_note) }}
                    @if (! empty($order->leaderSigner))
                        <span class="text-muted">（{{ $order->leaderSigner->first_name }} {{ $order->leaderSigner->last_name }}，{{ optional($order->leader_signed_at)->toDateTimeString() }}）</span>
                    @endif
                </div>
            </div>
        </div>
    @endif

    <div class="row">
        <div class="col-md-12">
            <div class="box box-default">
                <div class="box-header with-border">
                    <h3 class="box-title">采购明细</h3>
                </div>
                @include('consumables.purchase._form', [
                    'action' => route('consumables.purchase.update', $order),
                    'order' => $order,
                    'submitLabel' => '保存并重新提交',
                ])
            </div>
        </div>
    </div>
@stop

@section('moar_scripts')
    @include('consumables.purchase._form_scripts')
@stop
