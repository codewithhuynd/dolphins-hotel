<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lời mời tham gia hệ thống</title>
</head>
<body style="margin:0; padding:0; background:#1C3557; font-family:Arial, sans-serif; color:#E3E2DC;">
    <div style="max-width:640px; margin:0 auto; background:linear-gradient(135deg,#1C3557,#23272E); border-radius:24px; overflow:hidden; border:1px solid rgba(148,163,184,0.18);">
        <div style="padding:28px 28px 8px; text-align:center;">
            <div style="display:inline-block; padding:10px 14px; border-radius:999px; background:rgba(197,168,128,0.15); color:#EBDCBC; font-size:12px; text-transform:uppercase; letter-spacing:2px;">{{ config('app.name') }}</div>
            <h2 style="margin:16px 0 8px; font-size:26px; color:#fff;">Chào {{ $user->full_name }},</h2>
            <p style="margin:0; color:#CFCDC4; line-height:1.6;">
                Bạn được mời làm <strong>{{ $roleLabel }}</strong> trên hệ thống quản lý khách sạn
                với email <strong>{{ $user->email }}</strong>.
            </p>
        </div>

        <div style="padding:0 28px 28px;">
            <p style="margin:16px 0 12px; color:#E3E2DC; line-height:1.7;">
                Bấm nút bên dưới để <strong>tự đặt mật khẩu</strong> và kích hoạt tài khoản.
                Link có hiệu lực đến <strong>{{ $expiresAt }}</strong>.
            </p>

            <div style="text-align:center; margin:18px 0 16px;">
                <a href="{{ $acceptUrl }}" style="display:inline-block; background:#856830; color:#111318; text-decoration:none; padding:14px 22px; border-radius:14px; font-weight:700;">Kích hoạt tài khoản</a>
            </div>

            <p style="margin:0; color:#5A626E; font-size:13px; line-height:1.6;">
                Link hết hạn? Hãy liên hệ chủ khách sạn để được gửi lại lời mời.<br>
                Nếu bạn không liên quan tới khách sạn này, hãy bỏ qua email.
            </p>
        </div>
    </div>
</body>
</html>
