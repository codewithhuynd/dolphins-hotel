<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Phiếu thanh toán {{ $booking->booking_code }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;600;700&family=Lora:wght@600&display=swap">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; background: #F3F1EA; font-family: 'Be Vietnam Pro', 'Segoe UI', Arial, sans-serif; color: #1C3557; font-size: 14px; }
        .page { max-width: 820px; margin: 24px auto; background: #fff; padding: 36px 40px; border-radius: 12px; box-shadow: 0 10px 30px rgba(28, 53, 87, 0.08); }
        .toolbar { max-width: 820px; margin: 24px auto 0; display: flex; gap: 10px; justify-content: flex-end; padding: 0 4px; }
        .toolbar a, .toolbar button { border: 0; border-radius: 8px; padding: 9px 16px; font-weight: 600; cursor: pointer; text-decoration: none; font-size: 14px; }
        .btn-print { background: #1C3557; color: #fff; }
        .btn-back { background: #E3E2DC; color: #1C3557; }
        header { display: flex; justify-content: space-between; gap: 24px; border-bottom: 2px solid #1C3557; padding-bottom: 16px; }
        h1 { margin: 0 0 4px; font-family: Lora, 'Times New Roman', serif; font-size: 24px; letter-spacing: .02em; }
        .muted { color: #5A626E; }
        .badge { display: inline-block; padding: 3px 10px; border-radius: 999px; font-size: 12px; font-weight: 700; }
        .badge-draft { background: #FBF0D9; color: #7A5A12; }
        .badge-final { background: #E3F1E7; color: #1F6B3A; }
        .grid { display: grid; grid-template-columns: 1fr 1fr; gap: 6px 32px; margin: 18px 0; }
        .grid div span { color: #5A626E; display: inline-block; min-width: 120px; }
        table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        th, td { padding: 8px 6px; border-bottom: 1px solid #E3E2DC; text-align: left; vertical-align: top; }
        th { background: #FBFAF6; font-size: 12px; text-transform: uppercase; letter-spacing: .04em; color: #3F4651; }
        .num { text-align: right; white-space: nowrap; }
        h2 { font-size: 15px; margin: 24px 0 4px; }
        .totals { margin-left: auto; width: 340px; margin-top: 12px; }
        .totals div { display: flex; justify-content: space-between; padding: 5px 0; }
        .totals .grand { border-top: 2px solid #1C3557; font-weight: 800; font-size: 16px; margin-top: 4px; padding-top: 8px; }
        .owe { color: #8A2722; font-weight: 800; }
        .footer { margin-top: 28px; font-size: 12px; color: #5A626E; border-top: 1px dashed #CFCDC4; padding-top: 10px; }
        @media (max-width: 640px) { .page { padding: 20px; margin: 12px; } header, .grid { display: block; } .totals { width: 100%; } table { display: block; overflow-x: auto; } .toolbar { margin: 12px 12px 0; } }
        @media print {
            body { background: #fff; }
            .toolbar { display: none; }
            .page { box-shadow: none; margin: 0; max-width: none; border-radius: 0; padding: 0; }
        }
    </style>
</head>
<body>
@php
    $money = fn ($value) => number_format((float) $value, 0, ',', '.');
@endphp

<div class="toolbar">
    <a href="{{ $backUrl }}" class="btn-back">← Quay lại</a>
    <button type="button" class="btn-print" onclick="window.print()">In phiếu thanh toán</button>
</div>

<div class="page">
    <header>
        <div>
            <h1>{{ $setting->displayName() }}</h1>
            <div class="muted">{{ $setting->hotel_address ?: $setting->address }}</div>
            <div class="muted">
                @if($setting->hotline) Hotline: {{ $setting->hotline }} @endif
                @if($setting->email) · {{ $setting->email }} @endif
            </div>
        </div>
        <div style="text-align:right;">
            <h1>PHIẾU THANH TOÁN</h1>
            <div class="muted" style="font-weight:700;">Không phải hóa đơn GTGT</div>
            <div>Số: <strong>PTT-{{ substr($booking->booking_code, 3) }}</strong></div>
            <div class="muted">Ngày lập: {{ ($booking->checked_out_at ?? now())->format('d/m/Y H:i') }}</div>
            <span class="badge {{ $isDraft ? 'badge-draft' : 'badge-final' }}">{{ $isDraft ? 'TẠM TÍNH - khách đang lưu trú' : 'Đã trả phòng' }}</span>
        </div>
    </header>

    <div class="grid">
        <div><span>Khách hàng:</span> <strong>{{ $booking->customerName() }}</strong></div>
        <div><span>Mã đặt phòng:</span> <strong>{{ $booking->booking_code }}</strong></div>
        <div><span>Điện thoại:</span> {{ $booking->contact_phone }}</div>
        <div><span>Phòng:</span> {{ $booking->room ? $booking->room->room_code.' - '.$booking->room->room_name : $booking->roomTypeLabel() }}</div>
        <div><span>Nhận phòng:</span> {{ $booking->check_in_date->format('d/m/Y') }}</div>
        <div>
            <span>Trả phòng:</span> {{ $booking->check_out_date->format('d/m/Y') }}
            @if($booking->leftEarly())
                <span class="muted" style="min-width:0;">(đặt đến {{ $booking->original_check_out_date->format('d/m/Y') }}, trả sớm)</span>
            @endif
        </div>
        <div><span>Số khách:</span> {{ $booking->guest_count }}</div>
        @if($booking->checkedOutBy)
            <div><span>Nhân viên trả phòng:</span> {{ $booking->checkedOutBy->full_name }}</div>
        @endif
    </div>

    <h2>Chi tiết chi phí</h2>
    <table>
        <thead>
            <tr><th>#</th><th>Nội dung</th><th class="num">Số lượng</th><th class="num">Đơn giá</th><th class="num">Thành tiền</th></tr>
        </thead>
        <tbody>
            <tr>
                <td>1</td>
                <td>Tiền phòng (giá lúc đặt)@if($booking->leftEarly())<div class="muted">Trả phòng sớm ngày {{ $booking->check_out_date->format('d/m/Y') }} (đặt đến {{ $booking->original_check_out_date->format('d/m/Y') }}): không giảm tiền phòng, tính theo số đêm đã đặt (QĐ14).</div>@endif</td>
                <td class="num">{{ $booking->nights() }} đêm</td>
                <td class="num">{{ $money($booking->room_price) }}</td>
                <td class="num">{{ $money($booking->total_price) }}</td>
            </tr>
            @foreach($booking->charges as $charge)
                <tr>
                    <td>{{ $loop->iteration + 1 }}</td>
                    <td>{{ $charge->description }}@if($charge->note)<div class="muted">{{ $charge->note }}</div>@endif</td>
                    <td class="num">{{ $charge->quantity }}</td>
                    <td class="num">{{ $money($charge->unit_price) }}</td>
                    <td class="num">{{ $money($charge->amount) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="totals">
        <div><span>Tiền phòng</span><span>{{ $money($booking->total_price) }}</span></div>
        <div><span>Dịch vụ phát sinh</span><span>{{ $money($booking->extra_charges_total) }}</span></div>
        <div class="grand"><span>Tổng cộng</span><span>{{ $money($booking->grandTotal()) }} VND</span></div>
        <div><span>Đã thanh toán</span><span>{{ $money($paid) }}</span></div>
        <div><span>Còn phải trả</span><span class="{{ $remaining > 0 ? 'owe' : '' }}">{{ $money($remaining) }} VND</span></div>
    </div>

    <h2>Lịch sử thanh toán</h2>
    <table>
        <thead><tr><th>Mã giao dịch</th><th>Thời gian</th><th>Phương thức</th><th>Trạng thái</th><th class="num">Số tiền</th></tr></thead>
        <tbody>
            @forelse($booking->transactions as $transaction)
                <tr>
                    <td>{{ $transaction->transaction_code }}</td>
                    <td>{{ $transaction->recorded_at?->format('d/m/Y H:i') }}</td>
                    <td>{{ $transaction->methodLabel() }}</td>
                    <td>{{ $transaction->statusLabel() }}</td>
                    <td class="num">{{ $money($transaction->amount) }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="muted">Chưa có lần thanh toán nào.</td></tr>
            @endforelse
        </tbody>
    </table>

    <p class="footer">
        Phiếu thanh toán nội bộ của khách sạn — không phải hóa đơn GTGT (VAT).
        Giờ nhận phòng từ {{ $setting->checkInTimeLabel() }}, trả phòng trước {{ $setting->checkOutTimeLabel() }}.
        Cảm ơn quý khách đã lưu trú tại {{ $setting->displayName() }}.
    </p>
</div>
</body>
</html>
