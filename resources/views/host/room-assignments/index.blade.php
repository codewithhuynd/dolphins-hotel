@extends('host.layouts.app')

@section('title', 'Phân phòng')

@section('content')
@include('host.partials.staff-page-styles')

<div class="staff-page" style="max-width:1150px;">
    <h1>Phân phòng</h1>
    <p class="subtitle">Chốt phòng cụ thể cho từng đặt phòng trước khi khách đến nhận phòng.</p>

    @if (session('error'))
        <div class="alert alert-error">{{ session('error') }}</div>
    @endif

    <div class="tabs" style="display:flex;gap:6px;border-bottom:1px solid #E3E2DC;margin-bottom:18px;">
        @foreach (['pending' => 'Chưa phân phòng ('.$pendingCount.')', 'assigned' => 'Đã phân phòng'] as $value => $label)
            <a href="{{ route('host.room-assignments.index', ['state' => $value]) }}"
               style="padding:10px 14px;text-decoration:none;font-weight:600;margin-bottom:-1px;border-bottom:2px solid {{ $state === $value ? '#1C3557' : 'transparent' }};color:{{ $state === $value ? '#1C3557' : '#5A626E' }};">
                {{ $label }}
            </a>
        @endforeach
    </div>

    <form method="GET" action="{{ route('host.room-assignments.index') }}" class="card" style="display:flex;gap:12px;flex-wrap:wrap;align-items:flex-end;padding:16px;">
        <input type="hidden" name="state" value="{{ $state }}">
        <div style="flex:1 1 280px;">
            <label for="q">Tìm đặt phòng</label>
            <input type="search" id="q" name="q" class="form-control" value="{{ request('q') }}" placeholder="Mã đặt phòng (BK-...), tên khách, SĐT">
        </div>
        <button type="submit" class="btn btn-primary"><i class="fa-solid fa-magnifying-glass"></i> Tìm</button>
    </form>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Mã đặt phòng</th>
                    <th>Khách hàng</th>
                    <th>Loại phòng</th>
                    <th>Số khách</th>
                    <th>Nhận - trả phòng</th>
                    <th>Phòng</th>
                    <th>Phân phòng</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($bookings as $booking)
                    <tr>
                        <td style="font-weight:700;">{{ $booking->booking_code }} <div class="muted">{{ $booking->displayStatusLabel() }}</div></td>
                        <td>{{ $booking->customerName() }} <div class="muted">{{ $booking->contact_phone }}</div></td>
                        <td>{{ $booking->roomTypeLabel() }}</td>
                        <td>{{ $booking->guest_count }}</td>
                        <td style="white-space:nowrap;">{{ $booking->check_in_date->format('d/m/Y') }} - {{ $booking->check_out_date->format('d/m/Y') }}</td>
                        <td>
                            @if ($booking->assigned_at)
                                {{ $booking->room?->room_code ?? '—' }}
                            @else
                                <span style="color:#8A2722;font-weight:700;">Chưa xếp phòng</span>
                                <div class="muted">còn {{ (int) max(today()->diffInDays($booking->check_in_date, false), 0) }} ngày đến ngày nhận</div>
                            @endif
                        </td>
                        <td>
                            @if ($booking->assigned_at)
                                <span class="badge badge-green">Đã phân phòng</span>
                                <div class="muted">{{ $booking->assigned_at->format('d/m H:i') }} · {{ $booking->assignedBy?->full_name ?? '—' }}</div>
                            @else
                                <span class="badge badge-amber">Chưa phân phòng</span>
                            @endif
                        </td>
                        <td style="text-align:right;">
                            <a href="{{ route('host.room-assignments.show', $booking) }}" class="btn {{ $booking->assigned_at ? 'btn-light' : 'btn-primary' }}" style="padding:7px 12px;font-size:.85rem;">
                                {{ $booking->assigned_at ? 'Đổi phòng' : 'Phân phòng' }}
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" style="text-align:center;padding:36px;color:#5A626E;">
                            <i class="fa-solid fa-magnifying-glass" style="display:block;font-size:22px;color:#5A626E;margin-bottom:8px;"></i>
                            {{ $notFoundMessage ?? 'Không có đặt phòng nào trong mục này.' }}
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div style="margin-top:14px;">{{ $bookings->links('host.partials.pagination') }}</div>
</div>
@endsection
