@extends('layouts.guest')

@section('title')
Đặt phòng - {{ $roomType->name }}
@endsection

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/pages/guest-bookings-create.css') }}">
@endpush

@section('content')

<div class="main-wrapper">

    <div class="booking-grid">

        <div>

            <div class="luxury-card sidebar-card">

                <div class="room-preview">

                    @php
                        $previewImg = $roomType->mainImage ?? $roomType->images->first();
                    @endphp

                    @if($previewImg)

                    <img src="{{ asset('storage/' . $previewImg->image_path) }}"
                        alt="{{ $roomType->name }}">

                    @endif

                    <div class="room-overlay"></div>

                    <div class="floating-price">

                        <p>Giá mỗi đêm</p>

                        <p>{{ number_format($roomType->price, 0, ',', '.') }} VND</p>

                    </div>

                </div>

                <div class="p-7">

                    <div class="section-tag">
                        <span></span>
                        Loại phòng bạn đã chọn
                    </div>

                    <h2 class="font-serif-luxury text-3xl text-charcoal font-bold mb-3">
                        {{ $roomType->name }}
                    </h2>

                    <div class="flex flex-wrap gap-2 mb-6">

                        <div class="px-3 py-2 rounded-xl bg-sand text-slate-700 text-xs font-bold">
                            Loại phòng
                        </div>

                        <div class="px-3 py-2 rounded-xl bg-ok-soft text-ok text-xs font-bold">
                            {{ $roomType->capacity }} khách
                        </div>

                    </div>

                    <div class="space-y-3">
                        <div class="meta-box">
                            <span class="text-muted text-sm">Nhận / trả phòng</span>
                            <strong>Từ {{ getSetting('check_in_time', '14:00') }} · Trước {{ getSetting('check_out_time', '12:00') }}</strong>
                        </div>
                        <p class="text-xs text-muted">Bạn đặt theo loại phòng, lễ tân sẽ xếp số phòng cụ thể trước khi bạn đến.</p>
                    </div>

                    <div class="estimate-box">

                        <p class="text-xs uppercase tracking-[0.2em] text-muted font-bold mb-3">
                            Ước tính chi phí
                        </p>

                        <div class="flex items-end justify-between gap-4">

                            <div>

                                <p id="estimator-nights"
                                    class="text-sm text-muted font-medium">
                                    Chưa chọn ngày
                                </p>

                            </div>

                            <div class="estimate-total"
                                id="estimator-total">

                                0 VND

                            </div>

                        </div>

                        <p class="mt-3 text-sm text-muted">
                            Tiền cọc ({{ rtrim(rtrim(number_format($depositPercent, 2), '0'), '.') }}%):
                            <strong id="estimator-deposit" class="text-slate-800">0 VND</strong>
                        </p>

                    </div>

                </div>

            </div>

        </div>

        <div>

            <div class="luxury-card form-card">

                <div class="section-tag">
                    <span></span>
                    Đăng ký kỳ nghỉ dưỡng
                </div>

                <h1 class="font-serif-luxury form-title">
                    Thông tin đặt phòng
                </h1>

                @error('room')
                <div class="mb-6 rounded-3xl border border-red-200 bg-red-50 p-4 text-sm text-red-700">
                    <i class="fa-solid fa-circle-xmark mr-2"></i>
                    {{ $message }}
                    <a href="{{ route('rooms.index', ['check_in' => old('check_in_date', $checkIn), 'check_out' => old('check_out_date', $checkOut)]) }}"
                       class="block mt-2 font-semibold underline">Tìm phòng khác còn trống</a>
                </div>
                @enderror

                @if($errors->any() && ! $errors->has('room'))

                <div class="mb-6 rounded-3xl border border-gold bg-wait-soft p-4 text-sm text-wait">
                    <i class="fa-solid fa-circle-info mr-2"></i>
                    Vui lòng kiểm tra lại các thông tin bắt buộc bên dưới.
                </div>

                @endif

                <form method="POST"
                    action="{{ route('guest.bookings.store', $roomType) }}">

                    @csrf

                    <div class="grid md:grid-cols-2 gap-6">

                        <div class="input-group">

                            <label class="input-label">
                                Ngày nhận phòng
                            </label>

                            <input type="date"
                                id="check_in_date"
                                name="check_in_date"
                                min="{{ now()->toDateString() }}"
                                value="{{ old('check_in_date', $checkIn ?? '') }}"
                                class="glass-input @error('check_in_date') border-red-500 ring-1 ring-red-200 @enderror"
                                required>

                            @error('check_in_date')
                            <p class="mt-2 text-sm text-red-600 flex items-center gap-1">
                                <i class="fa-solid fa-circle-exclamation"></i>
                                {{ $message }}
                            </p>
                            @enderror

                        </div>

                        <div class="input-group">

                            <label class="input-label">
                                Ngày trả phòng
                            </label>

                            <input type="date"
                                id="check_out_date"
                                name="check_out_date"
                                value="{{ old('check_out_date', $checkOut ?? '') }}"
                                class="glass-input @error('check_out_date') border-red-500 ring-1 ring-red-200 @enderror"
                                required>

                            @error('check_out_date')
                            <p class="mt-2 text-sm text-red-600 flex items-center gap-1">
                                <i class="fa-solid fa-circle-exclamation"></i>
                                {{ $message }}
                            </p>
                            @enderror

                        </div>

                    </div>

                    <div class="grid md:grid-cols-2 gap-6">

                        <div class="input-group">

                            <label class="input-label">
                                Số lượng khách
                            </label>

                            <input type="number"
                                name="guest_count"
                                min="1"
                                max="{{ $roomType->capacity }}"
                                value="{{ old('guest_count', request('guests')) }}"
                                placeholder="Tối đa {{ $roomType->capacity }} khách"
                                class="glass-input @error('guest_count') border-red-500 ring-1 ring-red-200 @enderror"
                                required>

                            @error('guest_count')
                            <p class="mt-2 text-sm text-red-600 flex items-center gap-1">
                                <i class="fa-solid fa-circle-exclamation"></i>
                                {{ $message }}
                            </p>
                            @enderror

                        </div>

                        <div class="input-group">

                            <label class="input-label">
                                Người liên hệ
                            </label>

                            <input type="text"
                                name="contact_name"
                                value="{{ old('contact_name', Auth::user()->full_name) }}"
                                class="glass-input @error('contact_name') border-red-500 ring-1 ring-red-200 @enderror"
                                required>

                            @error('contact_name')
                            <p class="mt-2 text-sm text-red-600 flex items-center gap-1">
                                <i class="fa-solid fa-circle-exclamation"></i>
                                {{ $message }}
                            </p>
                            @enderror

                        </div>

                    </div>

                    <div class="grid md:grid-cols-2 gap-6">

                        <div class="input-group">

                            <label class="input-label">
                                Số điện thoại
                            </label>

                            <input type="text"
                                name="contact_phone"
                                value="{{ old('contact_phone', Auth::user()->phone) }}"
                                placeholder="Nhập số điện thoại"
                                class="glass-input @error('contact_phone') border-red-500 ring-1 ring-red-200 @enderror"
                                required>

                            @error('contact_phone')
                            <p class="mt-2 text-sm text-red-600 flex items-center gap-1">
                                <i class="fa-solid fa-circle-exclamation"></i>
                                {{ $message }}
                            </p>
                            @enderror

                        </div>

                        <div class="input-group">

                            <label class="input-label">
                                Email liên hệ
                            </label>

                            <input type="email"
                                name="contact_email"
                                value="{{ old('contact_email', Auth::user()->email) }}"
                                class="glass-input @error('contact_email') border-red-500 ring-1 ring-red-200 @enderror">

                            @error('contact_email')
                            <p class="mt-2 text-sm text-red-600 flex items-center gap-1">
                                <i class="fa-solid fa-circle-exclamation"></i>
                                {{ $message }}
                            </p>
                            @enderror

                        </div>

                    </div>

                    <div class="input-group">

                        <label class="input-label">
                            Ghi chú đặc biệt
                        </label>

                        <textarea name="note"
                            class="glass-input @error('note') border-red-500 ring-1 ring-red-200 @enderror"
                            placeholder="Yêu cầu đặc biệt, giờ check-in, giường phụ...">{{ old('note') }}</textarea>

                        @error('note')
                        <p class="mt-2 text-sm text-red-600 flex items-center gap-1">
                            <i class="fa-solid fa-circle-exclamation"></i>
                            {{ $message }}
                        </p>
                        @enderror

                    </div>

                    <div class="pt-4 border-t border-line flex flex-col sm:flex-row gap-4 justify-between">

                        <a href="{{ route('room-types.show', $roomType) }}"
                            class="h-[58px] px-8 rounded-2xl border border-line bg-white hover:bg-ivory flex items-center justify-center gap-2 font-semibold text-slate-700 transition">

                            <i class="fa-solid fa-arrow-left"></i>

                            Quay lại

                        </a>

                        <button type="submit"
                            name="action"
                            value="review"
                            class="submit-btn btn-shimmer">

                            Tiếp tục: xem lại đặt phòng

                            <i class="fa-solid fa-arrow-right ml-2"></i>

                        </button>

                    </div>

                </form>

            </div>

        </div>

    </div>

