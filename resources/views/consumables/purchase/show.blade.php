@extends('layouts.default')

@section('title')
    采购单 {{ $order->form_no }}
@stop

@section('content')
    @php
        $status = $order->status;
        $canLeaderApprove = $canApprove && $status === \App\Enums\ConsumablePurchaseOrderState::Submitted;
        $canStockInApprove = $canApprove && $status === \App\Enums\ConsumablePurchaseOrderState::StockInSubmitted;
        $canReceive = $canManage && in_array($status, [
            \App\Enums\ConsumablePurchaseOrderState::LeaderApproved,
            \App\Enums\ConsumablePurchaseOrderState::StockInSubmitted,
            \App\Enums\ConsumablePurchaseOrderState::Discrepancy,
        ], true);
        $canEditResubmit = $canManage && $status === \App\Enums\ConsumablePurchaseOrderState::Returned;
        $canPrint = ! $status->isTerminal() || $status === \App\Enums\ConsumablePurchaseOrderState::Completed;

        // 可逆导航：入口列表（审批中心 / 耗材记录等）附带 return_to（命名路由或同源 URL），
        // 由 Helper::resolveReturnTo 统一解析并防开放重定向；无参数或非法时回退到采购申请列表。
        // $returnToQuery 仅透传合法 return_to 到子表单/子页面，避免外站 URL 出现在页面 HTML。
        $returnTo = request('return_to');
        $returnTo = is_string($returnTo) ? $returnTo : null;
        $backUrl = \App\Helpers\Helper::resolveReturnTo($returnTo, 'consumables.purchase');
        $returnToQuery = \App\Helpers\Helper::returnToQuery($returnTo);
    @endphp

    <div class="row">
        <div class="col-md-12">
            <h2>
                采购单 {{ $order->form_no }}
                <span class="label label-{{ $status->color() }}" style="font-size:14px; vertical-align:middle;">{{ $status->label() }}</span>
                <a href="{{ $backUrl }}" class="btn btn-default btn-sm pull-right">
                    <i class="fa fa-arrow-left"></i> 返回列表
                </a>
            </h2>
        </div>
    </div>

    @include('partials.forms.alerts')

    @if ($status === \App\Enums\ConsumablePurchaseOrderState::Returned)
        <div class="row">
            <div class="col-md-12">
                <div class="alert alert-warning" style="overflow:hidden;">
                    <strong><i class="fa fa-reply"></i> 本采购单已被主管领导退回：</strong>
                    {{ $order->leader_review_note ? e($order->leader_review_note) : '请修改明细后重新提交审批。' }}
                    @if (! empty($order->leaderSigner))
                        <span class="text-muted">（{{ $order->leaderSigner->first_name }} {{ $order->leaderSigner->last_name }}，{{ optional($order->leader_signed_at)->toDateTimeString() }}）</span>
                    @endif
                    @if ($canEditResubmit)
                        <a href="{{ route('consumables.purchase.edit', $order) }}{{ $returnToQuery }}" class="btn btn-warning btn-sm pull-right" style="margin-top:-4px;">
                            <i class="fa fa-pencil"></i> 修改并重新提交
                        </a>
                    @endif
                </div>
            </div>
        </div>
    @endif

    {{-- 入库申请被主管退回：展示退回理由，耗材管理员据此重新登记到货 --}}
    @if ($status === \App\Enums\ConsumablePurchaseOrderState::LeaderApproved && ! empty($order->stockin_return_note))
        <div class="row">
            <div class="col-md-12">
                <div class="alert alert-warning" style="overflow:hidden;">
                    <strong><i class="fa fa-undo"></i> 本批入库申请已被主管领导退回：</strong>
                    {{ e($order->stockin_return_note) }}
                    @if (! empty($order->stockinReturner))
                        <span class="text-muted">（{{ $order->stockinReturner->first_name }} {{ $order->stockinReturner->last_name }}，{{ optional($order->stockin_returned_at)->toDateTimeString() }}）</span>
                    @endif
                    @if ($canReceive)
                        <a href="{{ route('consumables.stockin.receive', $order) }}{{ $returnToQuery }}" class="btn btn-warning btn-sm pull-right" style="margin-top:-4px;">
                            <i class="fa fa-pencil"></i> 修改并重新提交
                        </a>
                    @endif
                </div>
            </div>
        </div>
    @endif

    {{-- 主管领导扫码签字：手机扫码打开横版签字页，签完本页轮询自动显示签名 --}}
    @if ($canLeaderApprove)
        <div class="row">
            <div class="col-md-12">
                <div class="box box-warning">
                    <div class="box-header with-border">
                        <h3 class="box-title"><i class="fa fa-qrcode"></i> 手机扫码签字</h3>
                    </div>
                    <div class="box-body">
                        <div class="row">
                            {{-- 左侧：扫码区（二维码矢量按列宽等比放大，保持清晰） --}}
                            <div class="col-md-4 text-center">
                                <div style="display:inline-block; max-width:100%; background:#fff; border:1px solid #eee; border-radius:4px; padding:12px; line-height:0;">
                                    @php
                                        // Bacon 输出的是矢量 SVG，注入响应式样式使其按列宽等比缩放、不溢出。
                                        $qrSvg = preg_replace('/<svg\b/i', '<svg style="max-width:100%;height:auto;display:block;"', $mobileSignQr, 1);
                                    @endphp
                                    {!! $qrSvg !!}
                                </div>
                                <p class="text-muted small" style="margin-top:8px;"><i class="fa fa-clock-o"></i> 链接 24 小时内有效</p>
                            </div>
                            {{-- 右侧：签字区 --}}
                            <div class="col-md-8">
                                @if ($leaderHasMobileSignature)
                                    <div class="alert alert-success" style="margin-bottom:12px;">
                                        <i class="fa fa-check-circle"></i>
                                        已通过手机扫码完成签字（{{ optional($order->leader_signed_at)->toDateTimeString() }}），
                                        可直接点击右上角「审批通过」。如需修改可重新扫码签字覆盖。
                                    </div>
                                    <div style="background:#fff; border:1px solid #e0e0e0; border-radius:4px; padding:16px; text-align:center;">
                                        <img src="data:image/png;base64,{{ $order->leader_signature_data }}"
                                             style="max-height:130px; max-width:100%;" alt="主管领导签字">
                                    </div>
                                    <p class="text-muted small" style="margin-top:8px; margin-bottom:0;">
                                        <i class="fa fa-user"></i> 签字人：{{ trim((optional($order->leaderSigner)->first_name ?? '').' '.(optional($order->leaderSigner)->last_name ?? '')) }}
                                        　·　
                                        <i class="fa fa-calendar"></i> 签字时间：{{ optional($order->leader_signed_at)->toDateTimeString() }}
                                    </p>
                                @else
                                    <div style="padding:6px 4px;">
                                        <p style="margin-bottom:6px;"><i class="fa fa-mobile" style="font-size:20px; vertical-align:middle;"></i> 请使用手机扫描左侧二维码，打开横版签字页面完成主管领导电子签字。</p>
                                        <p class="text-muted small" style="margin-bottom:6px;">签完保存后，本页将自动显示签名，随后点击右上角「审批通过」即可完成审批。</p>
                                        <p class="text-muted small" id="mobileSignPollingHint" style="margin-bottom:0;">
                                            <i class="fa fa-spinner fa-spin"></i> 等待手机签字完成，本页每 8 秒自动刷新状态…
                                        </p>
                                    </div>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @endif

    {{-- 入库审批扫码签字：仅当在途入库存在差异（入库量 ≠ 要货量）时展示，主管扫码签完本页轮询自动刷新 --}}
    @if ($stockinNeedsLeaderSignature)
        <div class="row">
            <div class="col-md-12">
                <div class="box box-warning">
                    <div class="box-header with-border">
                        <h3 class="box-title"><i class="fa fa-qrcode"></i> 手机扫码签字（入库审批）</h3>
                    </div>
                    <div class="box-body">
                        <div class="row">
                            <div class="col-md-4 text-center">
                                <div style="display:inline-block; max-width:100%; background:#fff; border:1px solid #eee; border-radius:4px; padding:12px; line-height:0;">
                                    @php
                                        $qrStockIn = preg_replace('/<svg\b/i', '<svg style="max-width:100%;height:auto;display:block;"', $mobileStockInSignQr, 1);
                                    @endphp
                                    {!! $qrStockIn !!}
                                </div>
                                <p class="text-muted small" style="margin-top:8px;"><i class="fa fa-clock-o"></i> 链接 24 小时内有效</p>
                            </div>
                            <div class="col-md-8">
                                @if ($stockinLeaderHasFreshSignature)
                                    <div class="alert alert-success" style="margin-bottom:12px;">
                                        <i class="fa fa-check-circle"></i>
                                        已通过手机扫码完成本批次签字（{{ optional($order->leader_signed_at)->toDateTimeString() }}），
                                        点击「审批入库」即可确认。如需修改可重新扫码签字覆盖。
                                    </div>
                                    <div style="background:#fff; border:1px solid #e0e0e0; border-radius:4px; padding:16px; text-align:center;">
                                        <img src="data:image/png;base64,{{ $order->leader_signature_data }}" style="max-height:130px; max-width:100%;" alt="主管领导签字">
                                    </div>
                                @else
                                    <div style="padding:6px 4px;">
                                        <p style="margin-bottom:6px;"><i class="fa fa-mobile" style="font-size:20px; vertical-align:middle;"></i> 本次入库量与要货量不一致，需主管领导确认。请使用手机扫描左侧二维码，打开横版签字页面完成电子签字。</p>
                                        <p class="text-muted small" style="margin-bottom:6px;">签完保存后，本页将自动显示签名，随后点击「审批入库」并勾选「按实际量入库」即可完成确认。</p>
                                        <p class="text-muted small" id="stockInSignPollingHint" style="margin-bottom:0;">
                                            <i class="fa fa-spinner fa-spin"></i> 等待手机签字完成，本页每 8 秒自动刷新状态…
                                        </p>
                                    </div>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @endif

    <div class="row">
        <div class="col-md-12">
            <div class="box box-default">
                <div class="box-header with-border">
                    <h3 class="box-title">基本信息</h3>
                    <div class="box-tools pull-right">
                        @if ($canPrint)
                            <a href="{{ route('consumables.purchase.print', $order) }}{{ $returnToQuery }}" target="_blank" class="btn btn-default btn-sm">
                                <i class="fa fa-print"></i> 打印采购单
                            </a>
                        @endif
                        @if ($canReceive)
                            <a href="{{ route('consumables.stockin.receive', $order) }}{{ $returnToQuery }}" class="btn btn-warning btn-sm">
                                <i class="fa fa-sign-in"></i> 登记到货入库
                            </a>
                        @endif
                        @if ($canEditResubmit)
                            <a href="{{ route('consumables.purchase.edit', $order) }}{{ $returnToQuery }}" class="btn btn-warning btn-sm">
                                <i class="fa fa-pencil"></i> 修改并重新提交
                            </a>
                        @endif
                        @if ($canLeaderApprove)
                            <button type="button" class="btn btn-success btn-sm" data-toggle="modal" data-target="#leaderApproveModal">
                                <i class="fa fa-check"></i> 审批通过
                            </button>
                            <button type="button" class="btn btn-warning btn-sm" data-toggle="modal" data-target="#leaderReturnModal">
                                <i class="fa fa-reply"></i> 退回
                            </button>
                            <button type="button" class="btn btn-danger btn-sm" data-toggle="modal" data-target="#leaderRejectModal">
                                <i class="fa fa-times"></i> 驳回
                            </button>
                        @endif
                        @if ($canStockInApprove)
                            <button type="button" class="btn btn-success btn-sm" data-toggle="modal" data-target="#stockInApproveModal">
                                <i class="fa fa-check"></i> 审批入库
                            </button>
                        @endif
                    </div>
                </div>
                <div class="box-body">
                    <div class="row">
                        <div class="col-md-6">
                            <table class="table table-bordered">
                                <tr><th style="width:120px;">申请单号</th><td>{{ $order->form_no }}</td></tr>
                                <tr><th>申请人</th><td>{{ optional($order->creator)->first_name }} {{ optional($order->creator)->last_name }}</td></tr>
                                <tr><th>申请时间</th><td>{{ optional($order->created_at)->toDateTimeString() }}</td></tr>
                                <tr><th>状态</th><td><span class="label label-{{ $status->color() }}">{{ $status->label() }}</span></td></tr>
                                <tr><th>要货总量</th><td>{{ $order->totalRequestedQty() }}</td></tr>
                                <tr><th>已入库</th><td>{{ $order->totalStockedQty() }}</td></tr>
                            </table>
                        </div>
                        <div class="col-md-6">
                            <table class="table table-bordered">
                                <tr><th style="width:120px;">补充说明</th><td>{{ $order->applicant_note ?: '—' }}</td></tr>
                                <tr><th>主管领导意见</th><td>{{ $order->leader_review_note ?: '—' }}</td></tr>
                                <tr>
                                    <th>主管领导签字</th>
                                    <td>
                                        @if ($order->leader_signature_data)
                                            <img src="data:image/png;base64,{{ $order->leader_signature_data }}" style="max-height:60px; border:1px solid #eee;">
                                            <br><small class="text-muted">{{ optional($order->leaderSigner)->first_name }} {{ optional($order->leaderSigner)->last_name }} · {{ optional($order->leader_signed_at)->toDateTimeString() }}</small>
                                        @else
                                            <span class="text-muted">—</span>
                                        @endif
                                    </td>
                                </tr>
                                <tr>
                                    <th>收货人签字</th>
                                    <td>
                                        @if ($order->receiver_signature_data)
                                            <img src="data:image/png;base64,{{ $order->receiver_signature_data }}" style="max-height:60px; border:1px solid #eee;">
                                            <br><small class="text-muted">{{ optional($order->receiverSigner)->first_name }} {{ optional($order->receiverSigner)->last_name }} · {{ optional($order->receiver_signed_at)->toDateTimeString() }}（最新一批）</small>
                                        @else
                                            <span class="text-muted">—</span>
                                        @endif
                                    </td>
                                </tr>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-md-12">
            <div class="box box-default">
                <div class="box-header with-border"><h3 class="box-title">采购明细</h3></div>
                <div class="box-body table-responsive no-padding">
                    <table class="table table-striped">
                        <thead>
                            <tr>
                                <th>耗材</th>
                                <th>分类</th>
                                <th>要货量</th>
                                <th>已入库</th>
                                <th>剩余待入</th>
                                <th>行状态</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($order->items as $item)
                                <tr>
                                    <td>{{ $item->consumable_name }}</td>
                                    <td>{{ $item->category_name ?: '—' }}</td>
                                    <td>{{ $item->requested_qty }}</td>
                                    <td>{{ $item->stocked_qty }}</td>
                                    <td>{{ $item->remainingQty() }}</td>
                                    <td>
                                        @if ($item->isCompleted())
                                            <span class="label label-success">已完结</span>
                                        @else
                                            <span class="label label-warning">待入库</span>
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

    @if ($status === \App\Enums\ConsumablePurchaseOrderState::StockInSubmitted || $status === \App\Enums\ConsumablePurchaseOrderState::Discrepancy)
        <div class="row">
            <div class="col-md-12">
                <div class="box box-warning">
                    <div class="box-header with-border">
                        <h3 class="box-title">
                            <i class="fa fa-hourglass-half"></i>
                            在途入库申请
                            @if ($status === \App\Enums\ConsumablePurchaseOrderState::Discrepancy)
                                <small class="text-danger">（存在差异，待耗材管理员改量重签）</small>
                            @endif
                        </h3>
                    </div>
                    <div class="box-body table-responsive no-padding">
                        @if ($order->pendingStockin() === [])
                            <p class="text-muted" style="padding:15px;">暂无在途入库申请。</p>
                        @else
                            <table class="table table-striped">
                                <thead><tr><th>耗材</th><th class="text-center">要货量</th><th class="text-center">本次入库量</th></tr></thead>
                                <tbody>
                                    @foreach ($order->pendingStockinWithRequestedQty() as $line)
                                        <tr>
                                            <td>{{ $line['name'] }}</td>
                                            <td class="text-center">{{ $line['requested_qty'] }}</td>
                                            <td class="text-center">{{ $line['qty'] }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                            @if ($order->pending_receiver_signature_data)
                                <div class="box-body">
                                    <strong>收货人签字：</strong>
                                    <img src="data:image/png;base64,{{ $order->pending_receiver_signature_data }}" style="max-height:60px; border:1px solid #eee; margin-left:8px;">
                                    <small class="text-muted">（在途，审批通过后生效）</small>
                                </div>
                            @endif
                        @endif
                    </div>
                </div>
            </div>
        </div>
    @endif

    <div class="row">
        <div class="col-md-12">
            <div class="box box-default">
                <div class="box-header with-border"><h3 class="box-title">入库历史</h3></div>
                <div class="box-body">
                    @if ($batches->isEmpty())
                        <p class="text-muted">暂无入库记录。</p>
                    @else
                        <ul class="timeline">
                            @foreach ($batches as $batch)
                                <li class="time-label">
                                    <span class="bg-green">{{ $batch['time']?->toDateTimeString() }}</span>
                                </li>
                                <li>
                                    <i class="fa fa-cubes bg-blue"></i>
                                    <div class="timeline-item">
                                        <span class="time">
                                            <i class="fa fa-user"></i>
                                            {{ optional($batch['approver'])->first_name }} {{ optional($batch['approver'])->last_name }}
                                        </span>
                                        <h3 class="timeline-header">入库审批通过</h3>
                                        <div class="timeline-body">
                                            <ul>
                                                @foreach ($batch['rows'] as $log)
                                                    <li>{{ optional($log->item)->name ?? '耗材 #'.$log->item_id }}：+{{ $log->quantity }}</li>
                                                @endforeach
                                            </ul>
                                        </div>
                                    </div>
                                </li>
                            @endforeach
                            <li><i class="fa fa-clock-o bg-gray"></i></li>
                        </ul>
                    @endif
                </div>
            </div>
        </div>
    </div>

    {{-- 主管领导审批通过 --}}
    <div class="modal fade" id="leaderApproveModal" tabindex="-1" role="dialog">
        <div class="modal-dialog" role="document">
            <form method="POST" action="{{ route('consumables.purchase.leader-approve', $order) }}{{ $returnToQuery }}">
                @csrf
                <div class="modal-content">
                    <div class="modal-header">
                        <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
                        <h4 class="modal-title">审批通过采购单</h4>
                    </div>
                    <div class="modal-body">
                        <div class="form-group">
                            <label>审批意见（可选）</label>
                            <textarea class="form-control" name="leader_review_note" rows="2" maxlength="1000"></textarea>
                        </div>
                        <div class="form-group">
                            <label>主管领导电子签字 @if (! $leaderHasMobileSignature)<span class="text-danger">*</span>@endif</label>
                            @if ($leaderHasMobileSignature)
                                {{-- 已通过手机扫码签字：不再展示 web 画板，重签一律走手机扫码覆盖 --}}
                                <div class="alert alert-success" style="margin-bottom:12px;">
                                    <i class="fa fa-check-circle"></i> 已通过手机扫码完成签字，确认通过即可。如需修改，请重新扫码签字覆盖。
                                </div>
                                <div style="background:#fff; border:1px solid #e0e0e0; border-radius:4px; padding:12px; text-align:center;">
                                    <img src="data:image/png;base64,{{ $order->leader_signature_data }}"
                                         style="max-height:110px; max-width:100%;" alt="主管领导签字">
                                </div>
                            @else
                                @include('partials.signature-pad', ['name' => 'leader_signature_data', 'required' => true])
                            @endif
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-default" data-dismiss="modal">取消</button>
                        <button type="submit" class="btn btn-success"><i class="fa fa-check"></i> 确认通过</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    {{-- 主管领导驳回 --}}
    <div class="modal fade" id="leaderRejectModal" tabindex="-1" role="dialog">
        <div class="modal-dialog" role="document">
            <form method="POST" action="{{ route('consumables.purchase.leader-reject', $order) }}{{ $returnToQuery }}">
                @csrf
                <div class="modal-content">
                    <div class="modal-header">
                        <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
                        <h4 class="modal-title">驳回采购单</h4>
                    </div>
                    <div class="modal-body">
                        <div class="form-group">
                            <label>驳回理由（可选）</label>
                            <textarea class="form-control" name="leader_review_note" rows="3" maxlength="1000" placeholder="请说明驳回原因，便于耗材管理员修改后重新提交"></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-default" data-dismiss="modal">取消</button>
                        <button type="submit" class="btn btn-danger"><i class="fa fa-times"></i> 确认驳回</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    {{-- 主管领导退回（退还修改） --}}
    <div class="modal fade" id="leaderReturnModal" tabindex="-1" role="dialog">
        <div class="modal-dialog" role="document">
            <form method="POST" action="{{ route('consumables.purchase.leader-return', $order) }}{{ $returnToQuery }}">
                @csrf
                <div class="modal-content">
                    <div class="modal-header">
                        <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
                        <h4 class="modal-title">退回采购单（退还修改）</h4>
                    </div>
                    <div class="modal-body">
                        <div class="callout callout-warning">
                            退回后，采购单状态变为「已退回（待修改）」，耗材管理员可修改明细后重新提交审批。
                        </div>
                        <div class="form-group">
                            <label>退回理由 <span class="text-danger">*</span></label>
                            <textarea class="form-control" name="leader_review_note" rows="3" maxlength="1000"
                                      required placeholder="请说明退回原因，便于耗材管理员修改后重新提交"></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-default" data-dismiss="modal">取消</button>
                        <button type="submit" class="btn btn-warning"><i class="fa fa-reply"></i> 确认退回</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    {{-- 主管领导退回入库申请（退还修改）—— 复用采购审批退回弹窗设计 --}}
    <div class="modal fade" id="stockinReturnModal" tabindex="-1" role="dialog">
        <div class="modal-dialog" role="document">
            <form method="POST" action="{{ route('consumables.stockin.return', $order) }}{{ $returnToQuery }}">
                @csrf
                <div class="modal-content">
                    <div class="modal-header">
                        <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
                        <h4 class="modal-title">退回入库申请（退还修改）</h4>
                    </div>
                    <div class="modal-body">
                        <div class="callout callout-warning">
                            退回后，本批入库申请将作废，采购单回到「已审批（待入库）」，耗材管理员可重新登记到货后提交审批。
                        </div>
                        <div class="form-group">
                            <label>退回理由 <span class="text-danger">*</span></label>
                            <textarea class="form-control" name="return_note" rows="3" maxlength="1000"
                                      required placeholder="请说明退回原因，便于耗材管理员修改后重新提交"></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-default" data-dismiss="modal">取消</button>
                        <button type="submit" class="btn btn-warning"><i class="fa fa-reply"></i> 确认退回</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    {{-- 主管领导审批入库 --}}
    <div class="modal fade" id="stockInApproveModal" tabindex="-1" role="dialog">
        <div class="modal-dialog" role="document">
            <form method="POST" action="{{ route('consumables.stockin.approve', $order) }}{{ $returnToQuery }}">
                @csrf
                <div class="modal-content">
                    <div class="modal-header">
                        <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
                        <h4 class="modal-title">审批入库</h4>
                    </div>
                    <div class="modal-body">
                        @if ($order->pendingStockin() !== [])
                            <table class="table table-bordered">
                                <thead>
                                    <tr>
                                        <th>耗材型号</th>
                                        <th class="text-center">要货量</th>
                                        <th class="text-center">本次入库量</th>
                                        <th class="text-center">是否一致</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($order->pendingStockinWithRequestedQty() as $line)
                                        @php $lineMatch = (int) $line['qty'] === (int) $line['requested_qty']; @endphp
                                        <tr>
                                            <td>{{ $line['name'] }}</td>
                                            <td class="text-center">{{ $line['requested_qty'] }}</td>
                                            <td class="text-center">{{ $line['qty'] }}</td>
                                            <td class="text-center">
                                                @if ($lineMatch)
                                                    <span class="label label-success"><i class="fa fa-check"></i> 一致</span>
                                                @else
                                                    <span class="label label-warning"><i class="fa fa-exclamation-triangle"></i> 不一致</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @endif

                        {{-- 仅当本次入库量与要货量不一致时，展示「按实际入库」勾选与主管签字区；一致时免签直接确认。 --}}
                        @if ($stockinNeedsLeaderSignature)
                            <div class="form-group">
                                <label style="font-weight:normal;">
                                    <input type="checkbox" name="accept_actual" value="1">
                                    实际到货量与要货量不一致时，<strong>按实际量入库</strong>（该行完结，要货需求确认完结，不再补差额）
                                </label>
                                <p class="help-block text-muted">不勾选且存在差异时，将退回耗材管理员改量重签后重新审批。</p>
                            </div>
                            <div class="form-group" style="margin-bottom:0;">
                                <label>主管领导电子签字 <span class="text-danger">*</span></label>
                                @if ($stockinLeaderHasFreshSignature)
                                    <div class="alert alert-success" style="margin-bottom:10px;">
                                        <i class="fa fa-check-circle"></i> 已通过手机扫码完成本批次签字，确认入库即可。如需修改，请重新扫码签字覆盖。
                                    </div>
                                    <div style="background:#fff; border:1px solid #e0e0e0; border-radius:4px; padding:12px; text-align:center;">
                                        <img src="data:image/png;base64,{{ $order->leader_signature_data }}"
                                             style="max-height:110px; max-width:100%;" alt="主管领导签字">
                                    </div>
                                @else
                                    <p class="text-muted small">请使用本页「手机扫码签字」二维码完成签字，或在下方画板签字。</p>
                                    @include('partials.signature-pad', ['name' => 'leader_signature_data', 'required' => true])
                                @endif
                            </div>
                        @endif
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-default" data-dismiss="modal">取消</button>
                        <button type="button" class="btn btn-warning" data-open-stockin-return>
                            <i class="fa fa-undo"></i> 退回
                        </button>
                        <button type="submit" class="btn btn-success"><i class="fa fa-check"></i> 确认入库</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
@stop

@section('moar_scripts')
    @if ($pollLeaderSignature)
        <script nonce="{{ csrf_token() }}">
            $(function () {
                var baseUrl = @json(route('consumables.purchase.signature-status', $order));
                var since = @json($leaderPollSince);
                // 入库审批场景传 since=本批收货人提交时间，仅当主管在其后签字才判定「已签」，
                // 避免误把采购审批阶段的旧签字当作已签而死循环刷新。
                var pollUrl = since
                    ? baseUrl + (baseUrl.indexOf('?') >= 0 ? '&' : '?') + 'since=' + encodeURIComponent(since)
                    : baseUrl;
                var attempts = 0;
                var hint = document.getElementById('mobileSignPollingHint') || document.getElementById('stockInSignPollingHint');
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

    {{-- 入库审批弹窗 ↔ 退回理由弹窗 的串行切换：Bootstrap 3 不支持嵌套弹窗，
         必须先关后开，否则第二个弹窗被 backdrop 压住、显示在底层。 --}}
    <script nonce="{{ csrf_token() }}">
        $(function () {
            var $approve = $('#stockInApproveModal');
            var $return  = $('#stockinReturnModal');
            var submitted = false;

            // 审批弹窗点「退回」：先关审批弹窗，完全隐藏后再开退回弹窗
            $(document).on('click', '[data-open-stockin-return]', function () {
                $approve.modal('hide');
                $approve.one('hidden.bs.modal', function () {
                    $return.modal('show');
                });
            });

            // 确认退回是表单提交（会整页跳转），标记后不再回开审批弹窗
            $return.find('form').on('submit', function () { submitted = true; });

            // 退回弹窗取消 / 关闭（×）→ 回到入库审批弹窗
            $return.on('hidden.bs.modal', function () {
                if (!submitted) {
                    $approve.modal('show');
                }
            });
        });
    </script>
@stop
