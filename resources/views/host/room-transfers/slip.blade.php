<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Phiếu đổi phòng {{ $booking->booking_code }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; background: #F3F1EA; font-family: 'Be Vietnam Pro', 'Segoe UI', Arial, sans-serif; color: #1C3557; font-size: 14px; }
        .page { max-width: 760px; margin: 24px auto; background: #fff; padding: 36px 40px; border-radius: 12px; }
        .toolbar { max-width: 760px; margin: 24px auto 0; display: flex; gap: 10px; justify-content: flex-end; }
        .toolbar a, .toolbar button { border: 0; border-radius: 8px; padding: 9px 16px; font-weight: 600; cursor: pointer; text-decoration: none; font-size: 14px; }
        .btn-print { background: #1C3557; color: #fff; }
        .btn-back { background: #E3E2DC; color: #1C3557; }
        h1 { margin: 0 0 4px; font-size: 22px; }
        header { border-bottom: 2px solid #1C3557; padding-bottom: 12px; margin-bottom: 16px; }
        .muted { color: #5A626E; }
        .row { display: flex; justify-content: space-between; padding: 7px 0; border-bottom: 1px solid #E3E2DC; gap: 16px; }
        .row span { color: #5A626E; }
        .signatures { display: grid; grid-template-columns: 1fr 1fr; margin-top: 40px; text-align: center; }
        .signatures div { min-height: 90px; }
        @media print { body { background: #fff; } .toolbar { display: none; } .page { margin: 0; padding: 0; max-width: none; } }
    </style>
</head>
<body>
@php
    $money = fn ($value) => number_format((float) $value, 0, ',', '.');
    $difference = (float) $assignment->price_difference;
@endphp

<div class="toolbar">
    <a href="{{ route('host.bookings.show', $booking) }}" class="btn-back">← Quay lại</a>
    <button type="button" class="btn-print" onclick="window.print()">In phiếu</button>
</div>

<div class="page">
    <header>
        <h1>PHIẾU ĐỔI PHÒNG</h1>
        <div class="muted">{{ \App\Models\HotelSetting::current()->displayName() }} · Mã đặt phòng {{ $booking->booking_code }}</div>
    </header>

    <div class="row"><span>Khách</span><strong>{{ $booking->customerName() }} · {{ $booking->contact_phone }}</strong></div>
    <div class="row"><span>Thời gian lưu trú</span><strong>{{ $booking->check_in_date->format('d/m/Y') }} - {{ $booking->check_out_date->format('d/m/Y') }}</strong></div>
    <div class="row"><span>Phòng cũ</span><strong>{{ $assignment->fromRoom ? $assignment->fromRoom->room_code.' · '.$assignment->fromRoom->room_name : '—' }}</strong></div>
    <div class="row"><span>Phòng mới</span><strong>{{ $assignment->room?->room_code }} · {{ $assignment->room?->room_name }} (tầng {{ $assignment->room?->floor }})</strong></div>
    <div class="row"><span>Thời điểm đổi</span><strong>{{ $assignment->assigned_at->format('H:i d/m/Y') }}</strong></div>
    <div class="row"><span>Nguyên nhân</span><strong>{{ $assignment->causeLabel() ?? '—' }}</strong></div>
    <div class="row"><span>Lý do</span><strong>{{ $assignment->reason }}</strong></div>
    <div class="row"><span>Chênh lệch tiền phòng</span><strong>{{ $difference == 0 ? '0' : ($difference > 0 ? '+' : '−').$money(abs($difference)) }} VND</strong></div>
    <div class="row"><span>Tổng tiền phòng sau đổi</span><strong>{{ $money($booking->total_price) }} VND</strong></div>
    <div class="row"><span>Nhân viên thực hiện</span><strong>{{ $assignment->assignedBy?->full_name ?? '—' }}</strong></div>

    <div class="signatures">
        <div><strong>Khách hàng</strong><div class="muted">(Ký, ghi rõ họ tên)</div></div>
        <div><strong>Lễ tân</strong><div class="muted">(Ký, ghi rõ họ tên)</div></div>
    </div>
</div>
</body>
</html>
