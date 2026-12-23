@extends('host.layouts.app')

@section('title', 'Thêm loại phòng')

@section('content')
@include('host.partials.staff-page-styles')

<div class="staff-page">
    <h1>Thêm loại phòng</h1>
    <p class="subtitle"><a href="{{ route('host.room-types.index') }}" style="color:#1C3557;">← Danh sách loại phòng</a></p>

    @if (session('error'))
        <div class="alert alert-error">{{ session('error') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert alert-error">Vui lòng kiểm tra lại thông tin bên dưới.</div>
    @endif

    <form method="POST" action="{{ route('host.room-types.store') }}" enctype="multipart/form-data" class="card">
        @csrf
        @include('host.room-types._form')
        <div class="actions">
            <a href="{{ route('host.room-types.index') }}" class="btn btn-light">Hủy</a>
            <button type="submit" class="btn btn-primary">Lưu loại phòng</button>
        </div>
    </form>
</div>
@endsection
