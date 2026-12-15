@extends('errors.layout')

@section('code', '500')
@section('title', 'Hệ thống đang gặp sự cố')
@section('message', 'Đã có lỗi xảy ra phía máy chủ. Vui lòng thử lại sau ít phút.')

@section('actions')
    <a href="javascript:location.reload()" class="primary">Thử lại</a>
@endsection
