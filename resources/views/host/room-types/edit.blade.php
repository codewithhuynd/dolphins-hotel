@extends('host.layouts.app')

@section('title', 'Sửa loại phòng')

@section('content')
@include('host.partials.staff-page-styles')

<div class="staff-page">
    <h1>Loại phòng · {{ $roomType->name }}</h1>
    <p class="subtitle"><a href="{{ route('host.room-types.index') }}" style="color:#1C3557;">← Danh sách loại phòng</a></p>

    @if (session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if (session('error'))
        <div class="alert alert-error">{{ session('error') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert alert-error">
            <strong>Vui lòng kiểm tra lại thông tin:</strong>
            <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <form method="POST" action="{{ route('host.room-types.update', $roomType) }}" enctype="multipart/form-data" class="card">
        @csrf
        @method('PUT')
        @include('host.room-types._form', ['roomType' => $roomType])
        <div class="actions">
            <a href="{{ route('host.room-types.index') }}" class="btn btn-light">Hủy</a>
            <button type="submit" class="btn btn-primary">Cập nhật</button>
        </div>
    </form>

    <div class="card">
        <h2>Ảnh loại phòng</h2>
        @if ($roomType->images->isEmpty())
            <p class="muted" style="margin:0;">Chưa có ảnh.</p>
        @else
            <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(160px,1fr));gap:12px;">
                @foreach ($roomType->images as $image)
                    <div style="border:1px solid #E3E2DC;border-radius:10px;overflow:hidden;">
                        <img src="{{ asset('storage/'.$image->image_path) }}" alt="" style="width:100%;height:110px;object-fit:cover;display:block;">
                        <div style="padding:8px;display:flex;gap:6px;justify-content:space-between;align-items:center;">
                            @if ($image->is_main)
                                <span class="badge badge-green">Ảnh chính</span>
                            @else
                                <form method="POST" action="{{ route('host.room-type-images.main', $image) }}">
                                    @csrf
                                    <button class="badge badge-blue" style="border:none;cursor:pointer;">Đặt làm ảnh chính</button>
                                </form>
                            @endif
                            <form method="POST" action="{{ route('host.room-type-images.destroy', $image) }}">
                                @csrf @method('DELETE')
                                <button class="badge badge-red" style="border:none;cursor:pointer;" onclick="return confirm('Xóa ảnh này?')">Xóa</button>
                            </form>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    <div class="card">
        <h2>Phòng thuộc loại này ({{ $roomType->rooms->count() }})</h2>
        @if ($roomType->rooms->isEmpty())
            <p class="muted" style="margin:0;">Chưa có phòng nào. <a href="{{ route('host.rooms.create') }}">Thêm phòng</a></p>
        @else
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Mã phòng</th><th>Tầng</th><th>Trạng thái</th><th>Ghi chú</th></tr></thead>
                    <tbody>
                        @foreach ($roomType->rooms as $room)
                            <tr>
                                <td style="font-weight:700;"><a href="{{ route('host.rooms.edit', $room) }}" style="color:#1C3557;">{{ $room->room_code }}</a></td>
                                <td>{{ $room->floor }}</td>
                                <td>{{ $room->statusLabel() }}</td>
                                <td>{{ $room->note ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
@endsection
