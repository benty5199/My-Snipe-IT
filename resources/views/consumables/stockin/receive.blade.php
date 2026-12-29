@extends('layouts.default')

@section('title')
    登记到货 - {{ $order->form_no }}
@stop

@section('content')
    @php
        // 透传入口列表的 return_to：返回详情 / 取消 / 提交后均回到原入口列表。
        // 仅透传合法值（命名路由或同源 URL），外站/无效值丢弃，避免出现在页面 HTML。
        $returnTo = request('return_to');
        $returnToQuery = \App\Helpers\Helper::returnToQuery(is_string($returnTo) ? $returnTo : null);
        $backToShowUrl = route('consumables.purchase.show', $order).$returnToQuery;
    @endphp
    <div class="row">
        <div class="col-md-12">
            <h2>
                登记到货：{{ $order->form_no }}
                <a href="{{ $backToShowUrl }}" class="btn btn-default btn-sm pull-right">
                    <i class="fa fa-arrow-left"></i> 返回详情
                </a>
            </h2>
            <p class="text-muted">填写本次实际到货量并完成收货人电子签字，提交后由主管领导审批入库。支持分批、逐行到货。</p>
        </div>
    </div>

    @include('partials.forms.alerts')

    @if (! empty($order->stockin_return_note))
        <div class="row">
            <div class="col-md-12">
                <div class="alert alert-warning" style="overflow:hidden;">
                    <strong><i class="fa fa-undo"></i> 上一批入库申请被主管领导退回：</strong>
                    {{ e($order->stockin_return_note) }}
                    @if (! empty($order->stockinReturner))
                        <span class="text-muted">（{{ $order->stockinReturner->first_name }} {{ $order->stockinReturner->last_name }}，{{ optional($order->stockin_returned_at)->toDateTimeString() }}）</span>
                    @endif
                    <span class="text-muted">请修改后重新提交。</span>
                </div>
            </div>
        </div>
    @endif

    @if ($blockedReason)
        <div class="row">
            <div class="col-md-10 col-md-offset-1">
                <div class="alert alert-warning">{{ $blockedReason }}</div>
                <div class="text-center">
                    <a href="{{ $backToShowUrl }}" class="btn btn-default">返回详情</a>
                </div>
            </div>
        </div>
    @else
        {{-- 收货人扫码签字：手机扫码打开横版签字页，签完本页轮询自动显示签名 --}}
        @if ($canReceiverSign)
            <div class="row">
                <div class="col-md-10 col-md-offset-1">
                    <div class="box box-warning">
                        <div class="box-header with-border">
                            <h3 class="box-title"><i class="fa fa-qrcode"></i> 手机扫码签字（收货人）</h3>
                        </div>
                        <div class="box-body">
                            <div class="row">
                                <div class="col-md-4 text-center">
                                    <div style="display:inline-block; max-width:100%; background:#fff; border:1px solid #eee; border-radius:4px; padding:12px; line-height:0;">
                                        @php
                                            $qrSvg = preg_replace('/<svg\b/i', '<svg style="max-width:100%;height:auto;display:block;"', $mobileReceiverSignQr, 1);
                                        @endphp
                                        {!! $qrSvg !!}
                                    </div>
                                    <p class="text-muted small" style="margin-top:8px;"><i class="fa fa-clock-o"></i> 链接 24 小时内有效</p>
                                </div>
                                <div class="col-md-8">
                                    @if ($receiverHasMobileSignature)
                                        <div class="alert alert-success" style="margin-bottom:12px;">
                                            <i class="fa fa-check-circle"></i>
                                            已通过手机扫码完成收货人签字（{{ optional($order->pending_receiver_signed_at)->toDateTimeString() }}），
                                            填写本次入库量后直接点击「提交入库申请」即可。如需修改可重新扫码签字覆盖。
                                        </div>
                                        <div style="background:#fff; border:1px solid #e0e0e0; border-radius:4px; padding:16px; text-align:center;">
                                            <img src="data:image/png;base64,{{ $order->pending_receiver_signature_data }}"
                                                 style="max-height:130px; max-width:100%;" alt="收货人签字">
                                        </div>
                                        <p class="text-muted small" style="margin-top:8px; margin-bottom:0;">
                                            <i class="fa fa-user"></i> 签字人：{{ trim((optional($order->receiverPendingSigner)->first_name ?? '').' '.(optional($order->receiverPendingSigner)->last_name ?? '')) }}
                                            　·　
                                            <i class="fa fa-calendar"></i> 签字时间：{{ optional($order->pending_receiver_signed_at)->toDateTimeString() }}
                                        </p>
                                    @else
                                        <div style="padding:6px 4px;">
                                            <p style="margin-bottom:6px;"><i class="fa fa-mobile" style="font-size:20px; vertical-align:middle;"></i> 请使用手机扫描左侧二维码，打开横版签字页面完成收货人电子签字。</p>
                                            <p class="text-muted small" style="margin-bottom:6px;">签完保存后，本页将自动显示签名，随后填写本次入库量并点击「提交入库申请」。</p>
                                            <p class="text-muted small" id="receiverSignPollingHint" style="margin-bottom:0;">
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

        @php
            $pendingRows = $order->items->reject(fn ($i) => $i->isCompleted());
        @endphp
        <div class="row">
            <div class="col-md-10 col-md-offset-1">
                <div class="box box-default">
                    <div class="box-header with-border">
                        <h3 class="box-title">本次到货登记</h3>
                    </div>
                    @if ($order->status === \App\Enums\ConsumablePurchaseOrderState::StockInSubmitted)
                        <div class="box-body">
                            <div class="alert alert-warning" style="margin-bottom:0;">
                                已有一批在途入库申请待审批，本次提交将<strong>覆盖</strong>之前未审批的登记内容。
                            </div>
                        </div>
                    @endif
                    @if ($order->status === \App\Enums\ConsumablePurchaseOrderState::Discrepancy)
                        <div class="box-body">
                            <div class="alert alert-danger" style="margin-bottom:0;">
                                上一批入库量存在差异，请修改本次入库量后重新签字提交。
                            </div>
                        </div>
                    @endif
                    <form method="POST" action="{{ route('consumables.stockin.receive.store', $order) }}{{ $returnToQuery }}" id="receive-form">
                        @csrf
                        <div class="box-body table-responsive no-padding">
                            <table class="table table-bordered table-striped">
                                <thead>
                                    <tr>
                                        <th style="width:40px;"><input type="checkbox" id="check-all"></th>
                                        <th>耗材</th>
                                        <th>分类</th>
                                        <th style="width:90px;">要货量</th>
                                        <th style="width:90px;">已入库</th>
                                        <th style="width:90px;">剩余待入</th>
                                        <th style="width:140px;">本次入库量</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($pendingRows as $item)
                                        <tr>
                                            <td>
                                                <input type="checkbox" class="row-check" name="lines[]" value="{{ $item->id }}" checked>
                                            </td>
                                            <td>{{ $item->consumable_name }}</td>
                                            <td>{{ $item->category_name ?: '—' }}</td>
                                            <td>{{ $item->requested_qty }}</td>
                                            <td>{{ $item->stocked_qty }}</td>
                                            <td class="remaining">{{ $item->remainingQty() }}</td>
                                            <td>
                                                <input type="number" class="form-control input-sm qty-input"
                                                       name="qty[{{ $item->id }}]"
                                                       value="{{ $item->remainingQty() }}"
                                                       min="1" max="65535" disabled>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="7" class="text-muted text-center" style="padding:20px;">该采购单所有明细行均已完结。</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                        <div class="box-body">
                            <div class="form-group" style="margin-bottom:0;">
                                <label class="col-md-2 control-label" style="padding-top:8px;">收货人电子签字 @if (! $receiverHasMobileSignature)<span class="text-danger">*</span>@endif</label>
                                <div class="col-md-10">
                                    @if ($receiverHasMobileSignature)
                                        {{-- 已通过手机扫码签字：不再展示 web 画板，重签一律走手机扫码覆盖 --}}
                                        <div class="alert alert-success" style="margin-bottom:10px;">
                                            <i class="fa fa-check-circle"></i> 已通过手机扫码完成签字，确认入库量后提交即可。如需修改，请重新扫码签字覆盖。
                                        </div>
                                        <div class="row">
                                            <div class="col-md-6" style="padding-right:8px;">
                                                {{-- 签名展示卡片：与顶部扫码面板的卡片风格保持一致，通栏居中、整齐统一 --}}
                                                <div style="background:#fff; border:1px solid #e0e0e0; border-radius:4px; padding:14px; text-align:center; min-height:120px; display:flex; align-items:center; justify-content:center;">
                                                    <img src="data:image/png;base64,{{ $order->pending_receiver_signature_data }}"
                                                         style="max-height:90px; max-width:100%;" alt="收货人签字">
                                                </div>
                                            </div>
                                            <div class="col-md-6" style="padding-left:8px;">
                                                <table class="table table-bordered" style="margin-bottom:0; background:#fafafa;">
                                                    <tbody>
                                                        <tr>
                                                            <td style="width:90px; color:#909399; background:#f5f5f5;">签字人</td>
                                                            <td>{{ trim((optional($order->receiverPendingSigner)->first_name ?? '').' '.(optional($order->receiverPendingSigner)->last_name ?? '')) }}</td>
                                                        </tr>
                                                        <tr>
                                                            <td style="color:#909399; background:#f5f5f5;">签字时间</td>
                                                            <td>{{ optional($order->pending_receiver_signed_at)->toDateTimeString() }}</td>
                                                        </tr>
                                                        <tr>
                                                            <td style="color:#909399; background:#f5f5f5;">签字方式</td>
                                                            <td><span class="label label-success"><i class="fa fa-mobile"></i> 手机扫码</span></td>
                                                        </tr>
                                                    </tbody>
                                                </table>
                                            </div>
                                        </div>
                                    @else
                                        @include('partials.signature-pad', ['name' => 'receiver_signature_data', 'required' => true])
                                    @endif
                                </div>
                            </div>
                        </div>
                        <div class="box-footer">
                            <a href="{{ $backToShowUrl }}" class="btn btn-default">取消</a>
                            <button type="submit" class="btn btn-warning pull-right">
                                <i class="fa fa-paper-plane"></i> 提交入库申请
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endif
@stop

