@extends('host.layouts.app')

@section('title', 'Quản lý phòng')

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
@endphp

<div class="staff-page" style="max-width:1200px;">
    <div style="display:flex;justify-content:space-between;align-items:flex-end;gap:12px;flex-wrap:wrap;margin-bottom:16px;">
        <div>
            <h1>Danh sách phòng</h1>
            <p class="subtitle" style="margin:0;">{{ $rooms->count() }} phòng · {{ $floors->count() }} tầng · {{ $roomTypeCount }} loại phòng. Giá và sức chứa lấy theo loại phòng.</p>
        </div>
        @if (auth()->user()->isHost())
            <div style="display:flex;gap:8px;">
                <a href="{{ route('host.room-types.index') }}" class="btn btn-light">Loại phòng</a>
                <a href="{{ route('host.rooms.create') }}" class="btn btn-primary">+ Thêm phòng</a>
            </div>
        @endif
    </div>

    @if (session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if (session('error'))
        <div class="alert alert-error">{{ session('error') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert alert-error">{{ $errors->first() }}</div>
    @endif

    @forelse ($floors as $floor => $floorRooms)
        <h2 style="font-size:1.05rem;color:#1C3557;margin:18px 0 8px;">Tầng {{ $floor }} <span class="muted">({{ $floorRooms->count() }} phòng)</span></h2>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr><th>Mã phòng</th><th>Loại phòng</th><th class="money">Giá / đêm</th><th>Sức chứa</th><th>Trạng thái</th><th>Ghi chú</th><th style="text-align:right;">Thao tác</th></tr>
                </thead>
                <tbody>
                    @foreach ($floorRooms as $room)
                        <tr>
                            <td style="font-weight:700;color:#1C3557;">{{ $room->room_code }}</td>
                            <td>{{ $room->roomType?->name ?? '—' }}</td>
                            <td class="money">{{ number_format($room->price, 0, ',', '.') }} đ</td>
                            <td>{{ $room->capacity }} khách</td>
                            <td><span class="badge {{ $statusBadge($room->status) }}">{{ $room->statusLabel() }}</span></td>
                            <td>{{ $room->note ?? '—' }}</td>
                            <td style="text-align:right;white-space:nowrap;">
                                @if (in_array($room->status, ['cleaning', 'maintenance'], true))
                                    <form method="POST" action="{{ route('host.rooms.available', $room) }}" style="display:inline;">
                                        @csrf
                                        <button type="submit" class="badge badge-green" style="border:none;cursor:pointer;">Đánh dấu sẵn sàng</button>
                                    </form>
                                @endif
                                <a href="{{ route('host.room-status.show', $room) }}" class="badge badge-blue" style="text-decoration:none;">Trạng thái</a>
                                @if (auth()->user()->isHost())
                                    <a href="{{ route('host.rooms.edit', $room) }}" class="badge badge-amber" style="text-decoration:none;">Sửa</a>
                                    <form method="POST" action="{{ route('host.rooms.destroy', $room) }}" style="display:inline;">
                                        @csrf @method('DELETE')
                                        <button onclick="return confirm('Xóa phòng {{ $room->room_code }}?')" class="badge badge-red" style="border:none;cursor:pointer;">Xóa</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @empty
        <div class="card"><p class="muted" style="margin:0;">Chưa có phòng nào.</p></div>
    @endforelse
</div>
@endsection
