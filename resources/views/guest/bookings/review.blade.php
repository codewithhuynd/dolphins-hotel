@extends('layouts.guest')

@section('title')
Xem lại đặt phòng - {{ $roomType->name }}
@endsection

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/pages/guest-bookings-create.css') }}">
@endpush

@section('content')
@php
    $checkIn = \Illuminate\Support\Carbon::parse($data['check_in_date']);
    $checkOut = \Illuminate\Support\Carbon::parse($data['check_out_date']);
    $percent = rtrim(rtrim(number_format($quote->depositPercent, 2), '0'), '.');
@endphp

<div class="main-wrapper">
    <div class="luxury-card form-card max-w-3xl mx-auto">

        <div class="section-tag">
            <span></span>
            Bước cuối: kiểm tra thông tin
        </div>

        <h1 class="font-serif-luxury form-title">Xem lại đặt phòng</h1>

        <p class="text-muted mb-8">
            Vui lòng kiểm tra kỹ. Đơn đặt phòng <strong>chỉ được tạo khi bạn bấm "Đặt phòng và thanh toán"</strong>.
        </p>

        <div class="grid sm:grid-cols-2 gap-4 mb-8 text-sm">
            <div class="meta-box"><span class="text-muted">Loại phòng</span><strong class="text-charcoal">{{ $roomType->name }}</strong></div>
            <div class="meta-box"><span class="text-muted">Số khách</span><strong class="text-charcoal">{{ $data['guest_count'] }} / tối đa {{ $roomType->capacity }}</strong></div>
            <div class="meta-box"><span class="text-muted">Nhận phòng</span><strong class="text-charcoal">{{ $checkIn->format('d/m/Y') }}</strong></div>
            <div class="meta-box"><span class="text-muted">Trả phòng</span><strong class="text-charcoal">{{ $checkOut->format('d/m/Y') }}</strong></div>
            <div class="meta-box"><span class="text-muted">Người liên hệ</span><strong class="text-charcoal">{{ $data['contact_name'] }}</strong></div>
            <div class="meta-box"><span class="text-muted">Số điện thoại</span><strong class="text-charcoal">{{ $data['contact_phone'] }}</strong></div>
            @if($data['contact_email'])
                <div class="meta-box sm:col-span-2"><span class="text-muted">Email liên hệ</span><strong class="text-charcoal">{{ $data['contact_email'] }}</strong></div>
            @endif
            @if(! empty($data['note']))
                <div class="meta-box sm:col-span-2"><span class="text-muted">Ghi chú</span><strong class="text-charcoal text-right">{{ $data['note'] }}</strong></div>
            @endif
        </div>

        <div class="estimate-box mb-8">
            <p class="text-xs uppercase tracking-[0.2em] text-muted font-bold mb-4">Chi phí dự kiến</p>

            <div class="space-y-2 text-sm">
                <div class="flex justify-between">
                    <span class="text-muted">{{ number_format($quote->roomPrice) }} VND x {{ $quote->nights }} đêm</span>
                    <strong class="text-charcoal">{{ number_format($quote->totalPrice) }} VND</strong>
                </div>
                <div class="flex justify-between">
                    <span class="text-muted">Tiền đặt cọc ({{ $percent }}%)</span>
                    <strong class="text-ok">{{ number_format($quote->depositAmount) }} VND</strong>
                </div>
                <div class="flex justify-between">
                    <span class="text-muted">Còn lại (thanh toán sau khi trả phòng)</span>
                    <strong class="text-charcoal">{{ number_format($quote->remainingAmount()) }} VND</strong>
                </div>
            </div>

            <div class="flex justify-between items-end border-t border-line mt-4 pt-4">
                <span class="font-semibold text-slate-700">Tổng cộng</span>
                <span class="estimate-total">{{ number_format($quote->totalPrice) }} VND</span>
            </div>
        </div>

        <div class="mb-8 rounded-2xl border border-line bg-navy-soft p-4 text-sm text-navy leading-6">
            <i class="fa-solid fa-circle-info mr-1"></i>
            Bấm <strong>Đặt phòng và thanh toán</strong>, bạn được chuyển sang cổng <strong>VNPay</strong> để thanh toán tiền cọc.
            Phòng được giữ trong <strong>{{ config('hotel.online_payment_hold_minutes', 15) }} phút</strong>; thanh toán thành công thì đơn
            <strong>tự động được xác nhận</strong>, quá hạn chưa thanh toán thì đơn tự hủy.
        </div>

        <form method="POST" action="{{ route('guest.bookings.store', $roomType) }}">
            @csrf
            @foreach(['check_in_date', 'check_out_date', 'guest_count', 'contact_name', 'contact_phone', 'contact_email', 'note'] as $field)
                <input type="hidden" name="{{ $field }}" value="{{ $data[$field] ?? '' }}">
            @endforeach

            <div class="pt-4 border-t border-line flex flex-col sm:flex-row gap-4 justify-between">
                <button type="submit" name="action" value="edit"
                        class="h-[58px] px-8 rounded-2xl border border-line bg-white hover:bg-ivory flex items-center justify-center gap-2 font-semibold text-slate-700 transition">
                    <i class="fa-solid fa-pen"></i>
                    Sửa thông tin
                </button>

                <button type="submit" name="action" value="confirm" class="submit-btn btn-shimmer">
                    <i class="fa-solid fa-credit-card mr-2"></i>
                    Đặt phòng và thanh toán
                </button>
            </div>
        </form>

    </div>
</div>
@endsection
