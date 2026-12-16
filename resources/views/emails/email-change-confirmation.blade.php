<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Xác nhận đổi email</title>
</head>
<body style="margin:0; padding:0; background:#1C3557; font-family:Arial, sans-serif; color:#E3E2DC;">
    <div style="max-width:640px; margin:0 auto; background:linear-gradient(135deg,#1C3557,#23272E); border-radius:24px; overflow:hidden; border:1px solid rgba(148,163,184,0.18);">
        <div style="padding:28px 28px 8px; text-align:center;">
            <div style="display:inline-block; padding:10px 14px; border-radius:999px; background:rgba(59,130,246,0.12); color:#C9D5E4; font-size:12px; text-transform:uppercase; letter-spacing:2px;">{{ config('app.name') }}</div>
            <h2 style="margin:16px 0 8px; font-size:26px; color:#fff;">Xác nhận đổi email</h2>
            <p style="margin:0; color:#CFCDC4; line-height:1.6;">
                Tài khoản <strong>{{ $user->full_name }}</strong> yêu cầu đổi email đăng nhập
                từ <strong>{{ $user->email }}</strong> sang <strong>{{ $user->pending_email }}</strong>.
            </p>
        </div>

        <div style="padding:0 28px 28px;">
            <p style="margin:16px 0 12px; color:#E3E2DC; line-height:1.7;">
                Bấm nút bên dưới để xác nhận. Link có hiệu lực trong <strong>{{ $expireMinutes }} phút</strong>.
                Trước khi xác nhận, bạn vẫn đăng nhập bằng email cũ.
            </p>

            <div style="text-align:center; margin:18px 0 16px;">
                <a href="{{ $confirmUrl }}" style="display:inline-block; background:linear-gradient(135deg,#1C3557,#142844); color:#fff; text-decoration:none; padding:14px 22px; border-radius:14px; font-weight:700;">Xác nhận email mới</a>
            </div>

            <p style="margin:0; color:#F0C9C5; font-size:13px;">Nếu bạn không yêu cầu thay đổi này, hãy bỏ qua email; email tài khoản sẽ không đổi.</p>
        </div>
    </div>
</body>
</html>
