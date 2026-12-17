<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no">
    <meta name="robots" content="noindex, nofollow">
    <title>通道不可用</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center;
               font-family: -apple-system, BlinkMacSystemFont, "PingFang SC", "Microsoft YaHei", sans-serif;
               background: #f5f6f8; color: #303133; padding: 24px; }
        .card { width: 100%; max-width: 420px; background: #fff; border-radius: 12px; padding: 28px 24px;
                box-shadow: 0 6px 24px rgba(0, 0, 0, .08); text-align: center; }
        .icon { width: 56px; height: 56px; margin: 0 auto 16px; border-radius: 50%; background: #fdecea;
                color: #e74c3c; font-size: 30px; line-height: 56px; }
        h1 { font-size: 18px; margin: 0 0 12px; }
        p { font-size: 14px; line-height: 1.7; color: #606266; margin: 0; }
    </style>
</head>
<body>
<div class="card">
    <div class="icon">!</div>
    <h1>通道不可用</h1>
    <p>{{ $reason }}</p>
</div>
</body>
</html>
