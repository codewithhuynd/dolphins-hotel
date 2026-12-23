@extends('host.layouts.app')

@section('title', 'Trạng thái phòng')

@section('content')
@include('host.partials.staff-page-styles')

@php
    $badge = fn (string $status) => match ($status) {
        'available' => 'badge-green',
        'occupied' => 'badge-blue',
        'cleaning' => 'badge-amber',
        'maintenance' => 'badge-red',
        default => 'badge-gray',
    };
@endphp

<div class="staff-page" style="max-width:1150px;">
    <h1>Trạng thái phòng</h1>
    <p class="subtitle">Theo dõi tình trạng sử dụng của từng phòng và cập nhật khi dọn xong, bảo trì...</p>

    @if (session('error'))
        <div class="alert alert-error">{{ session('error') }}</div>
    @endif

    <div class="stats" style="margin-bottom:16px;">
        @foreach (\App\Enums\RoomStatus::cases() as $status)
            <a href="{{ route('host.room-status.index', ['status' => $status->value]) }}" class="stat" style="text-decoration:none;color:inherit;{{ request('status') === $status->value ? 'outline:2px solid #1C3557;' : '' }}">
                <span>{{ $status->label() }}</span>
                <strong>{{ $counts[$status->value] ?? 0 }}</strong>
            </a>
        @endforeach
    </div>

    <form method="GET" action="{{ route('host.room-status.index') }}" class="card" style="display:flex;gap:12px;flex-wrap:wrap;align-items:flex-end;padding:16px;">
        <div style="flex:1 1 280px;">
            <label for="q">Tìm phòng</label>
            <input type="search" id="q" name="q" class="form-control" value="{{ request('q') }}" placeholder="Mã phòng hoặc tên phòng">
        </div>
        <div style="flex:0 1 200px;">
            <label for="status">Trạng thái</label>
            <select id="status" name="status" class="form-control">
                <option value="">Tất cả</option>
                @foreach (\App\Enums\RoomStatus::cases() as $status)
                    <option value="{{ $status->value }}" @selected(request('status') === $status->value)>{{ $status->label() }}</option>
                @endforeach
            </select>
        </div>
        <button type="submit" class="btn btn-primary"><i class="fa-solid fa-magnifying-glass"></i> Tìm</button>
        @if (request()->filled('q') || request()->filled('status'))
            <a href="{{ route('host.room-status.index') }}" class="btn btn-light">Xoá lọc</a>
        @endif
    </form>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Mã phòng</th>
                    <th>Tầng</th>
                    <th>Loại phòng</th>
                    <th>Trạng thái</th>
                    <th>Khách đang ở / đặt phòng kế tiếp</th>
                    <th>Cập nhật lần cuối</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($rooms as $room)
                    @php
                        $stay = $room->bookings->firstWhere('status', 'checked_in');
                        $next = $room->bookings->where('status', '!=', 'checked_in')->first();
                    @endphp
                    <tr>
                        <td style="font-weight:700;">{{ $room->room_code }}</td>
                        <td>{{ $room->floor }}</td>
                        <td>{{ $room->room_name }} <div class="muted">{{ $room->capacity }} khách{{ $room->note ? " · ".$room->note : "" }}</div></td>
                        <td><span class="badge {{ $badge($room->status) }}">{{ $room->statusLabel() }}</span></td>
                        <td>
                            @if ($stay)
                                {{ $stay->customerName() }} <div class="muted">{{ $stay->booking_code }} · trả phòng {{ $stay->check_out_date->format('d/m/Y') }}</div>
                                @if ($stay->isOverdueStay()) <div style="color:#8A2722;font-weight:700;font-size:.85rem;">Quá hạn trả phòng</div> @endif
                            @elseif ($next)
                                <span class="muted">Kế tiếp: {{ $next->booking_code }} · {{ $next->check_in_date->format('d/m/Y') }}</span>
                            @else
                                <span class="muted">—</span>
                            @endif
                        </td>
                        <td style="white-space:nowrap;">
                            @if ($room->status_changed_at)
                                {{ $room->status_changed_at->format('d/m/Y H:i') }}
                                <div class="muted">{{ $room->statusChangedBy?->full_name ?? 'Hệ thống' }}</div>
                            @else
                                <span class="muted">—</span>
                            @endif
                        </td>
                        <td style="text-align:right;">
                            <a href="{{ route('host.room-status.show', $room) }}" class="btn btn-primary" style="padding:7px 12px;font-size:.85rem;">Cập nhật</a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" style="text-align:center;padding:36px;color:#5A626E;">
                            <i class="fa-solid fa-magnifying-glass" style="display:block;font-size:22px;color:#5A626E;margin-bottom:8px;"></i>
                            {{ $notFoundMessage ?? 'Không có phòng nào ở trạng thái này.' }}
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
