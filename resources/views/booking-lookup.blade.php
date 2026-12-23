@extends('layouts.guest')

@section('title', 'Tra cứu đặt phòng - Dolphins Luxury')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/pages/guest-bookings-index.css') }}">
@endpush

@section('content')
<div class="max-w-4xl mx-auto px-4 md:px-8 py-8">

    <div class="mb-8">
        <div class="flex items-center gap-2 mb-2">
            <span class="h-px w-6 bg-navy"></span>
            <span class="text-xs uppercase tracking-[0.25em] text-gold-text font-semibold">Không cần tài khoản</span>
        </div>
        <h1 class="font-serif-luxury text-3xl md:text-4xl text-navy font-semibold">Tra cứu đặt phòng</h1>
        <p class="text-muted text-sm mt-2">Nhập mã đặt phòng (lễ tân đã gửi cho bạn) và số điện thoại bạn đã dùng khi đặt phòng.</p>
    </div>

    <form method="POST" action="{{ route('booking-lookup.search') }}" class="luxury-card rounded-3xl p-6 mb-8">
        @csrf
        <div class="grid md:grid-cols-[1fr_1fr_auto] gap-4 items-end">
            <div>
                <label for="booking_code" class="block text-xs uppercase tracking-wider text-muted mb-2">Mã đặt phòng</label>
                <input type="text" id="booking_code" name="booking_code" maxlength="30" autocomplete="off"
                       value="{{ old('booking_code', $prefillCode) }}" placeholder="BK-XXXXXXXX"
                       class="glass-input w-full rounded-xl px-4 py-3 text-sm uppercase">
            </div>
            <div>
                <label for="phone" class="block text-xs uppercase tracking-wider text-muted mb-2">Số điện thoại</label>
                <input type="tel" id="phone" name="phone" maxlength="20" autocomplete="tel"
                       value="{{ old('phone') }}" placeholder="0901234567"
                       class="glass-input w-full rounded-xl px-4 py-3 text-sm">
            </div>
            <button type="submit" class="rounded-xl bg-navy px-6 py-3 text-sm font-semibold text-white hover:bg-navy-dark">
                <i class="fa-solid fa-magnifying-glass mr-1"></i> Tra cứu
            </button>
        </div>
        @if ($errors->any())
            <p class="field-error mt-3">{{ $errors->first() }}</p>
        @endif
    </form>

    @if ($booking)
        @php
            $status = \App\Enums\BookingStatus::tryFrom($booking->status);
            $paid = $booking->paidAmount();
            $remaining = $booking->remainingToPay();
            $deposit = $booking->depositPayment;
            $needsDeposit = $booking->status === 'awaiting_deposit' && $deposit && ! $deposit->isPaid();
        @endphp

        <div class="luxury-card rounded-3xl p-6 mb-6">
            <div class="flex flex-col md:flex-row md:items-center gap-3 mb-3">
                <h2 class="font-serif-luxury text-3xl text-navy font-semibold">{{ $booking->booking_code }}</h2>
                <span class="md:ml-auto text-sm font-bold px-4 py-2 rounded-xl border border-ok-line text-ok self-start">
                    {{ $booking->displayStatusLabel() }}
                </span>
            </div>
            <p class="text-charcoal text-sm">{{ $status?->guestHint() }}</p>
        </div>

        <div class="grid gap-6 md:grid-cols-2">
            <section class="luxury-card rounded-3xl p-6 text-sm">
                <h3 class="text-sm uppercase tracking-wider text-navy font-bold mb-4">Thông tin lưu trú</h3>
                <dl class="space-y-3">
                    <div class="flex justify-between gap-4"><dt class="text-muted">Khách</dt><dd class="text-navy font-semibold">{{ $booking->contact_name }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-muted">Phòng</dt><dd class="text-navy font-semibold">{{ $booking->roomTypeLabel() }} · {{ $booking->roomLabel() }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-muted">Nhận phòng</dt><dd class="text-navy font-semibold">{{ $booking->check_in_date->format('d/m/Y') }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-muted">Trả phòng</dt><dd class="text-navy font-semibold">{{ $booking->check_out_date->format('d/m/Y') }} ({{ $booking->nights() }} đêm)</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-muted">Số khách</dt><dd class="text-navy font-semibold">{{ $booking->guest_count }}</dd></div>
                </dl>
            </section>

            <section class="luxury-card rounded-3xl p-6 text-sm">
                <h3 class="text-sm uppercase tracking-wider text-navy font-bold mb-4">Thanh toán</h3>
                <dl class="space-y-3">
                    <div class="flex justify-between gap-4"><dt class="text-muted">Tổng tiền</dt><dd class="text-navy font-semibold">{{ number_format($booking->grandTotal()) }} VND</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-muted">Tiền đặt cọc</dt><dd class="text-navy font-semibold">{{ number_format($booking->deposit_amount) }} VND</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-muted">Đã thanh toán</dt><dd class="text-ok font-semibold">{{ number_format($paid) }} VND</dd></div>
                    <div class="flex justify-between gap-4 border-t border-line pt-3"><dt class="text-charcoal font-semibold">Còn phải thanh toán</dt><dd class="text-xl font-black text-ok">{{ number_format($remaining) }} VND</dd></div>
                    @if ($needsDeposit)
                        <div class="flex justify-between gap-4"><dt class="text-muted">Hạn chót đặt cọc</dt><dd class="text-red-700 font-semibold">{{ $deposit->deposit_deadline?->format('H:i d/m/Y') }}</dd></div>
                    @endif
                </dl>
            </section>
        </div>

        @if ($needsDeposit)
            <section class="luxury-card rounded-3xl p-6 mt-6 text-sm">
                <h3 class="text-sm uppercase tracking-wider text-wait font-bold mb-3">Cách đặt cọc</h3>
                <p class="text-charcoal mb-4">
                    Vui lòng đặt cọc <strong class="text-navy">{{ number_format(max($booking->deposit_amount - $paid, 0)) }} VND</strong>
                    trước hạn chót, quá hạn đặt phòng sẽ tự huỷ. Bạn có thể trả tại quầy lễ tân hoặc chuyển khoản:
                </p>
                @forelse ($bankMethods as $method)
                    <div class="rounded-2xl border border-line bg-white p-4 mb-3">
                        <p class="text-navy font-semibold">{{ $method->bank_name ?? $method->name }}</p>
                        <p class="text-muted">Số tài khoản: <span class="text-navy font-semibold">{{ $method->account_number }}</span></p>
                        <p class="text-muted">Chủ tài khoản: <span class="text-navy">{{ $method->account_name }}</span></p>
                    </div>
                @empty
                    <p class="text-muted mb-3">Vui lòng liên hệ lễ tân để nhận thông tin chuyển khoản.</p>
                @endforelse
                <p class="text-charcoal">Nội dung chuyển khoản: <strong class="text-ok">{{ $booking->booking_code }}</strong>.
                    Sau khi chuyển, hãy gọi cho lễ tân để được xác nhận.</p>
            </section>
        @endif

        @if ($booking->user_id)
            <p class="text-muted text-sm mt-6">
                Đặt phòng này gắn với một tài khoản. <a href="{{ route('login') }}" class="text-ok hover:underline">Đăng nhập</a> để xem chi tiết và thanh toán online.
            </p>
        @endif

        <p class="text-muted text-xs mt-6">Vì lý do bảo mật, kết quả chỉ hiển thị một lần. Tải lại trang sẽ cần tra cứu lại.</p>
    @endif
</div>
@endsection
