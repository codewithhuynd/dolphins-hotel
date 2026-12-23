@extends('host.layouts.app')

@section('title', 'Loại phòng')

@section('content')
@include('host.partials.staff-page-styles')

<div class="staff-page" style="max-width:1200px;">
    <div style="display:flex;justify-content:space-between;align-items:flex-end;gap:12px;flex-wrap:wrap;margin-bottom:16px;">
        <div>
            <h1>Loại phòng</h1>
            <p class="subtitle" style="margin:0;">Khách chọn loại phòng khi đặt; lễ tân xếp phòng cụ thể của loại đó.</p>
        </div>
        <div style="display:flex;gap:8px;">
            <a href="{{ route('host.rooms.index') }}" class="btn btn-light">Danh sách phòng</a>
            <a href="{{ route('host.room-types.create') }}" class="btn btn-primary">+ Thêm loại phòng</a>
        </div>
    </div>

    @if (session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if (session('error'))
        <div class="alert alert-error">{{ session('error') }}</div>
    @endif

    <div class="table-wrap">
        <table>
            <thead>
                <tr><th>Ảnh</th><th>Tên loại phòng</th><th class="money">Giá / đêm</th><th>Sức chứa</th><th>Số phòng</th><th>Đơn chưa hoàn tất</th><th>Trạng thái</th><th style="text-align:right;">Thao tác</th></tr>
            </thead>
            <tbody>
                @forelse ($roomTypes as $type)
                    <tr>
                        <td>
                            @if ($type->mainImage)
                                <img src="{{ asset('storage/'.$type->mainImage->image_path) }}" alt="" style="width:64px;height:44px;object-fit:cover;border-radius:6px;">
                            @else
                                <span class="muted">—</span>
                            @endif
                        </td>
                        <td style="font-weight:700;color:#1C3557;">{{ $type->name }}</td>
                        <td class="money">{{ number_format($type->price, 0, ',', '.') }} đ</td>
                        <td>{{ $type->capacity }} khách</td>
                        <td>{{ $type->rooms_count }}</td>
                        <td>{{ $type->active_bookings_count }}</td>
                        <td>
                            <span class="badge {{ $type->is_active ? 'badge-green' : 'badge-gray' }}">{{ $type->is_active ? 'Đang nhận đặt' : 'Ngừng nhận đặt' }}</span>
                        </td>
                        <td style="text-align:right;white-space:nowrap;">
                            <a href="{{ route('host.room-types.edit', $type) }}" class="badge badge-amber" style="text-decoration:none;">Sửa</a>
                            <form method="POST" action="{{ route('host.room-types.destroy', $type) }}" style="display:inline;">
                                @csrf @method('DELETE')
                                <button onclick="return confirm('Xóa loại phòng {{ $type->name }}?')" class="badge badge-red" style="border:none;cursor:pointer;">Xóa</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="muted">Chưa có loại phòng nào.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
