@extends('host.layouts.app')

@section('title', 'Chỉnh sửa phòng')

@section('content')
@include('host.partials.staff-page-styles')

<div class="staff-page">
    <h1>Chỉnh sửa phòng {{ $room->room_code }}</h1>
    <p class="subtitle"><a href="{{ route('host.rooms.index') }}" style="color:#1C3557;">← Danh sách phòng</a></p>

    @if (session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert alert-error">
            <strong>Vui lòng kiểm tra lại thông tin:</strong>
            <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <form method="POST" action="{{ route('host.rooms.update', $room) }}" class="card">
        @csrf
        @method('PUT')
        @include('host.rooms._form', ['room' => $room])
        <div class="actions">
            <a href="{{ route('host.rooms.index') }}" class="btn btn-light">Hủy</a>
            <button type="submit" class="btn btn-primary">Cập nhật</button>
        </div>
    </form>
</div>
@endsection
