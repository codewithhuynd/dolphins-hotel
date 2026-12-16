@extends('host.layouts.app')

@section('title', 'Phân phòng '.$booking->booking_code)

@section('content')
@include('host.partials.staff-page-styles')

@php
    $statusBadge = fn (string $status) => match ($status) {
        'available' => 'badge-green',
        'occupied' => 'badge-blue',
        'cleaning' => 'badge-amber',
        'maintenance' => 'badge-red',
        default => 'badge-gray',
    };
    $selected = (int) old('room_id', $booking->assigned_at ? 0 : $booking->room_id);
@endphp

<div class="staff-page">
    <h1>Phân phòng · {{ $booking->booking_code }}</h1>
    <p class="subtitle">
        <a href="{{ route('host.room-assignments.index') }}" style="color:#1C3557;">← Danh sách phân phòng</a>
        · <a href="{{ route('host.bookings.show', $booking) }}" style="color:#1C3557;">Chi tiết đặt phòng</a>
    </p>

    @if (session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    @if ($errors->any())
        <div class="alert alert-error">
            <strong>Chưa phân được phòng:</strong>
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="card">
        <h2>Thông tin đặt phòng</h2>
        <div class="summary-row"><span>Khách hàng</span><strong>{{ $booking->customerName() }} · {{ $booking->contact_phone }}</strong></div>
        <div class="summary-row"><span>Loại phòng</span><strong>{{ $booking->roomTypeLabel() }}</strong></div>
        <div class="summary-row"><span>Số lượng khách</span><strong>{{ $booking->guest_count }}</strong></div>
        <div class="summary-row"><span>Nhận phòng - trả phòng</span><strong>{{ $booking->check_in_date->format('d/m/Y') }} - {{ $booking->check_out_date->format('d/m/Y') }} ({{ $booking->nights() }} đêm)</strong></div>
        <div class="summary-row"><span>Trạng thái đặt phòng</span><strong>{{ $booking->displayStatusLabel() }}</strong></div>
        <div class="summary-row"><span>Phòng hiện tại</span><strong>{{ $booking->room ? $booking->room->room_code.' · '.$booking->room->room_name : '—' }}</strong></div>
        <div class="summary-row"><span>Trạng thái phân phòng</span><strong>
            {{ $booking->assignmentStatusLabel() }}
            @if ($booking->assigned_at)
                · {{ $booking->assigned_at->format('d/m/Y H:i') }} · {{ $booking->assignedBy?->full_name ?? '—' }}
            @endif
        </strong></div>
    </div>

    @if ($blockReason)
        <div class="alert alert-info">{{ $blockReason }}</div>
    @else
        <form method="POST" action="{{ route('host.room-assignments.store', $booking) }}" class="card" id="assign-form">
            @csrf
            <h2>Chọn phòng</h2>

            @unless ($hasSuitable)
                <div class="alert alert-warning">Hiện không có phòng nào đáp ứng yêu cầu của đặt phòng này (loại {{ mb_strtolower($booking->roomTypeLabel()) }}, {{ $booking->guest_count }} khách, {{ $booking->check_in_date->format('d/m') }} - {{ $booking->check_out_date->format('d/m') }}).</div>
            @endunless

            <div class="table-wrap">
                <table>
                    <thead><tr><th></th><th>Mã phòng</th><th>Tên phòng</th><th>Loại</th><th>Sức chứa</th><th>Trạng thái</th><th>Ghi chú</th></tr></thead>
                    <tbody>
                        @foreach ($candidates as ['room' => $room, 'problem' => $problem])
                            @php $isCurrent = $booking->assigned_at && $booking->room_id === $room->id; @endphp
                            <tr style="{{ $problem || $isCurrent ? 'opacity:.6;' : '' }}">
                                <td>
                                    <input type="radio" name="room_id" value="{{ $room->id }}" data-code="{{ $room->room_code }}"
                                           @checked($selected === $room->id) @disabled($problem || $isCurrent)>
                                </td>
                                <td style="font-weight:700;">{{ $room->room_code }}</td>
                                <td>{{ $room->room_name }}</td>
                                <td>{{ $room->typeLabel() }}</td>
                                <td>{{ $room->capacity }} khách</td>
                                <td><span class="badge {{ $statusBadge($room->status) }}">{{ $room->statusLabel() }}</span></td>
                                <td>
                                    @if ($isCurrent)
                                        <span class="muted">Phòng đang được phân</span>
                                    @elseif ($problem)
                                        <span style="color:#7A5A12;">{{ $problem }}</span>
                                    @elseif ($room->id === $booking->room_id)
                                        <span class="badge badge-blue">Phòng khách chọn khi đặt</span>
                                    @else
                                        <span style="color:#1F6B3A;">Phù hợp</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div style="margin-top:12px;">
                <label for="note">Ghi chú</label>
                <input type="text" id="note" name="note" class="form-control" value="{{ old('note') }}" maxlength="255" placeholder="VD: khách xin phòng tầng cao">
            </div>

            <div class="actions">
                <button type="submit" class="btn btn-primary" onclick="return confirmAssign()" @disabled(! $hasSuitable)>Xác nhận phân phòng</button>
                <a href="{{ route('host.room-assignments.index') }}" class="btn btn-light">Hủy</a>
            </div>
        </form>

        <script>
            function confirmAssign() {
                const chosen = document.querySelector('#assign-form input[name="room_id"]:checked');
                if (!chosen) {
                    alert('Vui lòng chọn phòng muốn phân bổ cho khách.');
                    return false;
                }
                return confirm('Phân phòng ' + chosen.dataset.code + ' cho đặt phòng {{ $booking->booking_code }}?');
            }
        </script>
    @endif

    <div class="card">
        <h2>Lịch sử phân phòng</h2>
        @if ($booking->roomAssignments->isEmpty())
            <p class="muted" style="margin:0;">Chưa phân phòng lần nào.</p>
        @else
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Thời gian</th><th>Phòng</th><th>Lễ tân</th><th>Ghi chú</th></tr></thead>
                    <tbody>
                        @foreach ($booking->roomAssignments as $assignment)
                            <tr>
                                <td style="white-space:nowrap;">{{ $assignment->assigned_at->format('d/m/Y H:i') }}</td>
                                <td>
                                    @if ($assignment->fromRoom && $assignment->from_room_id !== $assignment->room_id)
                                        {{ $assignment->fromRoom->room_code }} →
                                    @endif
                                    <strong>{{ $assignment->room?->room_code }}</strong>
                                </td>
                                <td>{{ $assignment->assignedBy?->full_name ?? '—' }}</td>
                                <td>{{ $assignment->note ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
@endsection
