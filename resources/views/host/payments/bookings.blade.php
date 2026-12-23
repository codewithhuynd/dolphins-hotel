@extends('host.layouts.app')

@section('title', 'Quản lý thanh toán')

@section('content')
@include('host.partials.staff-page-styles')

<div class="staff-page" style="max-width:1150px;">
    <h1>Quản lý thanh toán</h1>
    <p class="subtitle">Chọn đặt phòng để xem số tiền đã trả, còn lại và ghi nhận tiền khách thanh toán.</p>

    @include('host.payments.partials.tabs')

    @if ($errors->any())
        <div class="alert alert-error">{{ $errors->first() }}</div>
    @endif

    <form method="GET" action="{{ route('host.payments.bookings') }}" class="card" style="display:flex;gap:12px;flex-wrap:wrap;align-items:flex-end;padding:16px;">
        <div style="flex:1 1 280px;">
            <label for="q">Tìm đặt phòng</label>
            <input type="search" id="q" name="q" class="form-control" value="{{ request('q') }}"
                   placeholder="Mã đặt phòng (BK-...), tên khách, SĐT, email">
        </div>
        <div style="flex:0 1 220px;">
            <label for="state">Tình trạng thanh toán</label>
            <select id="state" name="state" class="form-control">
                <option value="">Tất cả</option>
                <option value="owing" @selected(request('state') === 'owing')>Còn phải thu</option>
                <option value="paid" @selected(request('state') === 'paid')>Đã thanh toán đủ</option>
            </select>
        </div>
        <button type="submit" class="btn btn-primary"><i class="fa-solid fa-magnifying-glass"></i> Tìm</button>
        @if (request()->filled('q') || request()->filled('state'))
            <a href="{{ route('host.payments.bookings') }}" class="btn btn-light">Xoá lọc</a>
        @endif
    </form>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Mã đặt phòng</th>
                    <th>Khách hàng</th>
                    <th>Phòng</th>
                    <th>Trạng thái phiếu</th>
                    <th class="money">Tổng tiền</th>
                    <th class="money">Đã trả</th>
                    <th class="money">Còn lại</th>
                    <th>Thanh toán</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($bookings as $booking)
                    @php
                        $paid = (float) $booking->paid_sum;
                        $remaining = max($booking->grandTotal() - $paid, 0);
                    @endphp
                    <tr>
                        <td style="font-weight:700;">{{ $booking->booking_code }}</td>
                        <td>
                            {{ $booking->customerName() }}
                            <div class="muted">{{ $booking->contact_phone }}</div>
                        </td>
                        <td>{{ $booking->roomTypeLabel() }} · {{ $booking->roomLabel() }}</td>
                        <td>{{ $booking->displayStatusLabel() }}</td>
                        <td class="money">{{ number_format($booking->grandTotal(), 0, ',', '.') }}</td>
                        <td class="money" style="color:#1F6B3A;">{{ number_format($paid, 0, ',', '.') }}</td>
                        <td class="money" style="font-weight:700;color:{{ $remaining > 0 ? '#8A2722' : '#5A626E' }};">{{ number_format($remaining, 0, ',', '.') }}</td>
                        <td>@include('host.payments.partials.payment-state-badge', ['label' => $booking->paymentStatusLabel()])</td>
                        <td style="text-align:right;">
                            <a href="{{ route('host.payments.record', $booking) }}" class="btn {{ $remaining > 0 && $booking->status !== 'cancelled' ? 'btn-primary' : 'btn-light' }}" style="padding:7px 12px;font-size:.85rem;">
                                {{ $remaining > 0 && $booking->status !== 'cancelled' ? 'Thu tiền' : 'Xem' }}
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="9" style="text-align:center;padding:36px;color:#5A626E;">
                            <i class="fa-solid fa-magnifying-glass" style="display:block;font-size:22px;color:#5A626E;margin-bottom:8px;"></i>
                            {{ $notFoundMessage }}
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div style="margin-top:14px;">{{ $bookings->links('host.partials.pagination') }}</div>
</div>
@endsection