@section('moar_scripts')
<script nonce="{{ csrf_token() }}">
$(function () {
    // 勾选行才允许填写/提交本次入库量
    function syncRow($row) {
        var checked = $row.find('.row-check').prop('checked');
        $row.find('.qty-input').prop('disabled', !checked);
        if (!checked) { $row.find('.qty-input').val(''); }
        else if (!$row.find('.qty-input').val()) {
            $row.find('.qty-input').val($row.find('.remaining').text());
        }
    }
    $('.row-check').each(function () { syncRow($(this).closest('tr')); });
    $(document).on('change', '.row-check', function () { syncRow($(this).closest('tr')); });
    $('#check-all').on('change', function () {
        $('.row-check').prop('checked', $(this).prop('checked'));
        $('.row-check').each(function () { syncRow($(this).closest('tr')); });
    });

    $('#receive-form').on('submit', function (e) {
        if ($('.row-check:checked').length === 0) {
            e.preventDefault();
            alert('请至少勾选一行到货明细。');
        }
    });

    @if ($canReceiverSign && ! $receiverHasMobileSignature)
    // 手机扫码签字状态轮询：签完后自动刷新本页显示已存签名
    var pollUrl = @json(route('consumables.stockin.signature-status', $order));
    var attempts = 0;
    var hint = document.getElementById('receiverSignPollingHint');
    var pollTimer = setInterval(function () {
        attempts++;
        $.getJSON(pollUrl).done(function (data) {
            if (data && data.has_signature) {
                clearInterval(pollTimer);
                window.location.reload();
            }
        }).fail(function () { /* 静默，下一轮继续 */ });
        if (attempts > 150 && hint) {
            clearInterval(pollTimer);
            hint.innerHTML = '<i class="fa fa-info-circle"></i> 已停止自动刷新，手机签字后请手动刷新本页。';
        }
    }, 8000);
    @endif
});
</script>
@stop
