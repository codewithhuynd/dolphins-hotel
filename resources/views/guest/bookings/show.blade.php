@extends('layouts.guest')

@section('title', 'Phiếu đặt phòng '.$booking->booking_code.' - Dolphins Luxury')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/pages/guest-bookings-index.css') }}">
@endpush

@section('content')
@php
    $status = \App\Enums\BookingStatus::tryFrom($booking->status);
    $statusColor = match ($booking->status) {
        'confirmed', 'completed' => 'text-ok bg-ok-soft border-ok-line',
        'cancelled' => 'text-red-700 bg-red-50 border-red-200',
        'checked_in', 'checked_out' => 'text-navy bg-navy-soft border-blue-500/20',
        default => 'text-wait bg-wait-soft border-amber-500/20',
    };
    $depositPercent = (float) $booking->total_price > 0
        ? rtrim(rtrim(number_format($booking->deposit_amount / $booking->total_price * 100, 2), '0'), '.')
        : '0';
@endphp

<div class="max-w-5xl mx-auto px-4 md:px-8 py-8">

    <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4 mb-8">
        <div>
            <div class="flex items-center gap-2 mb-2">
                <span class="h-px w-6 bg-navy"></span>
                <span class="text-xs uppercase tracking-[0.25em] text-gold-text font-semibold">Phiếu đặt phòng</span>
            </div>
            <h1 class="font-serif-luxury text-3xl md:text-4xl text-navy font-semibold">{{ $booking->booking_code }}</h1>
        </div>
        <a href="{{ route('guest.bookings.index') }}"
           class="text-sm font-semibold px-4 py-2 rounded-xl border border-line text-charcoal hover:bg-sand">
            <i class="fa-solid fa-arrow-left mr-1"></i> Danh sách đặt phòng
        </a>
    </div>

    @if(session('success'))
        <div class="mb-6 p-4 rounded-2xl bg-ok-soft border border-ok-line text-ok text-sm flex items-center gap-3">
            <i class="fa-solid fa-circle-check"></i><span class="font-medium">{{ session('success') }}</span>
        </div>
    @endif

    @if(session('error'))
        <div class="mb-6 p-4 rounded-2xl bg-red-50 border border-red-200 text-red-700 text-sm flex items-center gap-3">
            <i class="fa-solid fa-triangle-exclamation"></i><span class="font-medium">{{ session('error') }}</span>
        </div>
    @endif

    <div class="luxury-card rounded-3xl p-6 mb-6 flex flex-col md:flex-row md:items-center gap-4">
        <span class="text-sm font-bold px-4 py-2 rounded-xl border self-start {{ $statusColor }}">
            {{ $booking->displayStatusLabel() }}
        </span>
        <p class="text-charcoal text-sm">{{ $status?->guestHint() }}</p>
        <p class="md:ml-auto text-xs text-muted whitespace-nowrap">
            Cập nhật lúc {{ $booking->updated_at?->format('H:i d/m/Y') }}
        </p>
    </div>

    <div class="grid gap-6 lg:grid-cols-2">

        <section class="luxury-card rounded-3xl p-6">
            <h2 class="text-sm uppercase tracking-wider text-navy font-bold mb-5">Phòng &amp; thời gian lưu trú</h2>
            <dl class="grid grid-cols-2 gap-5 text-sm">
                <div class="col-span-2">
                    <dt class="text-xs uppercase tracking-wider text-muted mb-1">Loại phòng · Phòng</dt>
                    <dd class="text-navy font-semibold text-base">
                        @if($booking->roomType)
                            <a href="{{ route('room-types.show', $booking->roomType) }}" class="hover:text-navy">{{ $booking->roomType->name }}</a>
                        @endif
                        <span class="text-muted font-normal">· {{ $booking->room ? 'Phòng '.$booking->room->room_code.' (tầng '.$booking->room->floor.')' : 'Khách sạn sẽ xếp phòng trước ngày nhận phòng' }}</span>
                    </dd>
                </div>
                <div>
                    <dt class="text-xs uppercase tracking-wider text-muted mb-1">Nhận phòng</dt>
                    <dd class="text-navy font-semibold">{{ $booking->check_in_date?->format('d/m/Y') }}</dd>
                </div>
                <div>
                    <dt class="text-xs uppercase tracking-wider text-muted mb-1">Trả phòng</dt>
                    <dd class="text-navy font-semibold">{{ $booking->check_out_date?->format('d/m/Y') }}</dd>
                </div>
                <div>
                    <dt class="text-xs uppercase tracking-wider text-muted mb-1">Số đêm</dt>
                    <dd class="text-navy font-semibold">{{ $booking->nights() }} đêm</dd>
                </div>
                <div>
                    <dt class="text-xs uppercase tracking-wider text-muted mb-1">Số khách</dt>
                    <dd class="text-navy font-semibold">{{ $booking->guest_count }} người</dd>
                </div>
                <div class="col-span-2">
                    <dt class="text-xs uppercase tracking-wider text-muted mb-1">Thời điểm đặt</dt>
                    <dd class="text-navy font-semibold">
                        {{ $booking->booked_at?->format('H:i d/m/Y') }}
                        <span class="text-muted font-normal">· {{ $booking->isWalkIn() ? 'Đặt qua lễ tân' : 'Đặt trên website' }}</span>
                    </dd>
                </div>
            </dl>
        </section>

        <section class="luxury-card rounded-3xl p-6">
            <h2 class="text-sm uppercase tracking-wider text-navy font-bold mb-5">Thông tin khách hàng</h2>
            <dl class="grid gap-5 text-sm">
                <div>
                    <dt class="text-xs uppercase tracking-wider text-muted mb-1">Người liên hệ</dt>
                    <dd class="text-navy font-semibold">{{ $booking->contact_name }}</dd>
                </div>
                <div>
                    <dt class="text-xs uppercase tracking-wider text-muted mb-1">Số điện thoại</dt>
                    <dd class="text-navy font-semibold">{{ $booking->contact_phone }}</dd>
                </div>
                <div>
                    <dt class="text-xs uppercase tracking-wider text-muted mb-1">Email</dt>
                    <dd class="text-navy font-semibold">{{ $booking->contact_email ?: '—' }}</dd>
                </div>
                @if($booking->note)
                    <div>
                        <dt class="text-xs uppercase tracking-wider text-muted mb-1">Ghi chú</dt>
                        <dd class="text-charcoal">{{ $booking->note }}</dd>
                    </div>
                @endif
            </dl>
        </section>

        <section class="luxury-card rounded-3xl p-6">
            <h2 class="text-sm uppercase tracking-wider text-navy font-bold mb-5">Chi phí</h2>
            <div class="space-y-3 text-sm">
                <div class="flex justify-between">
                    <span class="text-muted">{{ number_format($booking->room_price) }} VND x {{ $booking->nights() }} đêm</span>
                    <strong class="text-navy">{{ number_format($booking->total_price) }} VND</strong>
                </div>
                <div class="flex justify-between">
                    <span class="text-muted">Tiền đặt cọc ({{ $depositPercent }}%)</span>
                    <strong class="text-ok">{{ number_format($booking->deposit_amount) }} VND</strong>
                </div>
                <div class="flex justify-between">
                    <span class="text-muted">Còn lại (thanh toán khi trả phòng)</span>
                    <strong class="text-navy">{{ number_format($booking->remainingAmount()) }} VND</strong>
                </div>
                @if((float) $booking->extra_charges_total > 0)
                    <div class="flex justify-between">
                        <span class="text-muted">Dịch vụ phát sinh</span>
                        <strong class="text-navy">{{ number_format((float) $booking->extra_charges_total) }} VND</strong>
                    </div>
                @endif
                <div class="flex justify-between items-end border-t border-line pt-4">
                    <span class="font-semibold text-charcoal">Tổng cộng</span>
                    <span class="text-2xl font-black text-ok">{{ number_format($booking->grandTotal()) }} VND</span>
                </div>
                @if(in_array($booking->status, ['checked_in', 'checked_out', 'completed'], true))
                    <a href="{{ route('guest.bookings.invoice', $booking) }}" target="_blank" class="inline-block text-ok hover:underline">
                        {{ $booking->status === 'checked_in' ? 'Xem hóa đơn tạm tính' : 'Xem / in hóa đơn' }}
                    </a>
                @endif
                <div class="flex justify-between">
                    <span class="text-muted">Bạn đã thanh toán</span>
                    <strong class="text-ok">{{ number_format($booking->paidAmount()) }} VND</strong>
                </div>
                <div class="flex justify-between">
                    <span class="text-muted">Còn phải thanh toán</span>
                    <strong class="text-navy">{{ number_format($booking->remainingToPay()) }} VND</strong>
                </div>
            </div>
        </section>

        <section class="luxury-card rounded-3xl p-6">
            <h2 class="text-sm uppercase tracking-wider text-navy font-bold mb-5">Thanh toán</h2>
            @forelse($booking->payments as $payment)
                <article class="mb-3 rounded-2xl border border-line bg-white p-4 text-sm">
                    <div class="flex justify-between gap-3 mb-2">
                        <p class="font-semibold text-navy">{{ $payment->displayTypeLabel() }}</p>
                        <span class="text-xs font-bold text-charcoal">{{ $payment->displayStatusLabel() }}</span>
                    </div>
                    <p class="text-muted">Số tiền: <span class="text-navy">{{ number_format($payment->deposit_amount) }} VND</span></p>
                    <p class="text-muted">Phương thức: <span class="text-navy">{{ $payment->displayMethodLabel() }}</span></p>
                    @if($payment->deposit_deadline && ! $payment->isPaid())
                        <p class="text-muted">Hạn chót: <span class="text-navy">{{ $payment->deposit_deadline->format('H:i d/m/Y') }}</span></p>
                    @endif
                    @if($payment->proof_image)
                        <a href="{{ route('files.payment-proof', $payment) }}" target="_blank" class="mt-2 inline-block text-ok hover:underline">Xem minh chứng</a>
                    @endif
                    @if($payment->type === 'deposit')
                        <a href="{{ route('guest.payments.show', $payment) }}"
                           class="mt-3 inline-block rounded-xl bg-navy px-4 py-2 text-xs font-semibold text-white hover:bg-navy-dark">
                            Xem / cập nhật thanh toán
                        </a>
                    @endif
                </article>
            @empty
                <p class="text-sm text-muted">Chưa có giao dịch thanh toán. Khoản cọc sẽ xuất hiện sau khi khách sạn xác nhận đơn.</p>
            @endforelse
        </section>
    </div>

    @if($booking->cancellation)
        <section class="luxury-card rounded-3xl p-6 mt-6 text-sm">
            <h2 class="text-sm uppercase tracking-wider text-red-700 font-bold mb-3">Thông tin huỷ</h2>
            <p class="text-charcoal">Huỷ lúc {{ $booking->cancellation->cancelled_at?->format('H:i d/m/Y') }}
                bởi {{ match ($booking->cancellation->cancelled_by_type) { 'host' => 'khách sạn', 'system' => 'hệ thống (tự động)', default => 'bạn' } }}.</p>
            @if($booking->cancellation->reason)
                <p class="text-charcoal mt-1">Lý do: {{ $booking->cancellation->reason }}</p>
            @endif
            @php $cancellation = $booking->cancellation; @endphp
            @if((float) $cancellation->refund_amount > 0 || (float) $cancellation->forfeited_amount > 0)
                <p class="text-charcoal mt-2">
                    Hoàn tiền: <strong class="text-navy">{{ $cancellation->refundStatusLabel() }}</strong>
                    · được hoàn {{ number_format((float) $cancellation->refund_amount, 0, ',', '.') }} VND
                    · đã hoàn {{ number_format($cancellation->refundedAmount(), 0, ',', '.') }} VND
                    @if((float) $cancellation->forfeited_amount > 0)
                        · khách sạn giữ lại {{ number_format((float) $cancellation->forfeited_amount, 0, ',', '.') }} VND theo chính sách
                    @endif
                </p>
            @endif
            @if($cancellation->awaitsGuestBankInfo() && $cancellation->refundedAmount() <= 0)
                <form method="POST" action="{{ route('guest.bookings.refund-bank', $booking) }}" class="mt-4 grid gap-3 sm:grid-cols-3">
                    @csrf
                    <p class="sm:col-span-3 text-wait">Vui lòng cung cấp tài khoản để khách sạn hoàn lại {{ number_format((float) $cancellation->refund_amount, 0, ',', '.') }} VND.</p>
                    @foreach(['bank_name' => 'Ngân hàng (vd. Vietcombank)', 'bank_account_number' => 'Số tài khoản', 'bank_account_name' => 'Tên chủ tài khoản'] as $field => $placeholder)
                        <div>
                            <input type="text" name="{{ $field }}" value="{{ old($field) }}" placeholder="{{ $placeholder }}" required
                                class="w-full rounded-xl bg-white border border-line px-3 py-2 text-navy">
                            @error($field)<p class="mt-1 text-xs text-red-700">{{ $message }}</p>@enderror
                        </div>
                    @endforeach
                    <button type="submit" class="sm:col-span-3 rounded-xl bg-navy px-4 py-2 font-semibold text-white hover:bg-navy-dark">Gửi thông tin nhận hoàn tiền</button>
                </form>
            @elseif($cancellation->bank_account_number && ! $cancellation->refund_completed && (float) $cancellation->refund_amount > 0)
                <p class="text-muted mt-2">Tài khoản nhận hoàn tiền: {{ $cancellation->bank_name }} · ****{{ substr($cancellation->bank_account_number, -4) }}</p>
            @endif
            <a href="{{ route('guest.bookings.index') }}" class="mt-3 inline-block text-ok hover:underline">Xem tình trạng hoàn cọc trong danh sách đặt phòng</a>
        </section>
    @endif

    @if($booking->canBeReviewed() && $booking->room)
        @php
            $review = $booking->review;
            $currentRating = (int) old('rating', $review?->rating ?? 0);
        @endphp

        <section id="review" class="luxury-card rounded-3xl p-6 mt-6">
            <h2 class="mb-1 text-xl font-semibold text-navy">
                {{ $review ? 'Đánh giá của bạn' : 'Đánh giá kỳ nghỉ' }}
            </h2>
            <p class="mb-5 text-sm text-muted">
                Chia sẻ trải nghiệm của bạn về loại phòng {{ $booking->roomTypeLabel() }}.
                @if($review?->is_hidden)
                    <span class="font-semibold text-wait">Đánh giá này đang bị khách sạn ẩn khỏi trang phòng.</span>
                @endif
            </p>

            <form method="POST" action="{{ route('guest.bookings.review', $booking) }}" class="space-y-4">
                @csrf

                <fieldset>
                    <legend class="mb-2 text-sm font-semibold text-charcoal">Số sao</legend>
                    <div class="flex flex-row-reverse justify-end gap-1" id="star-rating">
                        @for($star = 5; $star >= 1; $star--)
                            <input type="radio" id="rating-{{ $star }}" name="rating" value="{{ $star }}" class="peer sr-only" @checked($currentRating === $star) required>
                            <label for="rating-{{ $star }}" title="{{ $star }} sao"
                                class="cursor-pointer text-3xl text-slate-300 transition hover:text-wait peer-hover:text-wait peer-checked:text-wait">★</label>
                        @endfor
                    </div>
                    @error('rating') <p class="field-error">{{ $message }}</p> @enderror
                </fieldset>

                <div>
                    <label for="comment" class="mb-2 block text-sm font-semibold text-charcoal">Nhận xét (không bắt buộc)</label>
                    <textarea id="comment" name="comment" rows="4" maxlength="1000"
                        class="glass-input w-full rounded-2xl px-4 py-3 text-sm"
                        placeholder="Phòng sạch sẽ, nhân viên thân thiện...">{{ old('comment', $review?->comment) }}</textarea>
                    @error('comment') <p class="field-error">{{ $message }}</p> @enderror
                </div>

                <button type="submit" class="rounded-xl bg-navy px-5 py-2.5 text-sm font-semibold text-white hover:bg-navy-dark">
                    {{ $review ? 'Cập nhật đánh giá' : 'Gửi đánh giá' }}
                </button>
            </form>
        </section>
    @endif
</div>

@include('partials.booking-live-update', [
    'statusUrl' => route('guest.bookings.status', $booking),
    'liveVersion' => $liveVersion,
])
@endsection
