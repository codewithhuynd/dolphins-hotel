<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Xác nhận hoàn tiền</title>
</head>
<body style="margin:0; padding:0; background-color:#F9F7F2; font-family:Arial, Helvetica, sans-serif; color:#1C3557;">
    <table width="100%" cellpadding="0" cellspacing="0" style="background-color:#F9F7F2; padding:24px;">
        <tr>
            <td align="center">
                <table width="640" cellpadding="0" cellspacing="0" style="background:#ffffff; border-radius:16px; overflow:hidden; border:1px solid #E3E2DC;">
                    <tr style="background:#1C3557;">
                        <td style="padding:24px; color:#fff; font-size:20px; font-weight:700;">{{ $hotelName }}</td>
                    </tr>
                    <tr>
                        <td style="padding:24px;">
                            <p style="margin:0 0 8px; font-size:16px;">Xin chào <strong>{{ $guestName }}</strong>,</p>
                            <p style="margin:0 0 16px; line-height:1.6;">Hoàn tiền cho đơn đặt phòng của bạn đã được xác nhận thành công. Dưới đây là thông tin chi tiết:</p>
                            <table width="100%" cellpadding="10" cellspacing="0" style="border-collapse:collapse; background:#FBFAF6; border:1px solid #E3E2DC; border-radius:12px;">
                                <tr><td style="border-bottom:1px solid #E3E2DC; width:180px; color:#3F4651;">Khách hàng</td><td style="border-bottom:1px solid #E3E2DC; font-weight:700;">{{ $guestName }}</td></tr>
                                <tr><td style="border-bottom:1px solid #E3E2DC; color:#3F4651;">Mã booking</td><td style="border-bottom:1px solid #E3E2DC; font-weight:700;">{{ $bookingCode }}</td></tr>
                                <tr><td style="border-bottom:1px solid #E3E2DC; color:#3F4651;">Phòng</td><td style="border-bottom:1px solid #E3E2DC; font-weight:700;">{{ $roomName }}</td></tr>
                                <tr><td style="border-bottom:1px solid #E3E2DC; color:#3F4651;">Số tiền hoàn</td><td style="border-bottom:1px solid #E3E2DC; font-weight:700; color:#A3302A;">{{ $refundAmount }}</td></tr>
                                <tr><td style="border-bottom:1px solid #E3E2DC; color:#3F4651;">Phương thức</td><td style="border-bottom:1px solid #E3E2DC; font-weight:700;">{{ $methodLabel }}</td></tr>
                                @if($isBanking)
                                <tr><td style="border-bottom:1px solid #E3E2DC; color:#3F4651;">Ngân hàng</td><td style="border-bottom:1px solid #E3E2DC; font-weight:700;">{{ $bankName }}</td></tr>
                                <tr><td style="border-bottom:1px solid #E3E2DC; color:#3F4651;">Số tài khoản</td><td style="border-bottom:1px solid #E3E2DC; font-weight:700;">{{ $bankAccountNumber }}</td></tr>
                                <tr><td style="border-bottom:1px solid #E3E2DC; color:#3F4651;">Tên chủ tài khoản</td><td style="border-bottom:1px solid #E3E2DC; font-weight:700;">{{ $bankAccountName }}</td></tr>
                                @endif
                                <tr><td style="border-bottom:1px solid #E3E2DC; color:#3F4651;">Mã giao dịch hoàn tiền</td><td style="border-bottom:1px solid #E3E2DC; font-weight:700;">{{ $transactionCode }}</td></tr>
                                <tr><td style="color:#3F4651;">Thời gian xác nhận</td><td style="font-weight:700;">{{ $completedAt }}</td></tr>
                            </table>
                            @if($remainingRefund)
                                <p style="margin:16px 0 0; line-height:1.6;">Khoản còn lại <strong>{{ $remainingRefund }}</strong> sẽ được khách sạn hoàn trong lần tiếp theo.</p>
                            @endif
                            <p style="margin:16px 0 0; line-height:1.6; color:#3F4651;">Cảm ơn quý khách đã tin tưởng và đặt phòng tại {{ $hotelName }}.</p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
