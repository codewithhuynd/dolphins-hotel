@extends('errors.layout')

@section('code', '403')
@section('title', 'Bạn không đủ quyền truy cập')
@section('message', filled($exception?->getMessage()) && $exception->getMessage() !== 'This action is unauthorized.'
    ? $exception->getMessage()
    : 'Tài khoản của bạn không có quyền sử dụng chức năng này. Nếu cần, vui lòng liên hệ chủ khách sạn.')

@section('actions')
    @auth
        <a href="{{ route(auth()->user()->homeRouteName()) }}" class="primary">Về trang của tôi</a>
    @else
        <a href="{{ route('login') }}" class="primary">Đăng nhập</a>
    @endauth
@endsection
