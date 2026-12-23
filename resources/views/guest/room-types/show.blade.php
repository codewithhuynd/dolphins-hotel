@extends('layouts.guest')

@section('title')
{{ $roomType->name }} - Dolphins Luxury
@endsection

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/pages/guest-rooms-show.css') }}">
@endpush

@section('content')

<main class="main-container">

    <div class="luxury-card">

        <div class="slider-container {{ $roomType->images->isEmpty() ? 'no-image' : '' }}">

            @foreach($roomType->images as $index => $img)

            <img
                src="{{ asset('storage/' . $img->image_path) }}"
                alt="{{ $roomType->name }}"
                class="slide {{ $index === 0 ? 'active' : '' }}">

            @endforeach

            <div class="slider-overlay"></div>

            <div class="slider-content">

                <div class="room-badge">
                    <i class="fa-solid fa-user-group"></i>
                    Phòng dành cho {{ $roomType->capacity }} khách
                </div>

                <h1 class="slider-title font-serif-luxury">
                    {{ $roomType->name }}
                </h1>

                <div class="slider-price">
                    {{ number_format($roomType->price, 0, ',', '.') }} VND<small> / đêm</small>
                </div>

            </div>

            @if($roomType->images->count() > 1)

            <button onclick="changeSlide(-1)"
                class="slider-btn prev">

                <i class="fa-solid fa-chevron-left"></i>

            </button>

            <button onclick="changeSlide(1)"
                class="slider-btn next">

                <i class="fa-solid fa-chevron-right"></i>

            </button>

            @endif

        </div>

        <div class="content-section">

            <div class="info-grid">
                <div class="info-box">
                    <div class="info-label">Sức chứa</div>
                    <div class="info-value">{{ $roomType->capacity }} khách</div>
                </div>
                <div class="info-box">
                    <div class="info-label">Nhận phòng / Trả phòng</div>
                    <div class="info-value">Từ {{ \App\Models\HotelSetting::current()->checkInTimeLabel() }} · Trước {{ \App\Models\HotelSetting::current()->checkOutTimeLabel() }}</div>
                </div>
                <div class="info-box">
                    <div class="info-label">Tình trạng</div>
                    <div class="info-value">
                        @if ($availableCount !== null)
                            <span class="{{ $availableCount > 0 ? 'text-ok' : 'text-wait' }}">{{ $availableCount > 0 ? 'Còn '.$availableCount.' phòng' : 'Hết phòng' }}</span>
                            <div class="text-xs text-muted">{{ \Illuminate\Support\Carbon::parse(request('check_in'))->format('d/m') }} – {{ \Illuminate\Support\Carbon::parse(request('check_out'))->format('d/m/Y') }}</div>
                        @else
                            {{ $sellableCount }} phòng loại này
                        @endif
                    </div>
                </div>
            </div>

            <div class="description">
                {{ $roomType->description }}
            </div>

            @if(session('error'))
                <div class="mt-6 rounded-2xl border border-red-200 bg-red-50 px-5 py-4 text-red-700">{{ session('error') }}</div>
            @endif

            @unless($roomType->is_active)
                <div class="mt-6 rounded-2xl border border-gold bg-wait-soft px-5 py-4 text-wait">
                    <i class="fa-solid fa-screwdriver-wrench"></i>
                    Loại phòng này tạm ngừng nhận đặt phòng.
                </div>
            @endunless

            <p class="mt-6 text-sm text-muted"><i class="fa-solid fa-circle-info"></i> Bạn đặt theo loại phòng; lễ tân sẽ xếp phòng cụ thể (số phòng, tầng) trước ngày nhận phòng.</p>

            <div class="action-bar">

                @auth

                @if(auth()->user()->role === 'guest' && $roomType->is_active)

                <a href="{{ route('guest.bookings.create', ['roomType' => $roomType, 'check_in' => request('check_in'), 'check_out' => request('check_out'), 'guests' => request('guests')]) }}"
                    class="btn-primary">

                    <i class="fa-solid fa-calendar-check"></i>

                    Đặt phòng ngay

                </a>

                @endif

                @endauth

                <a href="{{ route('rooms.index') }}"
                    class="btn-outline">

                    <i class="fa-solid fa-arrow-left"></i>

                    Quay lại danh sách loại phòng

                </a>

            </div>

        </div>

    </div>

    @php
        $reviewTotal = (int) ($reviewStats->total ?? 0);
        $reviewAverage = $reviewTotal > 0 ? round((float) $reviewStats->average, 1) : null;
    @endphp

    <section id="reviews" class="mt-10 rounded-2xl border border-line bg-white p-6 md:p-10 backdrop-blur">

        <div class="flex flex-wrap items-end justify-between gap-4 mb-8">

            <div>
                <p class="text-xs uppercase tracking-[0.3em] text-wait mb-2">Đánh giá từ khách</p>
                <h2 class="font-serif-luxury text-3xl text-navy">Khách nói gì về loại phòng này</h2>
            </div>

            @if($reviewAverage !== null)
                <div class="text-right">
                    <div class="text-4xl font-bold text-wait">{{ number_format($reviewAverage, 1) }} <span class="text-2xl">★</span></div>
                    <div class="text-sm text-muted">{{ $reviewTotal }} đánh giá</div>
                </div>
            @endif

        </div>

        @forelse($reviews as $review)

            <article class="border-t border-line py-5 first:border-t-0 first:pt-0">

                <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
                    <div class="font-semibold text-navy">{{ $review->user->full_name ?? 'Khách' }}</div>
                    <div class="text-xs text-muted">{{ $review->created_at->format('d/m/Y') }}</div>
                </div>

                <div class="text-wait tracking-widest mb-2" aria-label="{{ $review->rating }} trên 5 sao">
                    {{ str_repeat('★', $review->rating) }}<span class="text-slate-300">{{ str_repeat('★', 5 - $review->rating) }}</span>
                </div>

                @if($review->comment)
                    <p class="text-charcoal leading-7">{{ $review->comment }}</p>
                @endif

            </article>

        @empty

            <p class="text-muted">Loại phòng này chưa có đánh giá nào. Khách đã ở có thể đánh giá trong mục "Đặt phòng của tôi".</p>

        @endforelse

        @if($reviews->hasPages())
            <div class="mt-6 flex items-center justify-between text-sm">
                @if($reviews->onFirstPage())
                    <span class="text-slate-600">‹ Mới hơn</span>
                @else
                    <a href="{{ $reviews->previousPageUrl() }}#reviews" class="text-wait hover:underline">‹ Mới hơn</a>
                @endif

                <span class="text-muted">Trang {{ $reviews->currentPage() }} / {{ $reviews->lastPage() }}</span>

                @if($reviews->hasMorePages())
                    <a href="{{ $reviews->nextPageUrl() }}#reviews" class="text-wait hover:underline">Cũ hơn ›</a>
                @else
                    <span class="text-slate-600">Cũ hơn ›</span>
                @endif
            </div>
        @endif

    </section>

</main>

<script>

    let current = 0;

    const slides =
        document.querySelectorAll('.slide');

    function show(index) {

        slides.forEach((slide, i) => {

            slide.classList.toggle(
                'active',
                i === index
            );

        });

    }

    function changeSlide(step) {

        current += step;

        if (current >= slides.length)
            current = 0;

        if (current < 0)
            current = slides.length - 1;

        show(current);
    }

    if (slides.length > 1) {

        setInterval(() => {

            changeSlide(1);

        }, 6000);

    }

</script>
@endsection
