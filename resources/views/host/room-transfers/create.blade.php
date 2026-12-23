@extends('host.layouts.app')

@section('title', 'Đổi phòng '.$booking->booking_code)

@section('content')
@include('host.partials.staff-page-styles')

@php
    $money = fn ($value) => number_format((float) $value, 0, ',', '.');
    $statusBadge = fn (string $status) => match ($status) {
        'available' => 'badge-green',
        'occupied' => 'badge-blue',
        'cleaning' => 'badge-amber',
        'maintenance' => 'badge-red',
        default => 'badge-gray',
    };
    $selected = (int) old('room_id', 0);
    $cause = old('cause', \App\Models\RoomAssignment::CAUSE_HOTEL_FAULT);
@endphp

<div class="staff-page" style="max-width:1150px;">
    <h1>Đổi phòng · {{ $booking->booking_code }}</h1>
    <p class="subtitle">
        <a href="{{ route('host.stays.show', $booking) }}" style="color:#1C3557;">← Thông tin lưu trú</a>
        · <a href="{{ route('host.bookings.show', $booking) }}" style="color:#1C3557;">Chi tiết đặt phòng</a>
    </p>

    @if ($errors->any())
        <div class="alert alert-error">
            <strong>Chưa đổi được phòng:</strong>
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="card">
        <h2>Phòng hiện tại</h2>
        <div class="summary-row"><span>Khách</span><strong>{{ $booking->customerName() }} · {{ $booking->guest_count }} khách</strong></div>
        <div class="summary-row"><span>Phòng đang ở</span><strong>{{ $booking->room ? $booking->room->room_code.' · '.$booking->room->room_name.' (tầng '.$booking->room->floor.')' : '—' }}</strong></div>
        <div class="summary-row"><span>Giá phòng đã chốt</span><strong>{{ $money($booking->room_price) }} VND / đêm</strong></div>
        <div class="summary-row"><span>Trả phòng</span><strong>{{ $booking->check_out_date->format('d/m/Y') }}</strong></div>
        <div class="summary-row"><span>Số đêm còn lại</span><strong>{{ $remainingNights }} đêm</strong></div>
    </div>

    <form method="POST" action="{{ route('host.stays.transfer.store', $booking) }}" class="card" id="transfer-form">
        @csrf
        <h2>Nguyên nhân đổi phòng</h2>
        <div style="display:flex;gap:18px;flex-wrap:wrap;">
            @foreach ($causeOptions as $value => $label)
                <label class="check"><input type="radio" name="cause" value="{{ $value }}" @checked($cause === $value) onchange="updateDifference()"> {{ $label }}</label>
            @endforeach
        </div>
        <p class="muted" style="margin:6px 0 0;">Lỗi khách sạn: giữ nguyên giá kể cả khi chuyển sang loại cao hơn. Khách yêu cầu đổi sang loại khác: tính chênh lệch = số đêm còn lại × (giá loại mới − giá đã chốt).</p>

        <h2 style="margin-top:18px;">Chọn phòng mới</h2>
        @unless ($hasSuitable)
            <div class="alert alert-warning">Hiện không có phòng nào đổi được cho khách trong thời gian còn lại.</div>
        @endunless
        <div class="table-wrap">
            <table>
                <thead><tr><th></th><th>Mã phòng</th><th>Loại</th><th>Tầng</th><th>Trạng thái</th><th>Ghi chú phòng</th><th>Chênh lệch nếu khách yêu cầu</th><th>Kết luận</th></tr></thead>
                <tbody>
                    @foreach ($candidates as $candidate)
                        @php ['room' => $room, 'problem' => $problem, 'same_type' => $sameType, 'price_difference' => $difference] = $candidate; @endphp
                        <tr style="{{ $problem ? 'opacity:.6;' : '' }}">
                            <td><input type="radio" name="room_id" value="{{ $room->id }}" data-code="{{ $room->room_code }}" data-difference="{{ $difference }}" @checked($selected === $room->id) @disabled($problem) onchange="updateDifference()"></td>
                            <td style="font-weight:700;">{{ $room->room_code }}</td>
                            <td>{{ $room->room_name }} @if ($sameType)<div class="muted">cùng loại</div>@endif</td>
                            <td>{{ $room->floor }}</td>
                            <td><span class="badge {{ $statusBadge($room->status) }}">{{ $room->statusLabel() }}</span></td>
                            <td>{{ $room->note ?: '—' }}</td>
                            <td style="white-space:nowrap;">{{ $difference == 0 ? '0' : ($difference > 0 ? '+' : '−').$money(abs($difference)) }} VND</td>
                            <td>
                                @if ($problem)
                                    <span style="color:#8A2722;">{{ $problem }}</span>
                                @else
                                    <strong style="color:#1F6B3A;">Phù hợp</strong>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="alert alert-info" id="difference-box" style="margin-top:12px;">Chênh lệch tiền phòng dự kiến: <strong id="difference-value">0</strong> VND</div>

        <div class="grid" style="margin-top:12px;">
            <div>
                <label for="reason">Lý do đổi phòng <span class="req">*</span></label>
                <input type="text" id="reason" name="reason" class="form-control {{ $errors->has('reason') ? 'is-invalid' : '' }}" value="{{ old('reason') }}" maxlength="255" placeholder="VD: điều hòa phòng cũ hỏng">
            </div>
            <div>
                <label for="old_room_status">Trạng thái phòng cũ sau khi khách chuyển đi <span class="req">*</span></label>
                <select id="old_room_status" name="old_room_status" class="form-control">
                    <option value="cleaning" @selected(old('old_room_status', 'cleaning') === 'cleaning')>Đang dọn</option>
                    <option value="maintenance" @selected(old('old_room_status') === 'maintenance')>Bảo trì</option>
                </select>
            </div>
        </div>

        <div class="actions">
            <button type="submit" class="btn btn-primary" onclick="return confirmTransfer()" @disabled(! $hasSuitable)>Xác nhận đổi phòng</button>
            <a href="{{ route('host.stays.show', $booking) }}" class="btn btn-light">Hủy</a>
        </div>
    </form>
</div>

<script>
    function currentDifference() {
        const chosen = document.querySelector('#transfer-form input[name="room_id"]:checked');
        const cause = document.querySelector('#transfer-form input[name="cause"]:checked');
        if (!chosen || !cause || cause.value !== 'guest_request') { return 0; }
        return parseFloat(chosen.dataset.difference || '0');
    }
    function updateDifference() {
        const value = currentDifference();
        document.getElementById('difference-value').textContent = (value > 0 ? '+' : (value < 0 ? '−' : '')) + Math.abs(value).toLocaleString('vi-VN');
    }
    function confirmTransfer() {
        const chosen = document.querySelector('#transfer-form input[name="room_id"]:checked');
        if (!chosen) { alert('Vui lòng chọn phòng mới cho khách.'); return false; }
        return confirm('Đổi khách sang phòng ' + chosen.dataset.code + '?');
    }
    updateDifference();
</script>
@endsection
