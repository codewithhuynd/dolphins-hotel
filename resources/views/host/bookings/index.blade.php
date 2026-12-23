@extends('host.layouts.app')

@section('title', 'Quản lý đặt phòng')

@section('content')

<style>
    .bookings-container{
        font-family: inherit;
        max-width: 1280px;
        margin: 0 auto;
        color: #23272E;
    }

    .page-header{
        display:flex;
        justify-content:space-between;
        align-items:center;
        margin-bottom:20px;
    }

    .page-header h1{
        font-size:1.75rem;
        font-weight:700;
        margin:0;
        color:#1C3557;
    }

    .alert-success{
        padding:12px 16px;
        background:#EEF6F0;
        border-left:4px solid #1F6B3A;
        color:#1F6B3A;
        border-radius:8px;
        margin-bottom:16px;
        font-size:14px;
        font-weight:500;
    }

    .table-wrapper{
        background:white;
        border-radius:12px;
        border:1px solid #E3E2DC;
        overflow-x:auto;
        box-shadow:0 1px 3px rgba(0,0,0,0.05);
    }

    table{
        width:100%;
        border-collapse:collapse;
        min-width:960px;
    }

    thead th{
        background:#1C3557;
        color:white;
        padding:12px 10px;
        font-size:13px;
        text-transform:uppercase;
        letter-spacing:0.05em;
        text-align:left;
    }

    tbody td{
        padding:14px 10px;
        border-bottom:1px solid #F3F1EA;
        color:#2C3139;
        vertical-align:middle;
    }

    tbody tr:hover td{
        background:#FBFAF6;
    }

    .status{
        display:inline-flex;
        align-items:center;
        gap:6px;
        padding:6px 10px;
        border-radius:999px;
        font-size:12px;
        font-weight:700;
        white-space:nowrap;
    }

    .actions{
        display:flex;
        justify-content:flex-end;
        white-space:nowrap;
    }

    .btn-view{
        display:inline-flex;
        align-items:center;
        gap:6px;
        padding:8px 12px;
        border-radius:8px;
        background:#E4EAF2;
        color:#1C3557;
        text-decoration:none;
        font-size:13px;
        font-weight:700;
        white-space:nowrap;
    }

</style>

