@extends('guest.layout')

@php
    // 资产领用申请单「管理员审批签字」横版签字页。
    // 复用 guest.layout + GF.SignatureModal（与耗材管理员签字页同一签字组件），
    // 仅展示字段 / 文案不同；签名提交到 signUrl，状态轮询 statusUrl。
    $pageTitle = $pageTitle ?? '资产领用申请 · 管理员审批签字';
    $signLabel = $signLabel ?? '管理员电子签字';
    $signSubHint = $signSubHint ?? '签完保存后，回到电脑端或 App 点击「通过」完成审批';
@endphp

@section('title', $pageTitle)

@section('content')
    <div class="card">
        <h2>{{ $pageTitle }}</h2>
        <div class="kv"><span>申请单号</span><span>{{ $form->form_no }}</span></div>
        <div class="kv"><span>申请人</span><span>{{ $form->applicant_name }}</span></div>
        <div class="kv"><span>部门</span><span>{{ $form->department }}</span></div>
        <div class="kv"><span>申请设备类型</span><span>{{ $form->requested_category_name ?: optional($form->requestedCategory)->name }}</span></div>
        @if ($form->assigned_asset_tag)
            <div class="kv"><span>已分配资产编号</span><span>{{ $form->assigned_asset_tag }}</span></div>
        @endif
        @if ($form->assigned_serial)
            <div class="kv"><span>设备序列号</span><span>{{ $form->assigned_serial }}</span></div>
        @endif
        <div class="kv"><span>当前状态</span><span>{{ $form->status->label() }}</span></div>
    </div>

    @if (! $canSign)
        <div class="card">
            <p class="hint hint-error" style="margin:0;">该申请单当前状态（{{ $form->status->label() }}）不允许签字，可能已审批通过 / 驳回或已退回。</p>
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
