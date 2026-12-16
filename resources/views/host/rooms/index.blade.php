@extends('host.layouts.app')

@section('title', 'Quản lý phòng')

@section('content')

<div style="max-width:1280px;margin:0 auto;font-family: inherit;color:#23272E;">

    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:24px;">

        <div>
            <p style="font-size:12px;color:#1F6B3A;font-weight:700;margin-bottom:6px;">
                Quản lý khách sạn
            </p>
            <h1 style="font-size:28px;font-weight:800;color:#1C3557;margin:0;">
                Danh sách phòng
            </h1>
        </div>

        @if (auth()->user()->isHost())
        <a href="{{ route('host.rooms.create') }}"
           style="background:#1C3557;color:white;text-decoration:none;padding:10px 14px;border-radius:8px;font-weight:700;font-size:13px;">
            + Thêm phòng
        </a>
        @endif

    </div>

    @if(session('success'))
        <div style="padding:14px 16px;background:#EEF6F0;border-left:4px solid #1F6B3A;border-radius:8px;margin-bottom:18px;color:#1F6B3A;font-weight:600;">
            {{ session('success') }}
        </div>
    @endif

    @if(session('error'))
        <div style="padding:14px 16px;background:#FBF0EE;border-left:4px solid #A3302A;border-radius:8px;margin-bottom:18px;color:#8A2722;font-weight:600;">
            {{ session('error') }}
        </div>
    @endif

    @if($errors->any())
        <div style="padding:14px 16px;background:#FBF0EE;border-left:4px solid #A3302A;border-radius:8px;margin-bottom:18px;color:#8A2722;font-weight:600;">
            {{ $errors->first() }}
        </div>
    @endif

    <div style="background:#fff;border:1px solid #E3E2DC;border-radius:12px;overflow:hidden;">

        <table style="width:100%;border-collapse:collapse;min-width:900px;">

            <thead>
                <tr style="background:#1C3557;color:#fff;">
                    <th style="padding:14px;text-align:left;">ID</th>
                    <th style="padding:14px;text-align:left;">Mã phòng</th>
                    <th style="padding:14px;text-align:left;">Tên phòng</th>
                    <th style="padding:14px;text-align:left;">Giá</th>
                    <th style="padding:14px;text-align:left;">Sức chứa</th>
                    <th style="padding:14px;text-align:left;">Trạng thái</th>
                    <th style="padding:14px;text-align:right;">Thao tác</th>
                </tr>
            </thead>

            <tbody>

                @foreach($rooms as $room)

                @php
                    $statusText = $room->statusLabel();
                    [$statusBg, $statusColor] = match ($room->status) {
                        'available' => ['#E3F1E7', '#1F6B3A'],
                        'occupied' => ['#E4EAF2', '#142844'],
                        'cleaning' => ['#FBF0D9', '#7A5A12'],
                        'maintenance' => ['#FBE7E5', '#8A2722'],
                        default => ['#E3E2DC', '#3F4651'],
                    };
                @endphp

                <tr style="border-bottom:1px solid #F3F1EA;">

                    <td style="padding:14px;color:#5A626E;">#{{ $room->id }}</td>

                    <td style="padding:14px;font-weight:700;color:#1C3557;">
                        {{ $room->room_code }}
                    </td>

                    <td style="padding:14px;font-weight:700;">
                        {{ $room->room_name }}
                    </td>

                    <td style="padding:14px;color:#1F6B3A;font-weight:700;">
                        {{ number_format($room->price) }} VNĐ
                    </td>

                    <td style="padding:14px;">
                        {{ $room->capacity }} người
                    </td>

                    <td style="padding:14px;">
                        <span style="background:{{ $statusBg }};color:{{ $statusColor }};padding:6px 10px;border-radius:999px;font-size:12px;font-weight:700;">
                            {{ $statusText }}
                        </span>
                    </td>

                    <td style="padding:14px;text-align:right;white-space:nowrap;">

                        @if(in_array($room->status, ['cleaning', 'maintenance'], true))
                        <form method="POST" action="{{ route('host.rooms.available', $room) }}" style="display:inline;">
                            @csrf
                            <button type="submit" style="background:#E3F1E7;color:#1F6B3A;border:none;padding:6px 10px;border-radius:8px;font-weight:700;font-size:12px;cursor:pointer;">
                                Đánh dấu sẵn sàng
                            </button>
                        </form>
                        @endif

                        <a href="{{ route('host.room-status.show', $room) }}"
                           style="background:#E4EAF2;color:#142844;padding:6px 10px;border-radius:8px;text-decoration:none;font-weight:700;font-size:12px;margin-left:6px;">
                            Trạng thái
                        </a>

                        @if (auth()->user()->isHost())
                        <a href="{{ route('host.rooms.edit', $room) }}"
                           style="background:#FBF6EC;color:#7A5A12;padding:6px 10px;border-radius:8px;text-decoration:none;font-weight:700;font-size:12px;">
                            Sửa
                        </a>

                        <form method="POST" action="{{ route('host.rooms.destroy', $room) }}" style="display:inline;">
                            @csrf @method('DELETE')

                            <button onclick="return confirm('Xóa phòng?')"
                                style="margin-left:6px;background:#FBF0EE;color:#A3302A;border:none;padding:6px 10px;border-radius:8px;font-weight:700;font-size:12px;cursor:pointer;">
                                Xóa
                            </button>

                        </form>
                        @endif

                    </td>

                </tr>

                @endforeach

            </tbody>

        </table>

    </div>

</div>

@endsection
