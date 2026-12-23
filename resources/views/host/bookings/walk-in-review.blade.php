@extends('host.layouts.app')

@section('title', 'Xem lại phiếu đặt phòng')

@section('content')
@include('host.partials.staff-page-styles')

@php
    $percent = rtrim(rtrim(number_format($quote->depositPercent, 2), '0'), '.');
    $checkIn = \Illuminate\Support\Carbon::parse($data['check_in_date']);
    $checkOut = \Illuminate\Support\Carbon::parse($data['check_out_date']);
@endphp

<div class="staff-page">
    <h1>Xem lại phiếu đặt phòng</h1>
    <p class="subtitle">Hãy đọc lại thông tin cho khách. Phiếu <strong>chỉ được tạo khi bấm "Xác nhận tạo phiếu"</strong>.</p>

    <div class="card">
        <h2>Thông tin lưu trú</h2>
        <div class="summary-row"><span>Loại phòng</span><strong>{{ $room->room_name }}</strong></div>
        <div class="summary-row"><span>Phòng được xếp</span><strong>{{ $room->room_code }} · Tầng {{ $room->floor }}{{ $room->note ? ' · '.$room->note : '' }}</strong></div>
        <div class="summary-row"><span>Nhận phòng</span><strong>{{ $checkIn->format('d/m/Y') }}</strong></div>
        <div class="summary-row"><span>Trả phòng</span><strong>{{ $checkOut->format('d/m/Y') }}</strong></div>
        <div class="summary-row"><span>Số khách</span><strong>{{ $data['guest_count'] }} / tối đa {{ $room->capacity }}</strong></div>
    </div>

    <div class="card">
        <h2>Khách hàng</h2>
        <div class="summary-row"><span>Họ tên</span><strong>{{ $data['contact_name'] }}</strong></div>
        <div class="summary-row"><span>Số điện thoại</span><strong>{{ $data['contact_phone'] }}</strong></div>
        <div class="summary-row"><span>Email</span><strong>{{ $data['contact_email'] ?: '—' }}</strong></div>
        @if (! empty($data['note']))
            <div class="summary-row"><span>Ghi chú</span><strong>{{ $data['note'] }}</strong></div>
        @endif

        @if ($customerAccount?->email || $data['contact_email'])
            <div class="alert alert-info" style="margin:14px 0 0;">
                Sau khi tạo phiếu, hệ thống gửi email xác nhận kèm thông tin đặt cọc tới <strong>{{ $customerAccount?->email ?? $data['contact_email'] }}</strong>.
            </div>
        @else
            <div class="alert alert-warning" style="margin:14px 0 0;">
                Không có email: hãy đọc <strong>mã đặt phòng</strong> cho khách; khách tra cứu đơn tại trang "Tra cứu đặt phòng" bằng mã + số điện thoại.
            </div>
        @endif

        @if ($customerAccount)
            <div class="alert alert-info" style="margin:14px 0 0;">
                Email trùng tài khoản khách <strong>{{ $customerAccount->full_name }}</strong>: phiếu sẽ được gắn vào tài khoản này.
            </div>
        @else
            <div class="alert alert-info" style="margin:14px 0 0;">
                Khách chưa có tài khoản trên website: phiếu được lưu theo họ tên và số điện thoại ở trên.
            </div>
        @endif
    </div>

    <div class="card">
        <h2>Chi phí</h2>
        <div class="summary-row"><span>{{ number_format($quote->roomPrice) }} VND x {{ $quote->nights }} đêm</span><strong>{{ number_format($quote->totalPrice) }} VND</strong></div>
        <div class="summary-row"><span>Tiền đặt cọc ({{ $percent }}%)</span><strong style="color:#1F6B3A;">{{ number_format($quote->depositAmount) }} VND</strong></div>
        <div class="summary-row"><span>Còn lại (thanh toán khi trả phòng)</span><strong>{{ number_format($quote->remainingAmount()) }} VND</strong></div>
        <div class="summary-row"><span><strong>Tổng cộng</strong></span><span class="summary-total">{{ number_format($quote->totalPrice) }} VND</span></div>

        <div class="alert {{ $data['deposit_paid'] ? 'alert-info' : 'alert-warning' }}" style="margin:14px 0 0;">
            @if ($data['deposit_paid'])
                Khách <strong>đã đặt cọc tiền mặt</strong>: phiếu sẽ ở trạng thái <strong>Đã xác nhận</strong>.
            @else
                Khách <strong>chưa đặt cọc</strong>: phiếu sẽ ở trạng thái <strong>Chờ đặt cọc</strong>.
                Khách cần đặt cọc trong <strong>{{ \App\Http\Requests\StoreWalkInBookingRequest::deadlineLabel((int) $data['deposit_deadline_hours']) }}</strong>
                (trước {{ now()->addHours((int) $data['deposit_deadline_hours'])->format('H:i d/m/Y') }}), quá hạn phiếu sẽ tự huỷ.
            @endif
        </div>
    </div>

    <form method="POST" action="{{ route('host.bookings.store') }}">
        @csrf
        <input type="hidden" name="room_id" value="{{ $room->id }}">
        @foreach (['check_in_date', 'check_out_date', 'guest_count', 'contact_name', 'contact_phone', 'contact_email', 'note'] as $field)
            <input type="hidden" name="{{ $field }}" value="{{ $data[$field] ?? '' }}">
        @endforeach
        <input type="hidden" name="deposit_paid" value="{{ $data['deposit_paid'] ? 1 : 0 }}">
        <input type="hidden" name="deposit_deadline_hours" value="{{ $data['deposit_deadline_hours'] }}">

        <div class="actions">
            <button type="submit" name="action" value="edit" class="btn btn-light">
                <i class="fa-solid fa-pen"></i> Sửa thông tin
            </button>
            <button type="submit" name="action" value="confirm" class="btn btn-success">
                <i class="fa-solid fa-check"></i> Xác nhận tạo phiếu
            </button>
        </div>
    </form>
</div>
@endsection
