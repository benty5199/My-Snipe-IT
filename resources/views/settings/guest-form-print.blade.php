<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <title>打印二维码 - {{ $token->typeLabel() }}</title>
    <style>
        :root {
            --accent: #15803d;
            --accent-soft: #bbf7d0;
            --ink: #0f172a;
            --ink-2: #334155;
            --muted: #64748b;
            --faint: #94a3b8;
            --line: #e2e8f0;
            --panel: #f6f7f9;
        }

        * { box-sizing: border-box; }
        html, body { margin: 0; padding: 0; }
        body {
            font-family: "PingFang SC", "Microsoft YaHei", "Hiragino Sans GB", "Segoe UI", sans-serif;
            background: #e5e7eb;
            color: var(--ink);
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        /* ---------- A4 横向纸张 ---------- */
        .sheet {
            position: relative;
            width: 297mm;
            height: 210mm;
            margin: 16px auto;
            background: #fff;
            display: flex;
            overflow: hidden;
            box-shadow: 0 12px 40px rgba(15, 23, 42, .18);
        }
        /* 左侧装订感的绿色书脊 */
        .sheet::before {
            content: "";
            position: absolute;
            left: 0; top: 0; bottom: 0;
            width: 5mm;
            background: var(--accent);
            z-index: 2;
        }

        .pane {
            height: 100%;
            width: 50%;
            padding: 18mm 16mm 16mm 20mm;
        }

        /* ---------- 左半：二维码区 ---------- */
        .qr-pane {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: flex-start;
            background: #fff;
        }
        /* 左侧顶部与右侧流程头等高对齐：给左侧内容一个与右侧标题一致的顶部起点 */
        .qr-pane .brand { margin-top: 2px; }
        .brand {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 8px;
        }
        .brand .dot {
            width: 9px; height: 9px; border-radius: 50%;
            background: var(--accent);
            box-shadow: 0 0 0 3px var(--accent-soft);
        }
        .brand .name {
            font-size: 11px;
            letter-spacing: 2px;
            color: var(--muted);
            font-weight: 600;
        }
        .title {
            font-size: 32px;
            font-weight: 800;
            letter-spacing: 3px;
            color: var(--ink);
            margin: 4px 0 18px;
        }
        .qr-card {
            background: #fff;
            border: 1px solid var(--line);
            border-radius: 14px;
            padding: 16px;
            box-shadow: 0 10px 28px rgba(15, 23, 42, .10);
        }
        .qr-card .qr { width: 230px; height: 230px; }
        .qr-card .qr svg { width: 100%; height: 100%; display: block; }
        .qr-card .scan-hint {
            margin-top: 10px;
            text-align: center;
            font-size: 11px;
            letter-spacing: 1px;
            color: var(--muted);
        }
        .meta {
            margin-top: 16px;
            text-align: center;
            max-width: 270px;
        }
        .meta .batch {
            font-size: 13px;
            font-weight: 700;
            color: var(--ink-2);
        }
        /* 访问地址与有效期不在打印页展示，仅后台设置页可见 */
        .meta .url,
        .meta .valid { display: none; }

        /* ---------- 右半：流程图区 ---------- */
        .flow-pane {
            background: var(--panel);
            border-left: 1px solid var(--line);
            display: flex;
            flex-direction: column;
        }
        .flow-header { margin-bottom: 16px; }
        .flow-header .eyebrow {
            font-size: 11px;
            letter-spacing: 3px;
            color: var(--accent);
            font-weight: 700;
        }
        .flow-header h2 {
            font-size: 22px;
            font-weight: 800;
            color: var(--ink);
            margin: 5px 0 9px;
            letter-spacing: 1px;
        }
        .flow-header .bar {
            width: 42px; height: 3px;
            background: var(--accent);
            border-radius: 2px;
        }
        .flow-header .sub {
            font-size: 11.5px;
            color: var(--muted);
            margin-top: 9px;
        }

        .timeline { position: relative; margin-top: 4px; }
        /* 连接各步骤的竖线 */
        .timeline::before {
            content: "";
            position: absolute;
            left: 19px;
            top: 18px;
            bottom: 18px;
            width: 2px;
            background: var(--accent-soft);
        }
        .step {
            position: relative;
            z-index: 1;
            display: flex;
            gap: 13px;
            padding-bottom: 9px;
        }
        .step:last-child { padding-bottom: 0; }
        .step__badge {
            flex: 0 0 40px;
            height: 40px;
            border-radius: 50%;
            background: #fff;
            border: 2px solid var(--accent);
            color: var(--accent);
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 800;
            font-size: 16px;
        }
        .step:last-child .step__badge {
            background: var(--accent);
            color: #fff;
            border-color: var(--accent);
        }
        .step__body { padding-top: 6px; flex: 1; }
        .step__title {
            font-size: 14px;
            font-weight: 700;
            color: var(--ink);
            margin-bottom: 2px;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .step__title .done-tag {
            font-size: 10px;
            font-weight: 700;
            color: #fff;
            background: var(--accent);
            padding: 2px 8px;
            border-radius: 999px;
            letter-spacing: 1px;
        }
        .step__desc {
            font-size: 12px;
            color: var(--ink-2);
            line-height: 1.6;
        }

        .flow-footer {
            margin-top: auto;
            padding-top: 12px;
            border-top: 1px dashed var(--line);
            font-size: 11px;
            color: var(--muted);
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .flow-footer .ic {
            flex: 0 0 auto;
            width: 18px; height: 18px;
            border-radius: 50%;
            background: var(--accent);
            color: #fff;
            font-size: 11px;
            font-weight: 800;
            display: flex; align-items: center; justify-content: center;
        }

        /* ---------- 屏幕上的操作条（不打印） ---------- */
        .no-print {
            text-align: center;
            margin: 14px 0 30px;
        }
        .no-print button {
            padding: 7px 20px;
            margin: 0 6px;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            font-size: 13px;
            font-weight: 600;
        }
        .no-print .btn-print { background: var(--accent); color: #fff; }
        .no-print .btn-print:hover { background: #166534; }
        .no-print .btn-close { background: #e2e8f0; color: var(--ink-2); }

        @media print {
            body { background: #fff; }
            .sheet {
                margin: 0;
                box-shadow: none;
                width: 297mm;
                height: 210mm;
            }
            .no-print { display: none !important; }
        }
        @page {
            size: A4 landscape;
            margin: 0;
        }
    </style>
</head>
<body>
    <div class="sheet">
        {{-- 左半：二维码 --}}
        <div class="pane qr-pane">
            <div class="brand">
                <span class="dot"></span>
                <span class="name">ASSET MANAGEMENT</span>
            </div>
            <div class="title">{{ $token->typeLabel() }}</div>

            <div class="qr-card">
                <div class="qr">{!! $svg !!}</div>
                <div class="scan-hint">微 信 / 浏 览 器 扫 码 办 理</div>
            </div>

            <div class="meta">
                @if (filled($token->batch_name))
                    <div class="batch">{{ $token->batch_name }}</div>
                @endif
                <div class="url">{{ $formUrl ?? '' }}</div>
                @if ($token->expires_at)
                    <div class="valid">有效期至 {{ $token->expires_at->format('Y-m-d') }}</div>
                @endif
            </div>
        </div>

        {{-- 右半：使用流程 --}}
        <div class="pane flow-pane">
            <div class="flow-header">
                <div class="eyebrow">HOW TO USE</div>
                <h2>使用流程</h2>
                <div class="bar"></div>
                <div class="sub">扫码即可在线办理，全程无需注册账号</div>
            </div>

            @php($steps = $token->flowSteps())
            @if (! empty($steps))
                <div class="timeline">
                    @foreach ($steps as $i => $step)
                        <div class="step">
                            <div class="step__badge">{{ $i + 1 }}</div>
                            <div class="step__body">
                                <div class="step__title">
                                    {{ $step['title'] }}
                                    @if ($loop->last)
                                        <span class="done-tag">完成</span>
                                    @endif
                                </div>
                                <div class="step__desc">{{ $step['desc'] }}</div>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif

            <div class="flow-footer">
                <span class="ic">i</span>
                <span>如二维码失效或办理过程中遇到问题，请联系资产管理员。</span>
            </div>
        </div>
    </div>

    <div class="no-print">
        <button type="button" class="btn-print" onclick="window.print()">打印</button>
        <button type="button" class="btn-close" onclick="window.close()">关闭</button>
    </div>

    <script>
        // 页面加载后自动唤起浏览器本地打印机；SVG 渲染完成再弹打印对话框，避免空白
        window.addEventListener('load', function () {
            setTimeout(function () { window.print(); }, 300);
        });
    </script>
</body>
</html>
