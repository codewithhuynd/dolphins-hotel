@extends('errors.layout')

@section('code', '429')
@section('title', 'Bạn thao tác quá nhiều lần')
@section('message', 'Để bảo vệ tài khoản, hệ thống tạm khoá thao tác này. Vui lòng chờ ít phút rồi thử lại.')

@section('actions')
    <a href="{{ url()->previous() }}" class="primary">Quay lại</a>
@endsection
