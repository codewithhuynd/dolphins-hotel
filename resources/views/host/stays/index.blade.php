@extends('host.layouts.app')

@section('title', 'Khách đang lưu trú')

@section('content')
@include('host.partials.staff-page-styles')

<div class="staff-page" style="max-width:1150px;">
    <h1>Khách đang lưu trú</h1>
    <p class="subtitle">Tra cứu và cập nhật thông tin khách trong thời gian lưu trú.</p>

    @if (session('error'))
        <div class="alert alert-error">{{ session('error') }}</div>
    @endif

    <form method="GET" action="{{ route('host.stays.index') }}" class="card" style="display:flex;gap:12px;flex-wrap:wrap;align-items:flex-end;padding:16px;">
        <div style="flex:1 1 280px;">
            <label for="q">Tìm khách / phiếu lưu trú</label>
            <input type="search" id="q" name="q" class="form-control" value="{{ request('q') }}" placeholder="Mã đặt phòng, tên khách, SĐT, mã phòng">
        </div>
        <button type="submit" class="btn btn-primary"><i class="fa-solid fa-magnifying-glass"></i> Tìm</button>
    </form>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Phòng</th>
                    <th>Mã đặt phòng</th>
                    <th>Khách đứng tên</th>
                    <th>Số người</th>
                    <th>Nhận - trả phòng</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($bookings as $booking)
                    <tr>
                        <td style="font-weight:700;">{{ $booking->room?->room_code ?? '—' }} <div class="muted">{{ $booking->room?->room_name }}</div></td>
                        <td>{{ $booking->booking_code }}</td>
                        <td>
                            {{ $booking->primaryStayGuest?->full_name ?? $booking->customerName() }}
                            <div class="muted">{{ $booking->primaryStayGuest?->phone ?? $booking->contact_phone }}</div>
                        </td>
                        <td>{{ $booking->stay_guests_count }}</td>
                        <td style="white-space:nowrap;">
                            {{ $booking->check_in_date->format('d/m/Y') }} - {{ $booking->check_out_date->format('d/m/Y') }}
                            @if ($booking->check_out_date->isToday()) <div class="muted" style="color:#7A5A12;">Trả phòng hôm nay</div> @endif
                            @if ($booking->isOverdueStay()) <div style="color:#8A2722;font-weight:700;font-size:.85rem;">Quá hạn trả phòng {{ $booking->check_out_date->diffInDays(today()) }} ngày</div> @endif
                        </td>
                        <td style="text-align:right;">
                            <a href="{{ route('host.stays.show', $booking) }}" class="btn btn-primary" style="padding:7px 12px;font-size:.85rem;">Xem</a>
                            @if ($booking->status === 'checked_in')
                                <a href="{{ route('host.stays.transfer', $booking) }}" class="btn btn-light" style="padding:7px 12px;font-size:.85rem;">Đổi phòng</a>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" style="text-align:center;padding:36px;color:#5A626E;">
                            <i class="fa-solid fa-magnifying-glass" style="display:block;font-size:22px;color:#5A626E;margin-bottom:8px;"></i>
                            {{ $notFoundMessage ?? 'Hiện không có khách nào đang lưu trú.' }}
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
