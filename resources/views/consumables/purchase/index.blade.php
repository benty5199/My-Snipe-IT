@extends('layouts.default')

@section('title')
    耗材采购申请
@stop

@section('content')
    <div class="row">
        <div class="col-md-12">
            <h2>
                耗材采购申请
                <a class="btn btn-default btn-sm pull-right" data-toggle="modal" data-target="#flowModal" style="margin-left:8px;">
                    <i class="fa fa-question-circle"></i> 耗材采购申请流程
                </a>
            </h2>
            <p class="text-muted">填写耗材明细并提交 → 主管领导审批签字 → 打印采购单 → 分批到货登记入库 → 主管领导审批入库，库存自动累加。</p>
        </div>
    </div>

    @include('partials.forms.alerts')

    <div class="row">
        <div class="col-md-12">
            <div class="box box-default">
                <div class="box-header with-border">
                    <h3 class="box-title">采购明细</h3>
                </div>
                @include('consumables.purchase._form', ['action' => route('consumables.purchase.store')])
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-md-12">
            <div class="box box-warning">
                <div class="box-header with-border">
                    <h3 class="box-title"><i class="fa fa-exclamation-triangle"></i> 库存预警（剩余库存低于预警值）</h3>
                </div>
                <div class="box-body table-responsive no-padding">
                    @if ($lowStock->isEmpty())
                        <p class="text-muted" style="padding:15px;">暂无库存预警，所有耗材库存充足。</p>
                    @else
                        <table class="table table-striped">
                            <thead>
                                <tr>
                                    <th>耗材</th>
                                    <th>分类</th>
                                    <th>剩余库存</th>
                                    <th>预警值</th>
                                    <th>建议要货</th>
                                    <th style="width:100px;">操作</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($lowStock as $c)
                                    @php
                                        $remaining = (int) $c->qty - (int) $c->consumables_users_count;
                                        $gap = max(1, (int) $c->min_amt - $remaining);
                                    @endphp
                                    <tr>
                                        <td>{{ $c->name }}</td>
                                        <td>{{ optional($c->category)->name ?? '—' }}</td>
                                        <td>{{ $remaining }}</td>
                                        <td>{{ $c->min_amt }}</td>
                                        <td class="text-danger">{{ $gap }}</td>
                                        <td>
                                            <button type="button" class="btn btn-xs btn-primary add-from-stock"
                                                    data-id="{{ $c->id }}"
                                                    data-name="{{ $c->name }}"
                                                    data-category="{{ optional($c->category)->name ?? '' }}"
                                                    data-qty="{{ $gap }}">
                                                <i class="fa fa-plus"></i> 加入申请
                                            </button>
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
                    <h3 class="box-title">最近的采购申请</h3>
                </div>
                <div class="box-body table-responsive no-padding">
                    @if ($recentOrders->isEmpty())
                        <p class="text-muted" style="padding:15px;">暂无采购申请记录。</p>
                    @else
                        <table class="table table-striped">
                            <thead>
                                <tr>
                                    <th>单号</th>
                                    <th>申请人</th>
                                    <th>明细行数</th>
                                    <th>要货总量</th>
                                    <th>状态</th>
                                    <th>提交时间</th>
                                    <th style="width:90px;">操作</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($recentOrders as $o)
                                    <tr>
                                        <td>{{ $o->form_no }}</td>
                                        <td>{{ optional($o->creator)->first_name }} {{ optional($o->creator)->last_name }}</td>
                                        <td>{{ $o->items->count() }}</td>
                                        <td>{{ $o->totalRequestedQty() }}</td>
                                        <td><span class="label label-{{ $o->status->color() }}">{{ $o->status->label() }}</span></td>
                                        <td>{{ optional($o->created_at)->toDateTimeString() }}</td>
                                        <td>
                                            <a href="{{ route('consumables.purchase.show', $o) }}" class="btn btn-xs btn-default">查看</a>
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

    {{-- 流程说明弹窗 --}}
    <div class="modal fade" id="flowModal" tabindex="-1" role="dialog">
        <div class="modal-dialog modal-lg" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
                    <h4 class="modal-title">耗材采购申请流程</h4>
                </div>
                <div class="modal-body" style="padding:10px;">
                    @include('consumables.purchase._flow_chart')
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-default" data-dismiss="modal">关闭</button>
                </div>
            </div>
        </div>
    </div>
@stop

@section('moar_scripts')
    @include('consumables.purchase._form_scripts')
@stop
