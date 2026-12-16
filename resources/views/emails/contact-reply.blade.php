<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Phản hồi từ khách sạn</title>
</head>
<body style="font-family: Arial, sans-serif; background: #FBFAF6; color: #1C3557; margin: 0; padding: 24px;">
    <div style="max-width: 640px; margin: 0 auto; background: #ffffff; border-radius: 12px; overflow: hidden; border: 1px solid #E3E2DC;">
        <div style="background: linear-gradient(135deg, #1C3557, #23272E); color: #ffffff; padding: 20px 24px;">
            <h2 style="margin: 0; font-size: 22px;">Phản hồi từ {{ $hotelName }}</h2>
            <p style="margin: 6px 0 0; color: #CFCDC4; font-size: 14px;">Xin chào {{ $guestName }},</p>
        </div>

        <div style="padding: 24px; line-height: 1.6; font-size: 15px; color: #2C3139;">
            <p style="margin-top: 0;">{{ $replyMessage }}</p>

            @if(!empty($originalMessage))
                <div style="margin-top: 18px; background: #FBFAF6; border: 1px solid #E3E2DC; border-radius: 10px; padding: 14px; font-size: 14px; color: #3F4651;">
                    <strong>Tin nhắn ban đầu của bạn:</strong><br>
                    {{ $originalMessage }}
                </div>
            @endif

            <p style="margin-bottom: 0; margin-top: 18px; color: #3F4651;">Trân trọng,<br>{{ $hotelName }}</p>
        </div>
    </div>
</body>
</html>
