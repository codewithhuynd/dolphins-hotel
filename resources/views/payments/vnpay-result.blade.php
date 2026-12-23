@extends('layouts.guest')

@section('title', 'Kết quả thanh toán VNPay - Dolphins Luxury')

@section('content')
@php
    $code = $result['code'];
    [$icon, $tone, $heading] = match (true) {
        $result['paid'] && $booking?->hasStatus(\App\Enums\BookingStatus::Cancelled) => ['fa-circle-exclamation', 'wait', 'Đã nhận tiền – đơn đã hủy'],
        $result['paid'] => ['fa-circle-check', 'ok', 'Thanh toán thành công'],
        $code === \App\Services\VnpayService::RESULT_INVALID_SIGNATURE => ['fa-shield-halved', 'bad', 'Không xác thực được kết quả'],
        $code === \App\Services\VnpayService::RESULT_INVALID_AMOUNT => ['fa-triangle-exclamation', 'bad', 'Số tiền không khớp'],
        $code === \App\Services\VnpayService::RESULT_NOT_FOUND => ['fa-triangle-exclamation', 'bad', 'Không tìm thấy giao dịch'],
        default => ['fa-circle-xmark', 'bad', 'Thanh toán chưa thành công'],
    };
    $toneClass = match ($tone) {
        'ok' => 'bg-ok-soft border-ok-line text-ok',
        'wait' => 'bg-wait-soft border-amber-500/20 text-wait',
        default => 'bg-red-50 border-red-200 text-red-700',
    };
@endphp

<div class="max-w-3xl mx-auto px-4 md:px-8 py-10">
    <div class="rounded-3xl border p-6 mb-6 flex items-start gap-4 {{ $toneClass }}">
        <i class="fa-solid {{ $icon }} text-3xl mt-1"></i>
        <div>
            <h1 class="font-serif-luxury text-2xl md:text-3xl font-semibold">{{ $heading }}</h1>
            <p class="mt-1 text-sm">{{ $result['message'] }}</p>
            @if(! $result['paid'] && $responseCode === '24')
                <p class="mt-1 text-sm">Bạn đã hủy giao dịch trên cổng VNPay.</p>
            @endif
        </div>
    </div>

    @if($booking)
        <section class="luxury-card rounded-3xl p-6 mb-6">
            <div class="flex flex-wrap justify-between gap-3 mb-4">
                <div>
                    <p class="text-xs uppercase tracking-wider text-muted">Mã đặt phòng</p>
                    <p class="text-xl font-bold text-navy">{{ $booking->booking_code }}</p>
                </div>
                <div class="text-right">
                    <p class="text-xs uppercase tracking-wider text-muted">Trạng thái đơn</p>
                    <p class="font-bold text-navy">{{ $booking->displayStatusLabel() }}</p>
                </div>
            </div>
            <p class="text-sm text-charcoal mb-4">
                {{ $booking->roomTypeLabel() }} · {{ $booking->check_in_date->format('d/m/Y') }} – {{ $booking->check_out_date->format('d/m/Y') }}
                · {{ $booking->guest_count }} khách
            </p>

            <x-payment-summary :booking="$booking" />

            <div class="mt-5 flex flex-wrap gap-3">
                @if($canRetry && auth()->id() === $booking->user_id)
                    <form method="POST" action="{{ route('guest.bookings.pay', $booking) }}">
                        @csrf
                        <button type="submit" class="rounded-xl bg-navy px-5 py-2.5 text-sm font-semibold text-white hover:bg-navy-dark">
                            Thanh toán lại
                        </button>
                    </form>
                @endif
                @auth
                    @if(auth()->id() === $booking->user_id)
                        <a href="{{ route('guest.bookings.show', $booking) }}" class="rounded-xl border border-line px-5 py-2.5 text-sm font-semibold text-charcoal hover:bg-sand">
                            Xem chi tiết đơn
                        </a>
                    @endif
                @endauth
                <a href="{{ route('home') }}" class="rounded-xl border border-line px-5 py-2.5 text-sm font-semibold text-charcoal hover:bg-sand">Về trang chủ</a>
            </div>
        </section>
    @else
        <a href="{{ route('home') }}" class="rounded-xl border border-line px-5 py-2.5 text-sm font-semibold text-charcoal hover:bg-sand">Về trang chủ</a>
    @endif
</div>
@endsection
