<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <title>打印二维码 - {{ $token->typeLabel() }}</title>
    <style>
        html, body { margin: 0; padding: 0; }
        body { font-family: "Microsoft YaHei", "Segoe UI", Arial, sans-serif; }
        .print-card { width: 320px; margin: 24px auto 0; text-align: center; }
        .print-card .title { font-size: 26px; font-weight: bold; margin-bottom: 12px; }
        .print-card .qr { width: 320px; height: 320px; }
        .print-card .name { font-size: 14px; color: #333; margin-top: 10px; word-break: break-all; }
        .no-print { text-align: center; margin-top: 16px; }
        .no-print button { padding: 6px 16px; cursor: pointer; }
        @media print {
            .no-print { display: none !important; }
            body { margin: 0; }
        }
    </style>
</head>
<body>
    <div class="print-card">
        <div class="title">{{ $token->typeLabel() }}</div>
        <div class="qr">{!! $svg !!}</div>
        @if (filled($token->batch_name))
            <div class="name">{{ $token->batch_name }}</div>
        @endif
    </div>
    <div class="no-print">
        <button type="button" onclick="window.print()">打印</button>
        <button type="button" onclick="window.close()">关闭</button>
    </div>
    <script>
        // 页面加载后自动唤起浏览器本地打印机；SVG 渲染完成再弹打印对话框，避免空白
        window.addEventListener('load', function () {
            setTimeout(function () { window.print(); }, 300);
        });
    </script>
</body>
</html>
