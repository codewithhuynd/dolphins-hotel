@extends('layouts.guest')

@section('title', 'Thông Báo')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/pages/notifications-index.css') }}">
@endpush

@section('content')

<div class="max-w-5xl mx-auto py-10 px-4">

    <div class="glass-box p-8 mb-8">

        <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-6">

            <div>

                <div class="unread-badge mb-4">

                    <i class="fa-solid fa-bell"></i>

                    Trung Tâm Thông Báo

                </div>

                <h1 class="page-title mb-3">
                    Thông Báo Của Bạn
                </h1>

                <p class="text-charcoal leading-8 max-w-2xl">
                    Theo dõi trạng thái đặt phòng,
                    thanh toán và các cập nhật mới nhất.
                </p>

            </div>

            @if($unreadCount > 0)

            <form
                method="POST"
                action="{{ route('notifications.mark-all-read') }}">

                @csrf

                <button class="btn-primary">

                    <i class="fa-solid fa-check-double"></i>

                    Đánh Dấu Đã Đọc Tất Cả

                </button>

            </form>

            @endif

        </div>

    </div>

    @if($notifications->isEmpty())

    <div class="glass-box p-12 text-center">

        <i class="fa-solid fa-bell-slash text-4xl text-muted mb-5"></i>

        <h3 class="text-2xl font-bold mb-3">
            Chưa Có Thông Báo
        </h3>

        <p class="text-muted">
            Hiện tại bạn chưa có thông báo nào mới.
        </p>

    </div>

    @else

    <div class="space-y-5">

        @foreach($notifications as $notification)

        @php($notificationUrl = notificationUrl($notification->data, auth()->user()))

        <article
            class="notification-card {{ $notification->read_at ? '' : 'notification-unread' }}"
            data-url="{{ $notificationUrl ?? route('notifications.index') }}"
            data-notification-id="{{ $notification->id }}">

            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-5">

                <div class="flex items-start gap-5 flex-1">

                    <div class="notification-icon {{ $notification->read_at ? 'read' : 'unread' }}">

                        <i class="fa-solid fa-bell"></i>

                    </div>

                    <div class="flex-1">

                        <h3 class="text-2xl font-bold mb-2">

                            {{ $notification->data['title'] ?? 'Thông Báo' }}

                        </h3>

                        <p class="text-charcoal leading-7 mb-3">

                            {{ $notification->data['message'] ?? '' }}

                        </p>

                        <small class="text-muted">

                            <i class="fa-regular fa-clock mr-1"></i>

                            {{ $notification->created_at->diffForHumans() }}

                        </small>

                    </div>

                </div>

                @if(is_null($notification->read_at))

                <button
                    type="button"
                    class="js-mark-read-btn mark-read-btn"
                    data-notification-id="{{ $notification->id }}">

                    <i class="fa-solid fa-check"></i>

                    Đánh Dấu Đã Đọc

                </button>

                @endif

            </div>

        </article>

        @endforeach

    </div>

    <div class="mt-8">

        {{ $notifications->links() }}

    </div>

    @endif

</div>

<script>
    document.querySelectorAll('.js-mark-read-btn').forEach(function(button) {

        button.addEventListener('click', function(event) {

            event.stopPropagation();

            const id = button.getAttribute('data-notification-id');

            fetch(
                "{{ route('notifications.mark-read', '__ID__') }}"
                .replace('__ID__', id), {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    credentials: 'same-origin'
                }
            ).finally(function() {
                window.location.reload();
            });

        });

    });

    document.querySelectorAll('.notification-card').forEach(function(card) {

        card.addEventListener('click', function() {

            const url = card.dataset.url;

            if (url) {
                window.location.href = url;
            }

        });

    });
</script>
@endsection