<div class="bookings-container">

    <div class="page-header">
        <h1>Quản lý đặt phòng</h1>
        <div style="display:flex;gap:10px;flex-wrap:wrap;">
        <a href="{{ route('host.bookings.index', ['status' => 'pending']) }}" class="btn-view" style="background:#FBF0D9;color:#7A5A12;padding:10px 16px;">
            <i class="fa-solid fa-hourglass-half"></i> Chờ xác nhận ({{ $pendingCount }})
        </a>
        <a href="{{ route('host.bookings.create') }}" class="btn-view" style="background:#1C3557;color:#fff;padding:10px 16px;">
            <i class="fa-solid fa-plus"></i> Tiếp nhận đặt phòng
        </a>
        </div>
    </div>

    @foreach($attention as $item)
        <div style="padding:12px 16px;background:#FBF6EC;border-left:4px solid #D4BC8A;border-radius:8px;margin-bottom:12px;color:#7A5A12;">
            <strong>{{ $item['title'] }}:</strong>
            @foreach($item['bookings'] as $attentionBooking)
                <a href="{{ route($item['route'], $attentionBooking) }}" style="color:#7A5A12;font-weight:700;">{{ $attentionBooking->booking_code }}</a>@if(!$loop->last), @endif
            @endforeach
            <div style="font-size:.85rem;margin-top:2px;">{{ $item['hint'] }}</div>
        </div>
    @endforeach

    @if(session('success'))
        <div class="alert-success">
            {{ session('success') }}
        </div>
    @endif

    @if($errors->any())
        <div style="padding:14px 16px;background:#FBF0EE;border-left:4px solid #A3302A;border-radius:8px;margin-bottom:18px;color:#8A2722;font-weight:600;">
            {{ $errors->first() }}
        </div>
    @endif

    @include('host.partials.list-filter', [
        'action' => route('host.bookings.index'),
        'placeholder' => 'Mã đặt phòng (BK-...), tên khách, email, SĐT, tên phòng...',
        'selects' => [
            ['name' => 'status', 'label' => 'Trạng thái', 'options' => $statusOptions],
        ],
        'dates' => [
            ['name' => 'from', 'label' => 'Nhận phòng từ'],
            ['name' => 'to', 'label' => 'Nhận phòng đến'],
        ],
    ])

    <div class="table-wrapper">
        <table>

            <thead>
                <tr>
                    <th>ID</th>
                    <th>Mã đặt phòng</th>
                    <th>Khách hàng</th>
                    <th>Phòng</th>
                    <th>Ngày nhận phòng</th>
                    <th>Ngày trả phòng</th>
                    <th>Tổng tiền</th>
                    <th>Trạng thái</th>
                    <th style="text-align:right;">Thao tác</th>
                </tr>
            </thead>

            <tbody>

                @forelse($bookings as $booking)

                @php
                    [$bg, $color] = match ($booking->status) {
                        'pending' => ['#FBF0D9', '#7A5A12'],
                        'awaiting_deposit' => ['#FBF0D9', '#7A5A12'],
                        'confirmed' => ['#E3F1E7', '#1F6B3A'],
                        'checked_in' => ['#E4EAF2', '#142844'],
                        'checked_out' => ['#F5EEDF', '#856830'],
                        'completed' => ['#E4EAF2', '#142844'],
                        'cancelled' => ['#FBE7E5', '#8A2722'],
                        default => ['#F3F1EA', '#3F4651'],
                    };
                    $statusText = $booking->displayStatusLabel();
                @endphp

                <tr>

                    <td>#{{ $booking->id }}</td>

                    <td style="font-weight:700;">
                        {{ $booking->booking_code }}
                    </td>

                    <td>
                        {{ $booking->customerName() }}
                        @if($booking->isWalkIn())
                            <div style="font-size:11px;font-weight:700;color:#856830;margin-top:2px;">
                                <i class="fa-solid fa-bell-concierge"></i> Tại quầy
                            </div>
                        @endif
                    </td>

                    <td>
                        {{ $booking->roomTypeLabel() }}
                        <div style="font-size:12px;{{ $booking->room ? 'color:#5A626E;' : 'color:#8A2722;font-weight:700;' }}">{{ $booking->roomLabel() }}</div>
                    </td>

                    <td style="white-space:nowrap;">
                        {{ $booking->check_in_date?->format('d/m/Y') }}
                    </td>

                    <td style="white-space:nowrap;">
                        {{ $booking->check_out_date?->format('d/m/Y') }}
                    </td>

                    <td style="white-space:nowrap;font-weight:600;">
                        {{ number_format($booking->total_price) }} VND
                    </td>

                    <td>
                        <span class="status"
                              style="background:{{ $bg }};color:{{ $color }};">
                            {{ $statusText }}
                        </span>
                    </td>

                    <td>
                        <div class="actions">

                            <a href="{{ route('host.bookings.show', $booking) }}"
                               class="btn-view">
                                <i class="fa-solid fa-eye" aria-hidden="true"></i> Xem chi tiết
                            </a>

                        </div>
                    </td>

                </tr>

                @empty

                <tr>
                    <td colspan="9" style="text-align:center;padding:40px;color:#5A626E;">
                        <i class="fa-solid fa-magnifying-glass" style="font-size:22px;color:#5A626E;display:block;margin-bottom:8px;"></i>
                        {{ $notFoundMessage ?? 'Không tìm thấy phiếu đặt phòng nào.' }}
                    </td>
                </tr>

                @endforelse

            </tbody>

        </table>
    </div>

    {{ $bookings->links('host.partials.pagination') }}

</div>

@endsection