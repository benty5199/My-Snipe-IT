@extends('guest.layout')

@php
    // 主管领导签字（默认）与收货人签字（登记到货扫码）共用此页，文案 / 已存签名来源由控制器传入；
    // 未传入时按主管领导签字的默认值回退，保持向后兼容。
    $pageTitle = $pageTitle ?? '耗材采购申请 · 主管领导签字';
    $signLabel = $signLabel ?? '主管领导电子签字';
    $signSubHint = $signSubHint ?? '签完保存后，回到电脑端点击「审批通过」完成审批';
    $storedSignature = $storedSignature ?? ($order->leader_signature_data ? 'data:image/png;base64,'.$order->leader_signature_data : null);
    $storedSignedAt = $storedSignedAt ?? optional($order->leader_signed_at)->toDateTimeString();
@endphp

@section('title', $pageTitle)

@section('content')
    <div class="card">
        <h2>{{ $pageTitle }}</h2>
        <div class="kv"><span>采购单号</span><span>{{ $order->form_no }}</span></div>
        <div class="kv"><span>申请人</span><span>{{ optional($order->creator)->first_name }} {{ optional($order->creator)->last_name }}</span></div>
        <div class="kv"><span>明细 / 总量</span><span>{{ $order->items->count() }} 项 / {{ $order->totalRequestedQty() }} 件</span></div>
        <div class="kv"><span>提交时间</span><span>{{ optional($order->submitted_at)->toDateTimeString() }}</span></div>
        <div class="kv"><span>当前状态</span><span>{{ $order->status->label() }}</span></div>
    </div>

    @if (! $canSign)
        <div class="card">
            <p class="hint hint-error" style="margin:0;">该采购单当前状态（{{ $order->status->label() }}）不允许签字，可能已审批通过 / 驳回或已退回。</p>
        </div>
    @else
        <div class="card">
            <label>{{ $signLabel }}</label>
            <div id="signTrigger" class="sign-trigger" role="button" tabindex="0">
                <i class="fa fa-pencil-square-o" style="font-size:22px;"></i>
                点击此处签字（横屏书写）
                <span class="sign-trigger-sub">{{ $signSubHint }}</span>
            </div>
        </div>
    @endif

    @if ($hasSignature)
        <div class="card">
            <label>已保存签字</label>
            <img id="savedSig" src="{{ $storedSignature }}" class="sign-img" alt="已保存签字" />
            <p class="hint" style="margin-top:8px;">
                签字时间：{{ $storedSignedAt }}
                @if ($canSign)
                    ｜可点击上方签字区重新签字覆盖。
                @endif
            </p>
        </div>
    @endif
@endsection

@push('scripts')
<script>
    // 横版全屏签字：复用访客资产申请的 GF.SignatureModal（CSS 旋转 -90° + 裁剪缩放导出 PNG）。
    var signUrl = @json($signUrl);

    var trigger = document.getElementById('signTrigger');
    if (trigger) {
        var signModal = GF.SignatureModal({
            hint: '请将手机横过来，横向书写签名',
            onSave: async function (dataUrl) {
                var res = await GF.post(signUrl, { signature_data: dataUrl });
                if (!res.ok) {
                    GF.toast(GF.errorMessage(res));
                    return false;
                }
                GF.toast(res.data.message || '签字成功');
                setTimeout(function () { window.location.reload(); }, 900);
                return true;
            }
        });

        trigger.addEventListener('click', function () { signModal.open(); });
        trigger.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); signModal.open(); }
        });
    }
</script>
@endpush
