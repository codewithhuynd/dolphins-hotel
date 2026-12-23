@extends('layouts.guest')

@section('title', 'Các Loại Phòng')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/pages/guest-rooms-index.css') }}">
@endpush

@section('content')

<div class="max-w-7xl mx-auto px-4 md:px-8">

    <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4 mb-6">

        <div>

            <div class="flex items-center gap-2 mb-2">

                <span class="h-px w-6 bg-navy"></span>

                <span class="text-xs uppercase tracking-[0.25em] text-gold-text font-semibold">
                    Tuyệt tác không gian
                </span>

            </div>

            <h1 class="font-serif-luxury text-3xl md:text-4xl text-navy font-semibold">
                Các Loại Phòng
            </h1>

        </div>

    </div>

    @include('partials.search-box', [
        'boxClass' => 'luxury-card search-compact rounded-2xl p-5 md:p-6 mb-8',
        'headClass' => 'mb-4',
        'titleClass' => 'search-title',
    ])

    @if($errors->any())
        <div class="mb-8 rounded-2xl border border-red-200 bg-red-50 px-5 py-4 text-sm text-red-700">
            <p class="font-semibold mb-1"><i class="fa-solid fa-triangle-exclamation mr-1"></i> Tiêu chí tìm kiếm chưa hợp lệ</p>
            <ul class="list-disc pl-5 space-y-1">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if($searchFailed)
        <div class="mb-8 rounded-2xl border border-gold bg-wait-soft px-5 py-4 text-sm text-wait">
            <i class="fa-solid fa-circle-exclamation mr-1"></i>
            Tìm kiếm thất bại do hệ thống đang gặp sự cố. Vui lòng bấm "Tìm kiếm" để thử lại sau ít phút.
        </div>
    @endif

    @if($checkIn && $checkOut && ! $searchFailed)
        <p class="mb-8 text-charcoal">
            <i class="fa-solid fa-calendar-check text-ok mr-1"></i>
            Có <strong class="text-navy">{{ $roomTypes->count() }}</strong> loại phòng còn chỗ
            từ <strong class="text-navy">{{ \Illuminate\Support\Carbon::parse($checkIn)->format('d/m/Y') }}</strong>
            đến <strong class="text-navy">{{ \Illuminate\Support\Carbon::parse($checkOut)->format('d/m/Y') }}</strong>
            ({{ $nights }} đêm){{ request('guests') ? ', cho '.(int) request('guests').' khách' : '' }}.
            Khách sạn sẽ xếp phòng cụ thể khi bạn nhận phòng.
        </p>
    @endif

    @php
        $roomImages = $roomTypes->mapWithKeys(fn ($type) => [$type->id => $type->images->pluck('image_path')->values()]);
        $searchParams = ['check_in' => $checkIn, 'check_out' => $checkOut, 'guests' => request('guests')];
    @endphp

    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-8">

        @forelse($roomTypes as $type)

        <div class="luxury-card rounded-2xl overflow-hidden p-5 flex flex-col justify-between group">

            <div>
                <div class="room-slider">
                    @php($mainImage = $type->mainImage ?? $type->images->first())
                    @if($mainImage)
                        <img src="{{ asset('storage/'.$mainImage->image_path) }}" class="room-image slide-{{ $type->id }}" alt="{{ $type->name }}">
                    @else
                        <div class="room-image-empty">
                            <i class="fa-solid fa-bed" aria-hidden="true"></i>
                            <span>Chưa có ảnh</span>
                        </div>
                    @endif
                </div>

                <div class="px-2">
                    <div class="flex items-center justify-between mb-3">
                        <span class="text-xs uppercase font-semibold tracking-wider text-muted bg-white px-3 py-1.5 rounded-lg border border-line">
                            Loại phòng
                        </span>
                        <span class="text-xs font-semibold px-3 py-1.5 rounded-full border border-ok-line text-ok bg-ok-soft">
                            Còn {{ $type->available_count }} phòng
                        </span>
                    </div>

                    <h3 class="font-serif-luxury text-2xl text-navy font-medium mb-3 group-hover:text-ok transition-colors duration-300">
                        {{ $type->name }}
                    </h3>

                    <div class="space-y-2 border-t border-line pt-4 mb-5">
                        <div class="flex justify-between items-center text-xs">
                            <span class="text-muted">Giá mỗi đêm</span>
                            <span class="text-ok font-bold text-sm">{{ number_format($type->price, 0, ',', '.') }} VND</span>
                        </div>
                        <div class="flex justify-between items-center text-xs">
                            <span class="text-muted">Sức chứa</span>
                            <span class="text-charcoal font-medium">{{ $type->capacity }} khách</span>
                        </div>
                        @if($nights)
                            <div class="flex justify-between items-center text-xs">
                                <span class="text-muted">Tổng dự kiến {{ $nights }} đêm</span>
                                <span class="text-navy font-bold text-sm">{{ number_format($type->price * $nights, 0, ',', '.') }} VND</span>
                            </div>
                        @endif
                    </div>
                </div>
            </div>

            <div class="px-2 pt-2">
                <a href="{{ route('room-types.show', ['roomType' => $type] + $searchParams) }}"
                    class="block w-full border border-line group-hover:border-ok-line bg-white hover:bg-navy-dark text-charcoal hover:text-white text-center font-semibold py-3.5 px-6 rounded-2xl transition-all duration-300 text-sm">
                    Xem Chi Tiết
                </a>

                @unless(auth()->user()?->isStaff())
                <a href="{{ route('guest.bookings.create', ['roomType' => $type] + $searchParams) }}"
                    class="block w-full mt-2 text-center font-semibold py-3 px-6 rounded-2xl bg-navy hover:bg-navy-dark text-white">
                    Đặt phòng
                </a>
                @endunless
            </div>

        </div>

        @empty

        <div class="col-span-full py-16 text-center">
            <h3 class="font-serif-luxury text-2xl text-navy font-semibold mb-2">Không tìm thấy loại phòng phù hợp</h3>
            @unless($searchFailed)
                <p class="text-muted">Hãy thử đổi ngày nhận / trả phòng, giảm số lượng khách hoặc bỏ bớt bộ lọc.</p>
            @endunless
        </div>

        @endforelse

    </div>

</div>

<script>
    const roomImages = @json($roomImages);

    const sliders = {};

    function changeSlide(roomId, direction) {

        const images = roomImages[roomId];

        if (!images || images.length === 0) return;

        if (!sliders[roomId]) sliders[roomId] = 0;

        sliders[roomId] += direction;

        if (sliders[roomId] >= images.length) sliders[roomId] = 0;

        if (sliders[roomId] < 0) sliders[roomId] = images.length - 1;

        const img = document.querySelector('.slide-' + roomId);

        if (img) {

            img.src = '/storage/' + images[sliders[roomId]];

        }
    }
</script>
@endsection