</div>

<script>

    document.addEventListener('DOMContentLoaded', function () {

        const checkInInput = document.getElementById('check_in_date');
        const checkOutInput = document.getElementById('check_out_date');

        const estimatorNights = document.getElementById('estimator-nights');
        const estimatorTotal = document.getElementById('estimator-total');
        const estimatorDeposit = document.getElementById('estimator-deposit');
        const depositPercent = {{ $depositPercent }};

        const roomPrice = {{ (float) $roomType->price }};

        function formatCurrency(number) {
            return new Intl.NumberFormat('vi-VN').format(number) + ' VND';
        }

        function calculateEstimate() {

            const checkIn = new Date(checkInInput.value);
            const checkOut = new Date(checkOutInput.value);

            if (
                checkInInput.value &&
                checkOutInput.value &&
                checkOut > checkIn
            ) {

                const diffTime = Math.abs(checkOut - checkIn);

                const nights = Math.ceil(
                    diffTime / (1000 * 60 * 60 * 24)
                );

                const total = nights * roomPrice;

                estimatorNights.innerHTML =
                    `<span class="text-ok font-bold">${nights} đêm</span> nghỉ dưỡng`;

                estimatorTotal.innerText =
                    formatCurrency(total);

                estimatorDeposit.innerText =
                    formatCurrency(Math.round(total * depositPercent / 100));

            } else {

                estimatorNights.innerText =
                    'Chưa chọn ngày';

                estimatorTotal.innerText =
                    '0 VND';

                estimatorDeposit.innerText = '0 VND';
            }
        }

        checkInInput.addEventListener('change', calculateEstimate);
        checkOutInput.addEventListener('change', calculateEstimate);

        calculateEstimate();

    });

</script>
@endsection
