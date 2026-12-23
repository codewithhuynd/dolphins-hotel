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
    $selected = (int) old('room_id', 0);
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
            <h2>Chọn phòng loại {{ $booking->roomTypeLabel() }}</h2>
            <p class="muted" style="margin-top:0;">Chỉ hiển thị các phòng thuộc loại khách đã đặt. Phòng phù hợp được xếp lên đầu; phòng không phù hợp ghi rõ lý do và không chọn được.</p>

            @unless ($hasSuitable)
                <div class="alert alert-warning">Hiện không có phòng nào đáp ứng yêu cầu của đặt phòng này (loại {{ mb_strtolower($booking->roomTypeLabel()) }}, {{ $booking->guest_count }} khách, {{ $booking->check_in_date->format('d/m') }} - {{ $booking->check_out_date->format('d/m') }}).</div>
            @endunless

            <div class="table-wrap">
                <table>
                    <thead><tr><th></th><th>Mã phòng</th><th>Tầng</th><th>Trạng thái</th><th>Ghi chú phòng</th><th>Khách trước</th><th>Khách sau</th><th>Kết luận</th></tr></thead>
                    <tbody>
                        @foreach ($candidates as $candidate)
                            @php
                                ['room' => $room, 'problem' => $problem, 'is_current' => $isCurrent, 'previous' => $previous, 'next' => $next] = $candidate;
                            @endphp
                            <tr style="{{ $problem || $isCurrent ? 'opacity:.6;' : '' }}">
                                <td>
                                    <input type="radio" name="room_id" value="{{ $room->id }}" data-code="{{ $room->room_code }}"
                                           @checked($selected === $room->id) @disabled($problem || $isCurrent)>
                                </td>
                                <td style="font-weight:700;">{{ $room->room_code }}</td>
                                <td>{{ $room->floor }}</td>
                                <td><span class="badge {{ $statusBadge($room->status) }}">{{ $room->statusLabel() }}</span></td>
                                <td>{{ $room->note ?: '—' }}</td>
                                <td style="white-space:nowrap;">{{ $previous ? 'Khách trước: trả ngày '.$previous->check_out_date->format('d/m') : '—' }}</td>
                                <td style="white-space:nowrap;">{{ $next ? 'Khách sau: nhận ngày '.$next->check_in_date->format('d/m') : '—' }}</td>
                                <td>
                                    @if ($isCurrent)
                                        <span class="muted">Phòng đang được phân</span>
                                    @elseif ($problem)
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

            @if ($booking->assigned_at)
                <div style="margin-top:12px;">
                    <label for="reason">Lý do xếp lại phòng <span class="req">*</span></label>
                    <input type="text" id="reason" name="reason" class="form-control" value="{{ old('reason') }}" maxlength="255" placeholder="VD: phòng {{ $booking->room?->room_code }} cần bảo trì đột xuất">
                </div>
            @endif

            <div style="margin-top:12px;">
                <label for="note">Ghi chú</label>
                <input type="text" id="note" name="note" class="form-control" value="{{ old('note') }}" maxlength="255" placeholder="VD: khách xin phòng tầng cao">
            </div>

            <div class="actions">
                <button type="submit" class="btn btn-primary" onclick="return confirmAssign()" @disabled(! $hasSuitable)>Xác nhận phân phòng</button>
                <a href="{{ route('host.room-assignments.index') }}" class="btn btn-light">Hủy</a>
            </div>
        </form>

        @if ($suggestion)
            <form method="POST" action="{{ route('host.room-assignments.consolidate', $booking) }}" class="card" style="border-left:4px solid #D4BC8A;">
                @csrf
                <input type="hidden" name="move_booking_id" value="{{ $suggestion['move']->id }}">
                <input type="hidden" name="from_room_id" value="{{ $suggestion['from']->id }}">
                <input type="hidden" name="to_room_id" value="{{ $suggestion['to']->id }}">
                <h2>Gợi ý dồn phòng</h2>
                <p style="margin-top:0;">
                    Loại phòng {{ $booking->roomTypeLabel() }} vẫn còn chỗ trong thời gian này nhưng không phòng nào trống liền mạch.
                    Có thể chuyển đặt phòng <strong>{{ $suggestion['move']->booking_code }}</strong>
                    ({{ $suggestion['move']->check_in_date->format('d/m') }} - {{ $suggestion['move']->check_out_date->format('d/m') }})
                    từ phòng <strong>{{ $suggestion['from']->room_code }}</strong> sang phòng <strong>{{ $suggestion['to']->room_code }}</strong>,
                    rồi xếp phòng <strong>{{ $suggestion['from']->room_code }}</strong> cho đặt phòng {{ $booking->booking_code }}.
                </p>
                <div class="actions" style="margin-top:0;">
                    <button type="submit" class="btn btn-primary" onclick="return confirm('Áp dụng gợi ý dồn phòng? Cả hai đặt phòng sẽ được cập nhật cùng lúc.')">Áp dụng</button>
                </div>
            </form>
        @endif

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
                    <thead><tr><th>Thời gian</th><th>Thao tác</th><th>Phòng</th><th>Lễ tân</th><th>Lý do / ghi chú</th></tr></thead>
                    <tbody>
                        @foreach ($booking->roomAssignments as $assignment)
                            <tr>
                                <td style="white-space:nowrap;">{{ $assignment->assigned_at->format('d/m/Y H:i') }}</td>
                                <td>{{ $assignment->actionLabel() }}{{ $assignment->causeLabel() ? ' · '.$assignment->causeLabel() : '' }}</td>
                                <td>
                                    @if ($assignment->fromRoom && $assignment->from_room_id !== $assignment->room_id)
                                        {{ $assignment->fromRoom->room_code }} →
                                    @endif
                                    <strong>{{ $assignment->room?->room_code }}</strong>
                                </td>
                                <td>{{ $assignment->assignedBy?->full_name ?? '—' }}</td>
                                <td>{{ collect([$assignment->reason, $assignment->note])->filter()->implode(' · ') ?: '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
@endsection
