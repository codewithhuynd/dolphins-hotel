@extends('host.layouts.app')

@section('title', 'Thêm phòng')

@section('content')
@include('host.partials.staff-page-styles')

<div class="staff-page">
    <h1>Thêm phòng</h1>
    <p class="subtitle"><a href="{{ route('host.rooms.index') }}" style="color:#1C3557;">← Danh sách phòng</a></p>

    @if ($errors->any())
        <div class="alert alert-error">Vui lòng kiểm tra lại thông tin bên dưới.</div>
    @endif

    <form method="POST" action="{{ route('host.rooms.store') }}" class="card">
        @csrf
        @include('host.rooms._form')
        <div class="actions">
            <a href="{{ route('host.rooms.index') }}" class="btn btn-light">Hủy</a>
            <button type="submit" class="btn btn-primary">Lưu phòng</button>
        </div>
    </form>
</div>
@endsection
