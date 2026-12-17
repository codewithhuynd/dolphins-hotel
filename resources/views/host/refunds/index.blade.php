@extends('host.layouts.app')

@section('title', 'Xử lý hoàn tiền')

@section('content')
@include('host.partials.staff-page-styles')

@php
    $money = fn ($value) => number_format((float) $value, 0, ',', '.');
@endphp

<div class="staff-page" style="max-width:1150px;">
    <h1>Xử lý hoàn tiền</h1>
    <p class="subtitle">Đặt phòng đã hủy mà khách đã thanh toán. Số được hoàn đã tính theo chính sách hủy tại thời điểm hủy.</p>

    @include('host.payments.partials.tabs')

    @if (session('error'))
        <div class="alert alert-error">{{ session('error') }}</div>
    @endif
    @if (session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    <form method="GET" action="{{ route('host.refunds.index') }}" class="card" style="display:flex;gap:12px;flex-wrap:wrap;align-items:flex-end;padding:16px;">
        <div style="flex:1 1 280px;">
            <label for="q">Tìm đặt phòng</label>
            <input type="search" id="q" name="q" class="form-control" value="{{ request('q') }}"
                   placeholder="Mã đặt phòng (BK-...), tên khách, SĐT, email">
        </div>
        <div style="flex:0 1 220px;">
            <label for="state">Tình trạng hoàn tiền</label>
            <select id="state" name="state" class="form-control">
                <option value="pending" @selected($state === 'pending')>Chờ hoàn tiền ({{ $pendingCount }})</option>
                <option value="done" @selected($state === 'done')>Đã hoàn tiền</option>
                <option value="none" @selected($state === 'none')>Không được hoàn (hủy muộn)</option>
                <option value="all" @selected($state === 'all')>Tất cả</option>
            </select>
        </div>
        <button type="submit" class="btn btn-primary"><i class="fa-solid fa-magnifying-glass"></i> Tìm</button>
    </form>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Mã đặt phòng</th>
                    <th>Khách hàng</th>
                    <th>Hủy lúc</th>
                    <th>Người hủy</th>
                    <th class="money">Được hoàn</th>
                    <th class="money">Đã hoàn</th>
                    <th>Trạng thái</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($bookings as $booking)
                    @php
                        $cancellation = $booking->cancellation;
                        $label = $cancellation->refundStatusLabel();
                        $badge = match ($label) {
                            'Đã hoàn tiền' => 'badge-green',
                            'Không được hoàn' => 'badge-gray',
                            'Đã hoàn một phần' => 'badge-blue',
                            default => 'badge-amber',
                        };
                        $actionable = $label === 'Chờ hoàn tiền' || $label === 'Đã hoàn một phần';
                    @endphp
                    <tr>
                        <td style="font-weight:700;">{{ $booking->booking_code }}</td>
                        <td>
                            {{ $booking->customerName() }}
                            <div class="muted">{{ $booking->contact_phone }}</div>
                        </td>
                        <td style="white-space:nowrap;">{{ $cancellation->cancelled_at?->format('d/m/Y H:i') ?? '—' }}</td>
                        <td>{{ $cancellation->cancelledByTypeLabel() }}</td>
                        <td class="money" style="font-weight:700;">{{ $money($cancellation->refund_amount) }}</td>
                        <td class="money" style="color:#1F6B3A;">{{ $money($cancellation->refunds_sum_amount ?? 0) }}</td>
                        <td><span class="badge {{ $badge }}">{{ $label }}</span></td>
                        <td style="text-align:right;">
                            <a href="{{ route('host.refunds.show', $booking) }}" class="btn {{ $actionable ? 'btn-primary' : 'btn-light' }}" style="padding:7px 12px;font-size:.85rem;">
                                {{ $actionable ? 'Xử lý hoàn tiền' : 'Xem' }}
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
