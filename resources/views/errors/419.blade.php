@extends('errors.layout')

@section('code', '419')
@section('title', 'Phiên làm việc đã hết hạn')
@section('message', 'Trang đã mở quá lâu nên phiên làm việc hết hạn. Vui lòng tải lại trang và thực hiện lại.')

@section('actions')
    <a href="{{ url()->previous() }}" class="primary">Quay lại</a>
@endsection
