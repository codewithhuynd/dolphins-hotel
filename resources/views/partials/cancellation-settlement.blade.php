@php
    $money = fn ($value) => number_format((float) $value, 0, ',', '.').' VND';
    $freeDays = (int) config('hotel.free_cancellation_days', 3);
@endphp

<div style="border:1px solid #E3E2DC; border-radius:12px; padding:12px 14px; margin:12px 0; background:#FBFAF6; color:#2C3139; font-size:14px; line-height:1.6;">
    <div style="font-weight:600; margin-bottom:4px;">Thông tin thanh toán khi hủy</div>
    <div>Trạng thái thanh toán: <strong>{{ $booking->paymentStatusLabel() }}</strong></div>
    <div>Đã thanh toán / đã chuyển: <strong>{{ $money($settlement['transferred']) }}</strong></div>

    @if($settlement['forfeited'] > 0)
        <div style="color:#A3302A;">
            Không được hoàn (tiền cọc, hủy trong vòng {{ $freeDays }} ngày trước ngày nhận phòng):
            <strong>{{ $money($settlement['forfeited']) }}</strong>
        </div>
    @endif

    <div style="color:#1F6B3A;">Số tiền được hoàn: <strong>{{ $money($settlement['refund']) }}</strong></div>

    <div style="color:#5A626E; font-size:13px; margin-top:4px;">
        @if($byHotel)
            Khách sạn chủ động hủy nên khách được hoàn toàn bộ số tiền đã thanh toán.
        @elseif($settlement['transferred'] <= 0)
            Bạn chưa thanh toán khoản nào nên không phát sinh hoàn tiền.
        @elseif($settlement['late'])
            Theo chính sách, hủy trong vòng {{ $freeDays }} ngày trước ngày nhận phòng sẽ không được hoàn tiền cọc.
        @else
            Bạn hủy trước ngày nhận phòng từ {{ $freeDays }} ngày trở lên nên được hoàn toàn bộ.
        @endif
    </div>
</div>
