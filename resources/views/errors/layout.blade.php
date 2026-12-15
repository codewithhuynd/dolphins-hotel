<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('code') | Dolphins Hotel</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center;
               background: #F9F7F2; color: #23272E; font-family: "Be Vietnam Pro", "Segoe UI", Roboto, Arial, sans-serif; padding: 24px; }
        .card { max-width: 520px; width: 100%; text-align: center; background: #FFFFFF;
                border: 1px solid #E3E2DC; border-radius: 16px; padding: 40px 32px; box-shadow: 0 12px 32px rgba(28, 53, 87, 0.08); }
        .brand { color: #856830; letter-spacing: .25em; font-size: 13px; font-weight: 600; }
        .code { font-family: Lora, 'Times New Roman', serif; font-size: 64px; font-weight: 600; color: #1C3557; margin: 16px 0 4px; }
        h1 { font-family: Lora, 'Times New Roman', serif; font-size: 24px; font-weight: 600; margin: 0 0 12px; color: #1C3557; }
        p { color: #5A626E; line-height: 1.6; margin: 0 0 28px; }
        .actions { display: flex; gap: 12px; justify-content: center; flex-wrap: wrap; }
        a { text-decoration: none; padding: 11px 20px; border-radius: 10px; font-size: 14px; font-weight: 600; }
        .primary { background: #1C3557; color: #FFFFFF; }
        .primary:hover { background: #142844; }
        .secondary { border: 1px solid #CFCDC4; color: #1C3557; background: #FFFFFF; }
        .secondary:hover { background: #EEF1EC; }
    </style>
</head>
<body>
    <div class="card">
        <div class="brand">DOLPHINS HOTEL</div>
        <div class="code">@yield('code')</div>
        <h1>@yield('title')</h1>
        <p>@yield('message')</p>
        <div class="actions">
            @yield('actions')
            <a href="{{ url('/') }}" class="secondary">Về trang chủ</a>
        </div>
    </div>
</body>
</html>
