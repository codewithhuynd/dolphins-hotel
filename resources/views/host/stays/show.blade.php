@extends('host.layouts.app')

@section('title', 'Lưu trú '.$booking->booking_code)

@section('content')
@include('host.partials.staff-page-styles')

<div class="staff-page">
    <h1>Thông tin lưu trú · {{ $booking->booking_code }}</h1>
    <p class="subtitle">
        <a href="{{ route('host.stays.index') }}" style="color:#1C3557;">← Khách đang lưu trú</a>
        · <a href="{{ route('host.bookings.show', $booking) }}" style="color:#1C3557;">Chi tiết đặt phòng</a>
    </p>

    @if (session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if (session('error'))
        <div class="alert alert-error">{{ session('error') }}</div>
    @endif
    @if (session('warning'))
        <div class="alert alert-warning">{{ session('warning') }}</div>
    @endif
    @if (session('transfer_slip'))
        <div class="alert alert-info"><a href="{{ session('transfer_slip') }}" target="_blank" style="color:#1C3557;font-weight:700;"><i class="fa-solid fa-print"></i> In phiếu đổi phòng</a></div>
    @endif

    <div class="card">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;">
            <h2 style="margin:0;">Đặt phòng &amp; phòng đang ở</h2>
            @if ($booking->status === 'checked_in')
                <a href="{{ route('host.stays.transfer', $booking) }}" class="btn btn-primary"><i class="fa-solid fa-right-left"></i> Đổi phòng</a>
            @endif
        </div>
        <div class="summary-row"><span>Mã đặt phòng</span><strong>{{ $booking->booking_code }}</strong></div>
        <div class="summary-row"><span>Người đặt</span><strong>{{ $booking->customerName() }} · {{ $booking->contact_phone }}</strong></div>
        <div class="summary-row"><span>Phòng</span><strong>{{ $booking->room ? $booking->room->room_code.' · '.$booking->room->room_name.' (tầng '.$booking->room->floor.', tối đa '.$booking->room->capacity.' khách)' : '—' }}</strong></div>
        <div class="summary-row"><span>Thời gian lưu trú</span><strong>{{ $booking->check_in_date->format('d/m/Y') }} - {{ $booking->check_out_date->format('d/m/Y') }} ({{ $booking->nights() }} đêm)</strong></div>
        <div class="summary-row"><span>Dịch vụ phát sinh</span><strong>{{ number_format((float) $booking->extra_charges_total, 0, ',', '.') }} VND · <a href="{{ route('host.bookings.show', $booking) }}#charges">Thêm dịch vụ / phiếu thanh toán</a></strong></div>
        <div class="summary-row"><span>Check-in</span><strong>{{ $booking->checked_in_at?->format('d/m/Y H:i') ?? '—' }} · {{ $booking->checkedInBy?->full_name ?? '—' }}</strong></div>
        <div class="summary-row"><span>Trạng thái</span><strong>{{ $booking->displayStatusLabel() }}</strong></div>
    </div>

    <div class="card">
        <h2>Thanh toán</h2>
        <x-payment-summary :booking="$booking" />
    </div>

    <div class="card">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;">
            <h2 style="margin:0;">Khách lưu trú ({{ $booking->stayGuests->count() }} người)</h2>
            @if ($blockReason)
                <span class="muted">{{ $blockReason }}</span>
            @else
                <a href="{{ route('host.stays.edit', $booking) }}" class="btn btn-primary"><i class="fa-solid fa-pen"></i> Cập nhật thông tin</a>
            @endif
        </div>

        <div class="table-wrap" style="margin-top:12px;">
            <table>
                <thead><tr><th>Họ tên</th><th>Ngày sinh</th><th>Giấy tờ</th><th>Quốc tịch</th><th>Liên hệ</th></tr></thead>
                <tbody>
                    @foreach ($booking->stayGuests as $guest)
                        <tr>
                            <td style="font-weight:700;">
                                {{ $guest->full_name }}
                                <div class="muted">{{ $guest->is_primary ? 'Người đứng tên' : 'Người đi cùng' }}</div>
                            </td>
                            <td>{{ $guest->date_of_birth->format('d/m/Y') }}</td>
                            <td>{{ $guest->documentTypeLabel() }} <div class="muted">{{ $guest->maskedDocumentNumber() }}</div></td>
                            <td>{{ $guest->nationality }}</td>
                            <td>{{ $guest->phone ?? '—' }} <div class="muted">{{ $guest->email }}</div></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <h2>Lịch sử cập nhật</h2>
        @if ($booking->stayInfoLogs->isEmpty())
            <p class="muted" style="margin:0;">Chưa có lần cập nhật nào.</p>
        @else
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Thời gian</th><th>Nội dung</th><th>Lễ tân</th></tr></thead>
                    <tbody>
                        @foreach ($booking->stayInfoLogs as $log)
                            <tr>
                                <td style="white-space:nowrap;">{{ $log->changed_at->format('d/m/Y H:i') }}</td>
                                <td>{{ $log->summary }}</td>
                                <td>{{ $log->changedBy?->full_name ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
@endsection
