@extends('host.layouts.app')

@section('title', 'Trạng thái phòng '.$room->room_code)

@section('content')
@include('host.partials.staff-page-styles')

@php
    $badge = fn (?string $status) => match ($status) {
        'available' => 'badge-green',
        'occupied' => 'badge-blue',
        'cleaning' => 'badge-amber',
        'maintenance' => 'badge-red',
        default => 'badge-gray',
    };
    $selected = old('status');
@endphp

<div class="staff-page">
    <h1>Phòng {{ $room->room_code }} · {{ $room->room_name }}</h1>
    <p class="subtitle"><a href="{{ route('host.room-status.index') }}" style="color:#1C3557;">← Danh sách trạng thái phòng</a></p>

    @if (session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    @if (session('warning'))
        <div class="alert alert-warning">{{ session('warning') }}</div>
    @endif

    @if ($errors->any())
        <div class="alert alert-error">
            <strong>Chưa cập nhật được trạng thái:</strong>
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="card">
        <h2>Thông tin phòng</h2>
        <div class="summary-row"><span>Mã phòng</span><strong>{{ $room->room_code }}</strong></div>
        <div class="summary-row"><span>Loại phòng</span><strong>{{ $room->room_name }} ({{ $room->capacity }} khách) · Tầng {{ $room->floor }}</strong></div>
        <div class="summary-row"><span>Ghi chú phòng</span><strong>{{ $room->note ?? "—" }}</strong></div>
        <div class="summary-row"><span>Trạng thái hiện tại</span><strong><span class="badge {{ $badge($room->status) }}" id="current-status">{{ $room->statusLabel() }}</span></strong></div>
        <div class="summary-row"><span>Cập nhật lần cuối</span><strong>
            @if ($room->status_changed_at)
                {{ $room->status_changed_at->format('d/m/Y H:i') }} · {{ $room->statusChangedBy?->full_name ?? 'Hệ thống' }}
            @else
                —
            @endif
        </strong></div>
    </div>

    <div class="card">
        <h2>Lưu trú &amp; lịch đặt phòng</h2>
        @if ($currentStay)
            <div class="alert alert-info" style="margin-bottom:10px;">
                Đang có khách lưu trú: <strong>{{ $currentStay->customerName() }}</strong>
                (<a href="{{ route('host.bookings.show', $currentStay) }}" style="color:#1C3557;">{{ $currentStay->booking_code }}</a>),
                trả phòng {{ $currentStay->check_out_date->format('d/m/Y') }}.
            </div>
        @endif

        @if ($room->status === 'maintenance' && $upcoming->isNotEmpty())
            <div class="alert alert-warning" style="margin-bottom:10px;">
                Phòng đang bảo trì nhưng còn {{ $upcoming->count() }} đặt phòng sắp tới đã xếp vào phòng này. Bấm "Xếp lại" để chuyển từng đặt phòng sang phòng khác cùng loại.
            </div>
        @endif

        @if ($upcoming->isEmpty())
            <p class="muted" style="margin:0;">Không có đặt phòng hợp lệ nào sắp tới.</p>
        @else
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Mã đặt phòng</th><th>Khách</th><th>Nhận phòng</th><th>Trả phòng</th><th>Trạng thái</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($upcoming as $booking)
                            <tr>
                                <td><a href="{{ route('host.bookings.show', $booking) }}" style="color:#1C3557;font-weight:700;">{{ $booking->booking_code }}</a></td>
                                <td>{{ $booking->customerName() }}</td>
                                <td>{{ $booking->check_in_date->format('d/m/Y') }}</td>
                                <td>{{ $booking->check_out_date->format('d/m/Y') }}</td>
                                <td>{{ $booking->displayStatusLabel() }}</td>
                                <td>
                                    @if ($booking->status === 'confirmed')
                                        <a href="{{ route('host.room-assignments.show', $booking) }}" class="btn btn-light" style="padding:5px 10px;font-size:.8rem;">Xếp lại</a>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    <form method="POST" action="{{ route('host.room-status.update', $room) }}" class="card" id="status-form">
        @csrf
        <h2>Cập nhật trạng thái</h2>

        @foreach ($options as $option)
            <label class="check" style="font-weight:500;margin-bottom:8px;align-items:flex-start;{{ $option['problem'] ? 'opacity:.6;' : '' }}">
                <input type="radio" name="status" value="{{ $option['value'] }}"
                       data-label="{{ $option['label'] }}"
                       @checked($selected === $option['value'])
                       @disabled($option['current'] || $option['problem'])>
                <span>
                    <span class="badge {{ $badge($option['value']) }}">{{ $option['label'] }}</span>
                    @if ($option['current'])
                        <span class="muted">(trạng thái hiện tại)</span>
                    @elseif ($option['problem'])
                        <div class="muted" style="color:#7A5A12;">{{ $option['problem'] }}</div>
                    @endif
                </span>
            </label>
        @endforeach

        <div style="margin-top:12px;">
            <label for="note">Ghi chú</label>
            <input type="text" id="note" name="note" class="form-control" value="{{ old('note') }}" maxlength="255" placeholder="VD: điều hòa hỏng, chờ thợ sửa">
        </div>

        <div class="actions">
            <button type="submit" class="btn btn-primary" onclick="return confirmStatus()">Cập nhật trạng thái</button>
            <a href="{{ route('host.room-status.index') }}" class="btn btn-light">Hủy</a>
        </div>
    </form>

    <script>
        function confirmStatus() {
            const chosen = document.querySelector('#status-form input[name="status"]:checked');
            if (!chosen) {
                alert('Vui lòng chọn trạng thái mới cho phòng.');
                return false;
            }
            return confirm('Chuyển phòng {{ $room->room_code }} từ "{{ $room->statusLabel() }}" sang "' + chosen.dataset.label + '"?');
        }
    </script>

    <div class="card">
        <h2>Lịch sử thay đổi trạng thái</h2>
        @if ($room->statusLogs->isEmpty())
            <p class="muted" style="margin:0;">Chưa có thay đổi nào được ghi nhận.</p>
        @else
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Thời gian</th><th>Thay đổi</th><th>Nguồn</th><th>Nhân viên</th><th>Ghi chú</th></tr></thead>
                    <tbody>
                        @foreach ($room->statusLogs as $log)
                            <tr>
                                <td style="white-space:nowrap;">{{ $log->changed_at->format('d/m/Y H:i') }}</td>
                                <td>
                                    <span class="badge {{ $badge($log->from_status) }}">{{ \App\Models\RoomStatusLog::statusLabel($log->from_status) }}</span>
                                    →
                                    <span class="badge {{ $badge($log->to_status) }}">{{ \App\Models\RoomStatusLog::statusLabel($log->to_status) }}</span>
                                </td>
                                <td>{{ $log->sourceLabel() }} @if ($log->booking) <div class="muted">{{ $log->booking->booking_code }}</div> @endif</td>
                                <td>{{ $log->changedBy?->full_name ?? 'Hệ thống' }}</td>
                                <td>{{ $log->note ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
@endsection
