@props(['booking', 'showRetry' => false])

@php
    /** @var \App\Models\Booking $booking */
    $deposit = $booking->depositPayment;
    $money = fn ($value) => number_format((float) $value, 0, ',', '.').' VND';
    $roomTotal = (float) $booking->total_price;
    $services = (float) $booking->extra_charges_total;
    $percent = $roomTotal > 0 ? rtrim(rtrim(number_format((float) $booking->deposit_amount / $roomTotal * 100, 2), '0'), '.') : '0';
    $paid = $booking->paidAmount();
    $remaining = $booking->remainingToPay();

    $countdown = null;

    if (! $deposit) {
        [$depositText, $depositColor] = ['Chưa có khoản cọc', '#6B7280'];
    } elseif ($deposit->isPaid()) {
        $vnpay = $deposit->vnpayTransaction();
        [$depositText, $depositColor] = $vnpay
            ? ['Đã thanh toán qua VNPay lúc '.$vnpay->recorded_at->format('H:i d/m/Y'), '#1F6B3A']
            : ['Đã thanh toán tại quầy'.($deposit->paid_at ? ' lúc '.$deposit->paid_at->format('H:i d/m/Y') : ''), '#1F6B3A'];
    } elseif ($deposit->status === 'refunded') {
        [$depositText, $depositColor] = ['Đã hoàn tiền', '#6B7280'];
    } elseif ($deposit->isHoldValid()) {
        $countdown = $deposit->secondsLeft();
        [$depositText, $depositColor] = ['Chưa thanh toán', '#B45309'];
    } elseif ($deposit->isUnpaid() && ! $deposit->deposit_deadline && ! $booking->hasStatus(\App\Enums\BookingStatus::Cancelled)) {
        [$depositText, $depositColor] = ['Chưa thanh toán', '#B45309'];
    } else {
        [$depositText, $depositColor] = ['Hết hạn', '#A3302A'];
    }

    $row = 'display:flex;justify-content:space-between;gap:12px;padding:7px 0;border-bottom:1px dashed #E3E2DC;';
@endphp

<div class="payment-summary" style="font-size:14px;line-height:1.5;color:#1C3557;">
    <div style="{{ $row }}">
        <span style="color:#5B6472;">Tiền phòng ({{ $booking->nights() }} đêm)</span>
        <strong>{{ $money($roomTotal) }}</strong>
    </div>
    @if($services > 0)
        <div style="{{ $row }}">
            <span style="color:#5B6472;">Dịch vụ phát sinh</span>
            <strong>{{ $money($services) }}</strong>
        </div>
    @endif
    <div style="{{ $row }}">
        <span style="color:#5B6472;">Tổng tiền</span>
        <strong>{{ $money($booking->grandTotal()) }}</strong>
    </div>
    <div style="{{ $row }}">
        <span style="color:#5B6472;">Tiền cọc ({{ $percent }}%)</span>
        <strong>{{ $money($booking->deposit_amount) }}</strong>
    </div>
    <div style="{{ $row }}">
        <span style="color:#5B6472;">Trạng thái cọc</span>
        <strong style="color:{{ $depositColor }};text-align:right;">
            {{ $depositText }}
            @if($countdown !== null)
                – còn <span data-deposit-countdown="{{ $countdown }}">{{ gmdate($countdown >= 3600 ? 'H:i:s' : 'i:s', $countdown) }}</span>
            @endif
        </strong>
    </div>
    <div style="{{ $row }}">
        <span style="color:#5B6472;">Đã thanh toán</span>
        <strong style="color:#1F6B3A;">{{ $money($paid) }}</strong>
    </div>
    <div style="{{ str_replace('border-bottom:1px dashed #E3E2DC;', '', $row) }}">
        <span style="color:#5B6472;">Còn phải trả</span>
        <strong style="font-size:16px;">{{ $money($remaining) }}</strong>
    </div>

    @if($showRetry && $countdown !== null && auth()->id() === $booking->user_id)
        <form method="POST" action="{{ route('guest.bookings.pay', $booking) }}" style="margin-top:12px;">
            @csrf
            <button type="submit" style="width:100%;border:0;border-radius:12px;background:#1C3557;color:#fff;font-weight:700;padding:11px 16px;cursor:pointer;">
                Thanh toán lại qua VNPay
            </button>
        </form>
    @endif
</div>

@once
    @push('scripts')
        <script>
            document.querySelectorAll('[data-deposit-countdown]').forEach(function (el) {
                var left = parseInt(el.dataset.depositCountdown, 10);
                var pad = function (n) { return String(n).padStart(2, '0'); };
                var tick = function () {
                    if (left <= 0) { el.textContent = '00:00'; return; }
                    var h = Math.floor(left / 3600), m = Math.floor(left % 3600 / 60), s = left % 60;
                    el.textContent = (h > 0 ? pad(h) + ':' : '') + pad(m) + ':' + pad(s);
                    left--;
                };
                tick();
                setInterval(tick, 1000);
            });
        </script>
    @endpush
@endonce
