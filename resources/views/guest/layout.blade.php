<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no">
    <meta name="robots" content="noindex, nofollow">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', '资产申请')</title>
    <style>
        * { box-sizing: border-box; -webkit-tap-highlight-color: transparent; }
        body {
            margin: 0; background: #f5f6f8; color: #303133;
            font-family: -apple-system, BlinkMacSystemFont, "PingFang SC", "Microsoft YaHei", sans-serif;
            font-size: 15px; padding-bottom: 32px;
        }
        .topbar {
            position: sticky; top: 0; z-index: 10; background: #1e6fd9; color: #fff;
            padding: 14px 16px; font-size: 16px; font-weight: 600; letter-spacing: .5px;
        }
        .wrap { padding: 12px; }
        .card { background: #fff; border-radius: 12px; padding: 14px; margin-bottom: 12px;
                box-shadow: 0 2px 10px rgba(0, 0, 0, .05); }
        .card h2 { font-size: 15px; margin: 0 0 12px; color: #1e6fd9; font-weight: 600; }
        .field { margin-bottom: 12px; }
        .field:last-child { margin-bottom: 0; }
        label { display: block; font-size: 13px; color: #909399; margin-bottom: 6px; }
        input, select, textarea {
            width: 100%; padding: 10px 12px; font-size: 15px; color: #303133; background: #fafafa;
            border: 1px solid #e4e7ed; border-radius: 8px; outline: none;
        }
        input:focus, select:focus, textarea:focus { border-color: #1e6fd9; background: #fff; }
        input[readonly] { color: #909399; background: #f2f3f5; }
        textarea { min-height: 68px; resize: vertical; }
        .with-icon { position: relative; }
        .with-icon input { padding-right: 44px; }
        .icon-btn {
            position: absolute; right: 6px; top: 50%; transform: translateY(-50%);
            width: 34px; height: 34px; border: 0; border-radius: 8px; background: #eef4fe;
            color: #1e6fd9; font-size: 16px; line-height: 1; cursor: pointer;
        }
        .btn {
            display: block; width: 100%; padding: 13px; font-size: 16px; font-weight: 600;
            color: #fff; background: #1e6fd9; border: 0; border-radius: 10px; cursor: pointer;
        }
        .btn:disabled { background: #a0c4f4; }
        .btn-ghost { background: #fff; color: #1e6fd9; border: 1px solid #1e6fd9; }
        .btn-sm { padding: 9px; font-size: 14px; }
        .row { display: flex; gap: 10px; }
        .row > * { flex: 1; }
        .hint { font-size: 12px; color: #909399; margin-top: 6px; line-height: 1.6; }
        .hint-error { color: #e74c3c; }
        .badge { display: inline-block; padding: 3px 10px; border-radius: 999px; font-size: 12px;
                 background: #eef4fe; color: #1e6fd9; }
        .kv { display: flex; justify-content: space-between; padding: 7px 0; font-size: 14px; border-bottom: 1px dashed #ebeef5; }
        .kv:last-child { border-bottom: 0; }
        .kv span:first-child { color: #909399; }
        .kv span:last-child { color: #303133; text-align: right; max-width: 62%; word-break: break-all; }
        .sign-area { position: relative; border: 1px dashed #c0c4cc; border-radius: 10px; background: #fff; }
        .sign-area canvas { display: block; width: 100%; height: 170px; border-radius: 10px; touch-action: none; }
        .sign-ph { position: absolute; inset: 0; display: flex; align-items: center; justify-content: center;
                   color: #c0c4cc; font-size: 14px; pointer-events: none; }
        .sign-img { width: 100%; border: 1px solid #ebeef5; border-radius: 8px; background: #fff; }
        .hidden { display: none !important; }
        .toast {
            position: fixed; left: 50%; bottom: 60px; transform: translateX(-50%);
            max-width: 88%; padding: 10px 16px; border-radius: 10px; font-size: 14px; color: #fff;
            background: rgba(48, 49, 51, .92); z-index: 99; opacity: 0; transition: opacity .2s;
        }
        .toast.show { opacity: 1; }
        .picker { position: fixed; inset: 0; background: rgba(0, 0, 0, .45); z-index: 50; display: flex;
                  align-items: flex-end; }
        .picker-box { width: 100%; max-height: 70vh; overflow: auto; background: #fff;
                      border-radius: 14px 14px 0 0; padding: 8px 0 14px; }
        .picker-box h3 { font-size: 15px; margin: 8px 16px 6px; }
        .picker-item { padding: 13px 16px; border-bottom: 1px solid #f2f3f5; font-size: 14px; }
        .picker-item small { color: #909399; display: block; margin-top: 3px; }

        /* 全屏签名层：移动端小屏签名不便，点击后进入独立全屏横屏书写 */
        /* 全屏签名层：微信等内置浏览器无法锁定屏幕方向，改用 CSS 旋转整个签名台，
           横持手机时画板在上、操作按钮在底部，与纸面签名姿势一致 */
        .gf-sign-modal { position: fixed; inset: 0; z-index: 10000; background: #fff; overflow: hidden; }
        .gf-sign-modal.hidden { display: none !important; }
        .gf-sign-stage { position: absolute; top: 50%; left: 50%;
                         transform: translate(-50%, -50%) rotate(-90deg);
                         transform-origin: center center; background: #fff;
                         display: flex; flex-direction: column; overflow: hidden; }
        /* min-height: 0 必须保留：否则画布的固有像素高度会撑开容器，把按钮栏挤出可视区 */
        .gf-sign-canvas-wrap { flex: 1 1 auto; min-height: 0; position: relative; background: #fff; overflow: hidden; }
        .gf-sign-canvas-wrap canvas { display: block; width: 100%; height: 100%; touch-action: none; }
        .gf-sign-bar { flex: 0 0 60px; display: flex; align-items: center; gap: 10px;
                       height: 60px; padding: 0 14px;
                       background: #fff; border-top: 1px solid #ebeef5; }
        .gf-sign-bar .btn { flex: 1; }
        .gf-sign-tip { position: fixed; top: 10px; left: 50%; transform: translateX(-50%);
                       padding: 6px 14px; border-radius: 999px; background: rgba(48, 49, 51, .78);
                       color: #fff; font-size: 12px; z-index: 10002; pointer-events: none;
                       transition: opacity .35s; white-space: nowrap; }

        /* 签名触发区：保持宽大于高的矩形，与表单其他输入项协调 */
        .sign-trigger { border: 1px dashed #c0c4cc; border-radius: 10px; background: #fff;
                        min-height: 84px; display: flex; flex-direction: column; align-items: center;
                        justify-content: center; gap: 4px; color: #909399; font-size: 14px; }
        .sign-trigger-sub { font-size: 12px; color: #b1b3b8; }
    </style>
</head>
<body>
<div class="topbar">@yield('title', '资产申请')</div>
<div class="wrap">
    @yield('content')
</div>

<div class="toast" id="toast"></div>

<script>
window.GF = (function () {
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    const storeKey = 'arf_guest_form';

    function toast(message) {
        const el = document.getElementById('toast');
        el.textContent = message;
        el.classList.add('show');
        clearTimeout(el._timer);
        el._timer = setTimeout(function () { el.classList.remove('show'); }, 2600);
    }

    async function request(url, options) {
        const opts = Object.assign({ headers: {}, cache: 'no-store' }, options || {});
        opts.headers['X-CSRF-TOKEN'] = csrf;
        opts.headers['Accept'] = 'application/json';
        if (opts.body && typeof opts.body !== 'string') {
            opts.headers['Content-Type'] = 'application/json';
            opts.body = JSON.stringify(opts.body);
        }
        const res = await fetch(url, opts);
        let data = {};
        try { data = await res.json(); } catch (e) { data = {}; }
        // 后端表单验证失败时返回 HTTP 200 + {status:"error", messages:{...}}，
        // 单看 HTTP 状态码会误判为成功（表现为「提示成功但实际未落库」），
        // 这里统一按业务状态判定：status 为 error 一律视为失败。
        const ok = res.ok && !(data && data.status === 'error');
        return { ok: ok, status: res.status, data: data };
    }

    function get(url) {
        const glue = url.indexOf('?') === -1 ? '?' : '&';
        return request(url + glue + '_=' + Date.now(), { method: 'GET', cache: 'no-store' });
    }
    function post(url, body) { return request(url, { method: 'POST', body: body || {} }); }

    function errorMessage(result) {
        const d = result.data || {};
        if (typeof d.message === 'string' && d.message) { return d.message; }
        if (typeof d.messages === 'string' && d.messages) { return d.messages; }
        // 字段校验错误：messages / errors 是 {字段名: [错误1, 错误2]} 结构，全部拼出
        const bag = d.messages || d.errors;
        if (bag && typeof bag === 'object') {
            const all = [];
            Object.values(bag).forEach(function (v) {
                if (Array.isArray(v)) { all.push.apply(all, v); }
                else if (typeof v === 'string' && v) { all.push(v); }
            });
            if (all.length) { return all.join('；'); }
        }
        return '操作失败（' + result.status + '），请稍后重试。';
    }

    function save(payload) { localStorage.setItem(storeKey, JSON.stringify(payload)); }
    function load() {
        try { return JSON.parse(localStorage.getItem(storeKey) || 'null'); } catch (e) { return null; }
    }
    function clear() { localStorage.removeItem(storeKey); }

    const listKey = 'arf_guest_forms';

    function forms() {
        try { return JSON.parse(localStorage.getItem(listKey) || '[]'); } catch (e) { return []; }
    }

    function saveForm(entry) {
        const list = forms().filter(function (item) {
            return !(item.kind === entry.kind && String(item.form_id) === String(entry.form_id));
        });
        list.unshift(entry);
        localStorage.setItem(listKey, JSON.stringify(list.slice(0, 30)));
    }

    function formsOfKind(kind) {
        return forms().filter(function (item) { return item.kind === kind; });
    }

    function findForm(kind, formId) {
        return forms().filter(function (item) {
            return item.kind === kind && String(item.form_id) === String(formId);
        })[0] || null;
    }

    function SignaturePad(canvas) {
        const ctx = canvas.getContext('2d');
        let drawing = false;
        let dirty = false;

        function setup() {
            const ratio = window.devicePixelRatio || 1;
            const rect = canvas.getBoundingClientRect();
            canvas.width = Math.floor(rect.width * ratio);
            canvas.height = Math.floor(rect.height * ratio);
            ctx.scale(ratio, ratio);
            // 线宽按画布宽度比例设置，与扫码签字板(SignatureModal)保持笔画占比一致
            ctx.lineWidth = rect.width * 0.009;
            ctx.lineCap = 'round';
            ctx.lineJoin = 'round';
            ctx.strokeStyle = '#1f2d3d';
        }

        function pos(event) {
            const rect = canvas.getBoundingClientRect();
            return { x: event.clientX - rect.left, y: event.clientY - rect.top };
        }

        canvas.addEventListener('pointerdown', function (event) {
            drawing = true;
            dirty = true;
            canvas.setPointerCapture(event.pointerId);
            const p = pos(event);
            ctx.beginPath();
            ctx.moveTo(p.x, p.y);
        });
        canvas.addEventListener('pointermove', function (event) {
            if (!drawing) { return; }
            const p = pos(event);
            ctx.lineTo(p.x, p.y);
            ctx.stroke();
        });
        canvas.addEventListener('pointerup', function () { drawing = false; });
        canvas.addEventListener('pointercancel', function () { drawing = false; });

        setup();

        return {
            isEmpty: function () { return !dirty; },
            clear: function () { ctx.clearRect(0, 0, canvas.width, canvas.height); dirty = false; },
            dataUrl: function () { return dirty ? canvas.toDataURL('image/png') : ''; },
            resize: function () { setup(); }
        };
    }

    /**
     * 全屏横向签名板。
     *
     * 微信等内置浏览器会屏蔽屏幕方向锁定，故将画板用 CSS 旋转 90°：
     * 竖手持机时即为横向书写区，把手机横过来即可正常书写。
     * 保存动作由调用方注入，onSave 返回 true 时自动关闭。
     *
     * 选项：{hint?: string, onSave?: function(string): Promise<boolean>}
     */
    function SignatureModal(options) {
        const settings = options || {};
        let modal = null;
        let stage = null;
        let canvas = null;
        let ctx = null;
        let tipTimer = null;
        let drawing = false;
        let dirty = false;
        /** 旋转前画板的真实像素尺寸，用于把屏幕坐标换算为画板坐标。 */
        let padWidth = 0;
        let padHeight = 0;

        function build() {
            if (modal) { return modal; }

            modal = document.createElement('div');
            modal.className = 'gf-sign-modal hidden';
            modal.innerHTML =
                '<div class="gf-sign-stage">' +
                    '<div class="gf-sign-canvas-wrap"><canvas></canvas></div>' +
                    '<div class="gf-sign-bar">' +
                        '<button type="button" class="btn btn-ghost gf-sign-cancel">取消</button>' +
                        '<button type="button" class="btn btn-ghost gf-sign-clear">清除重写</button>' +
                        '<button type="button" class="btn gf-sign-save">保存签字</button>' +
                    '</div>' +
                '</div>' +
                '<div class="gf-sign-tip"></div>';

            document.body.appendChild(modal);

            stage = modal.querySelector('.gf-sign-stage');
            canvas = modal.querySelector('canvas');

            modal.querySelector('.gf-sign-cancel').addEventListener('click', close);
            modal.querySelector('.gf-sign-clear').addEventListener('click', clearPad);
            modal.querySelector('.gf-sign-save').addEventListener('click', submit);

            bindCanvas();

            window.addEventListener('resize', function () {
                if (modal.classList.contains('hidden')) { return; }
                // 尚未书写时按新视口重建，避免旋转方向下的尺寸错位
                if (!dirty) { setup(); }
            });

            return modal;
        }

        /**
         * 签名台整体旋转 -90°，画板本地宽度取视口高度，
         * 本地高度为视口宽度减去底部操作栏高度。
         */
        function setup() {
            const ratio = window.devicePixelRatio || 1;

            stage.style.width = window.innerHeight + 'px';
            stage.style.height = window.innerWidth + 'px';

            const wrap = modal.querySelector('.gf-sign-canvas-wrap');
            // 读取布局尺寸会强制重排，确保拿到旋转前的真实像素尺寸
            const cssWidth = wrap.offsetWidth;
            const cssHeight = wrap.offsetHeight;

            padWidth = cssWidth;
            padHeight = cssHeight;

            canvas.width = Math.floor(cssWidth * ratio);
            canvas.height = Math.floor(cssHeight * ratio);

            ctx = canvas.getContext('2d');
            ctx.setTransform(ratio, 0, 0, ratio, 0, 0);
            ctx.lineWidth = 3;
            ctx.lineCap = 'round';
            ctx.lineJoin = 'round';
            ctx.strokeStyle = '#1f2d3d';
            dirty = false;
        }

        /**
         * 屏幕坐标换算为旋转 -90° 后的画板坐标。
         *
         * 签名台旋转后正好覆盖视口且中心与屏幕中心重合，故可直接换算：
         * 横持手机时，屏幕纵向对应画板横向，屏幕横向对应画板纵向。
         */
        function localPoint(event) {
            return {
                x: padWidth - event.clientY,
                y: event.clientX
            };
        }

        function bindCanvas() {
            canvas.addEventListener('pointerdown', function (event) {
                if (!ctx) { return; }
                drawing = true;
                dirty = true;
                canvas.setPointerCapture(event.pointerId);
                const point = localPoint(event);
                ctx.beginPath();
                ctx.moveTo(point.x, point.y);
            });

            canvas.addEventListener('pointermove', function (event) {
                if (!drawing || !ctx) { return; }
                const point = localPoint(event);
                ctx.lineTo(point.x, point.y);
                ctx.stroke();
            });

            const stop = function () { drawing = false; };
            canvas.addEventListener('pointerup', stop);
            canvas.addEventListener('pointercancel', stop);
        }

        function clearPad() {
            if (!ctx) { return; }
            ctx.clearRect(0, 0, canvas.width, canvas.height);
            dirty = false;
        }

        function showTip() {
            const tip = modal.querySelector('.gf-sign-tip');
            tip.textContent = settings.hint || '横向书写，写好后点「保存签字」';
            tip.style.opacity = '1';

            clearTimeout(tipTimer);
            tipTimer = setTimeout(function () { tip.style.opacity = '0'; }, 3200);
        }

        function open() {
            build();
            modal.classList.remove('hidden');
            document.body.style.overflow = 'hidden';
            setup();
            showTip();

            // 部分内嵌浏览器首帧布局滞后，下一帧再校正一次尺寸
            requestAnimationFrame(function () {
                if (!dirty) { setup(); }
            });
        }

        function close() {
            if (!modal) { return; }
            modal.classList.add('hidden');
            document.body.style.overflow = '';
            dirty = false;
        }

        /**
         * 导出签名 PNG：
         * 1) 先裁剪到实际笔画的包围盒，去掉大量空白（签名笔画通常只占画布的三成）；
         * 2) 再缩放到最大 700×350；
         * PNG 对黑白线稿是无损压缩，裁剪后体积通常 5~15KB，字迹完全清晰，
         * 同时避免横屏高 dpr 画布产生数 MB base64 超过 post_max_size 导致 500。
         */
        function getScaledDataUrl(srcCanvas) {
            var MAX_WIDTH = 700;
            var MAX_HEIGHT = 350;
            var PADDING = 16; // 裁剪后四周留白（CSS 像素，会按比例放大到画布分辨率）

            var w = srcCanvas.width;
            var h = srcCanvas.height;
            var ctxSrc = srcCanvas.getContext('2d');

            // 1. 扫描笔画包围盒（按 alpha 判断，画布默认透明背景）
            var minX = w, minY = h, maxX = -1, maxY = -1;
            try {
                var imgData = ctxSrc.getImageData(0, 0, w, h).data;
                for (var y = 0; y < h; y++) {
                    for (var x = 0; x < w; x++) {
                        if (imgData[(y * w + x) * 4 + 3] > 10) {
                            if (x < minX) { minX = x; }
                            if (x > maxX) { maxX = x; }
                            if (y < minY) { minY = y; }
                            if (y > maxY) { maxY = y; }
                        }
                    }
                }
            } catch (e) {
                // 裁剪失败（如画布被污染）时退化为整体缩放，绝不返回原始大图
                maxX = -1;
            }

            var sx, sy, sw, sh;
            if (maxX < 0) {
                // 没找到笔画（理论上不会到这），退化为整体缩放
                sx = 0; sy = 0; sw = w; sh = h;
            } else {
                // 留白按画布分辨率等比放大，保证不同 dpr 下视觉留白一致
                var pad = Math.round(PADDING * Math.max(1, w / MAX_WIDTH));
                sx = Math.max(0, minX - pad);
                sy = Math.max(0, minY - pad);
                sw = Math.min(w - sx, maxX - minX + pad * 2);
                sh = Math.min(h - sy, maxY - minY + pad * 2);
            }

            // 2. 计算目标尺寸：宽/高均不超限，保持比例
            var tw = sw;
            var th = sh;
            if (tw > MAX_WIDTH) {
                th = Math.round(th * (MAX_WIDTH / tw));
                tw = MAX_WIDTH;
            }
            if (th > MAX_HEIGHT) {
                tw = Math.round(tw * (MAX_HEIGHT / th));
                th = MAX_HEIGHT;
            }
            tw = Math.max(1, tw);
            th = Math.max(1, th);

            var tmp = document.createElement('canvas');
            tmp.width = tw;
            tmp.height = th;
            var ctx2 = tmp.getContext('2d');
            ctx2.fillStyle = '#ffffff';
            ctx2.fillRect(0, 0, tw, th);
            ctx2.drawImage(srcCanvas, sx, sy, sw, sh, 0, 0, tw, th);

            return tmp.toDataURL('image/png');
        }

        function submit() {
            if (!dirty) {
                toast('请先手写签名');
                return;
            }

            const btn = modal.querySelector('.gf-sign-save');
            btn.disabled = true;
            btn.textContent = '提交中…';

            Promise.resolve(settings.onSave ? settings.onSave(getScaledDataUrl(canvas)) : true)
                .then(function (ok) {
                    btn.disabled = false;
                    btn.textContent = '保存签字';
                    if (ok) { close(); }
                })
                .catch(function () {
                    btn.disabled = false;
                    btn.textContent = '保存签字';
                });
        }

        return { open: open, close: close };
    }

    return {
        get: get,
        post: post,
        toast: toast,
        errorMessage: errorMessage,
        save: save,
        load: load,
        clear: clear,
        forms: forms,
        saveForm: saveForm,
        formsOfKind: formsOfKind,
        findForm: findForm,
        SignaturePad: SignaturePad,
        SignatureModal: SignatureModal
    };
})();
</script>
@stack('scripts')
</body>
</html>
