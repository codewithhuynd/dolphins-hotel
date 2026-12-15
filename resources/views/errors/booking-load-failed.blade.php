@extends('errors.layout')

@section('code', '503')
@section('title', 'Không thể tải thông tin đặt phòng')
@section('message', 'Hệ thống tạm thời không lấy được dữ liệu đặt phòng. Vui lòng thử lại sau giây lát.')

@section('actions')
    <a href="{{ $retryUrl }}" class="primary">Thử lại</a>
    <a href="{{ $backUrl }}" class="secondary">Quay lại</a>
@endsection
