{{--
  桌面端电子签名画板（耗材采购审批 / 耗材入库登记共用）。

  契约：隐藏输入框保存完整 data URL（data:image/png;base64,...），
  控制器用 App\Support\SignatureNormalizer 剥离前缀后再用
  SignatureValidator 校验。与 App 端共用同一服务端契约。

  用法：
    @include('partials.signature-pad', ['name' => 'leader_signature_data'])
  可选参数：
    $name     隐藏输入框 name（默认 signature_data）
    $required 是否必填（默认 true）
--}}
@php
    $sigName = $name ?? 'signature_data';
    // 同页可能多次 include 同一 $name（如审批通过弹窗 + 入库审批弹窗都用 leader_signature_data），
    // 若用 $name 派生 id 会产生重复 DOM id，导致两个画板的 JS 互相干扰（清除重签等失效）。
    // 因此 id 用唯一值，仅 input 的 name 保持 $sigName 以提交到正确字段。
    $sigBase = 'sig_'.uniqid();
    $sigCanvas = $sigBase.'_canvas';
    $sigInput = $sigBase.'_input';
    $sigPreview = $sigBase.'_preview';
    $sigClear = $sigBase.'_clear';
    $sigRequired = isset($required) ? ($required ? 1 : 0) : 1;
@endphp
<div class="signature-pad-wrap" id="{{ $sigBase }}">
    <input type="hidden" name="{{ $sigName }}" id="{{ $sigInput }}" value="" data-required="{{ $sigRequired }}">
    <div class="row">
        <div class="col-md-12">
            <canvas id="{{ $sigCanvas }}" width="460" height="140"
                    style="border:1px solid #ccc; background:#fff; touch-action:none; cursor:crosshair; width:100%; max-width:460px;"></canvas>
        </div>
    </div>
    <div class="row" style="margin-top:6px;">
        <div class="col-md-6">
            <button type="button" class="btn btn-default btn-sm" id="{{ $sigClear }}">
                <i class="fa fa-eraser"></i> 清除重签
            </button>
            <img id="{{ $sigPreview }}" style="display:none; max-height:60px; margin-left:10px; border:1px solid #eee;">
        </div>
        <div class="col-md-6 text-right text-muted small">请在上方框内手写签名，提交后将作为电子签字存档。</div>
    </div>
</div>

<script nonce="{{ csrf_token() }}">
$(function () {
    (function () {
        var canvas = document.getElementById('{{ $sigCanvas }}');
        if (!canvas) { return; }
        var ctx = canvas.getContext('2d');
        var hidden = document.getElementById('{{ $sigInput }}');
        var preview = document.getElementById('{{ $sigPreview }}');
        var clearBtn = document.getElementById('{{ $sigClear }}');
        var drawing = false, hasContent = false, last = null;

        function pos(e) {
            var rect = canvas.getBoundingClientRect();
            var scaleX = canvas.width / rect.width;
            var scaleY = canvas.height / rect.height;
            var p = (e.touches && e.touches[0]) ? e.touches[0] : e;
            return { x: (p.clientX - rect.left) * scaleX, y: (p.clientY - rect.top) * scaleY };
        }
        function start(e) { e.preventDefault(); drawing = true; hasContent = true; last = pos(e); }
        function move(e) {
            if (!drawing) { return; }
            e.preventDefault();
            var p = pos(e);
            ctx.strokeStyle = '#1f2d3d'; ctx.lineWidth = canvas.width * 0.009; ctx.lineCap = 'round'; ctx.lineJoin = 'round';
            ctx.beginPath(); ctx.moveTo(last.x, last.y); ctx.lineTo(p.x, p.y); ctx.stroke();
            last = p;
        }
        function commit() {
            if (!hasContent) { hidden.value = ''; preview.style.display = 'none'; return; }
            var url = canvas.toDataURL('image/png');
            hidden.value = url;
            preview.src = url; preview.style.display = 'inline-block';
        }
        function end() { if (!drawing) { return; } drawing = false; commit(); }

        canvas.addEventListener('mousedown', start);
        canvas.addEventListener('mousemove', move);
        window.addEventListener('mouseup', end);
        canvas.addEventListener('touchstart', start, { passive: false });
        canvas.addEventListener('touchmove', move, { passive: false });
        canvas.addEventListener('touchend', end);

        clearBtn.addEventListener('click', function () {
            ctx.clearRect(0, 0, canvas.width, canvas.height);
            hasContent = false; hidden.value = ''; preview.style.display = 'none';
        });
    })();

    // 提交前校验所有必填签名已填写（一次绑定，覆盖本页所有画板）
    $(document).off('submit.signaturePad').on('submit.signaturePad', 'form', function (e) {
        var ok = true;
        $(this).find('.signature-pad-wrap input[data-required="1"]').each(function () {
            if (!$(this).val()) { ok = false; }
        });
        if (!ok) {
            e.preventDefault();
            alert('请先完成电子签名后再提交。');
        }
    });
});
</script>
