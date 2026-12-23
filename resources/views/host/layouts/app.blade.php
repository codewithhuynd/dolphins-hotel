<!DOCTYPE html>
<html lang="vi">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>@yield('title') · Dolphins</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet"
        href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700&family=Lora:wght@500;600;700&display=swap">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" />

    @vite('resources/css/admin.css')
</head>

<body class="admin-body">
    <a href="#admin-content" class="skip-link">Bỏ qua menu</a>

    @php
        $user = auth()->user();
        $isHost = $user->isHost();

        $navGroups = [
            'Tổng quan' => [
                ['route' => 'host.dashboard', 'active' => ['host.dashboard'], 'icon' => 'fa-chart-line', 'label' => 'Thống kê', 'host' => true],
                ['route' => 'home', 'active' => [], 'icon' => 'fa-house', 'label' => 'Trang chủ'],
            ],
            'Vận hành' => [
                ['route' => 'host.bookings.create', 'active' => ['host.bookings.create', 'host.bookings.store'], 'icon' => 'fa-bell-concierge', 'label' => 'Tiếp nhận đặt phòng'],
                ['route' => 'host.bookings.index', 'active' => ['host.bookings.*'], 'icon' => 'fa-calendar-check', 'label' => 'Quản lý đặt phòng'],
                ['route' => 'host.check-in.index', 'active' => ['host.check-in.*'], 'icon' => 'fa-door-open', 'label' => 'Check-in'],
                ['route' => 'host.stays.index', 'active' => ['host.stays.*'], 'icon' => 'fa-users-viewfinder', 'label' => 'Khách đang lưu trú'],
                ['route' => 'host.room-assignments.index', 'active' => ['host.room-assignments.*'], 'icon' => 'fa-key', 'label' => 'Phân phòng'],
                ['route' => 'host.room-status.index', 'active' => ['host.room-status.*'], 'icon' => 'fa-broom', 'label' => 'Trạng thái phòng'],
            ],
            'Tài chính' => [
                ['route' => 'host.payments.bookings', 'active' => ['host.payments.*'], 'icon' => 'fa-wallet', 'label' => 'Thanh toán'],
                ['route' => 'host.refunds.index', 'active' => ['host.refunds.*'], 'icon' => 'fa-rotate-left', 'label' => 'Hoàn tiền'],
                ['route' => 'host.payment-methods.index', 'active' => ['host.payment-methods.*'], 'icon' => 'fa-credit-card', 'label' => 'Phương thức thanh toán', 'host' => true],
            ],
            'Khách sạn' => [
                ['route' => 'host.room-types.index', 'active' => ['host.room-types.*'], 'icon' => 'fa-layer-group', 'label' => 'Loại phòng', 'host' => true],
                ['route' => 'host.rooms.index', 'active' => ['host.rooms.*'], 'icon' => 'fa-bed', 'label' => 'Quản lý phòng'],
                ['route' => 'host.contact-messages.index', 'active' => ['host.contact-messages.*'], 'icon' => 'fa-envelope', 'label' => 'Tin nhắn liên hệ'],
                ['route' => 'host.reviews.index', 'active' => ['host.reviews.*'], 'icon' => 'fa-star', 'label' => 'Đánh giá phòng', 'host' => true],
                ['route' => 'host.services.index', 'active' => ['host.services.*'], 'icon' => 'fa-spa', 'label' => 'Dịch vụ khách sạn', 'host' => true],
                ['route' => 'host.about-sections.index', 'active' => ['host.about-sections.*'], 'icon' => 'fa-circle-info', 'label' => 'Giới thiệu khách sạn', 'host' => true],
                ['route' => 'host.hotel-settings.index', 'active' => ['host.hotel-settings.*'], 'icon' => 'fa-gear', 'label' => 'Cài đặt khách sạn', 'host' => true],
            ],
            'Tài khoản' => [
                ['route' => 'host.users.index', 'active' => ['host.users.*'], 'icon' => 'fa-users', 'label' => 'Quản lý người dùng', 'host' => true],
                ['route' => 'host.register-host.create', 'active' => ['host.register-host.*'], 'icon' => 'fa-user-plus', 'label' => 'Tạo tài khoản nhân viên', 'host' => true],
                ['route' => 'profile.edit', 'active' => ['profile.*'], 'icon' => 'fa-user-gear', 'label' => 'Hồ sơ của tôi'],
            ],
        ];

        $isCreateBooking = request()->routeIs('host.bookings.create', 'host.bookings.store');

        foreach ($navGroups as $groupTitle => $items) {
            $visible = [];
            foreach ($items as $item) {
                if (! empty($item['host']) && ! $isHost) {
                    continue;
                }
                $item['is_active'] = $item['active'] && request()->routeIs(...$item['active'])
                    && ! ($item['route'] === 'host.bookings.index' && $isCreateBooking);
                $visible[] = $item;
            }
            if ($visible) {
                $navGroups[$groupTitle] = $visible;
            } else {
                unset($navGroups[$groupTitle]);
            }
        }
    @endphp

    <div class="admin-shell" id="admin-shell">

        <aside class="admin-sidebar" id="admin-sidebar" aria-label="Menu quản trị">
            <a href="{{ $isHost ? route('host.dashboard') : route('host.bookings.index') }}" class="admin-brand">
                <span class="admin-brand-mark" aria-hidden="true"><i class="fa-solid fa-hotel"></i></span>
                <span>
                    <span class="admin-brand-name">Dolphins</span>
                    <span class="admin-brand-role">{{ $user->roleLabel() }}</span>
                </span>
            </a>

            <nav class="admin-nav">
                @foreach ($navGroups as $groupTitle => $items)
                    <div class="admin-nav-group">
                        <div class="admin-nav-title">{{ $groupTitle }}</div>
                        @foreach ($items as $item)
                            <a href="{{ route($item['route']) }}" @class(['is-active' => $item['is_active']]) @if ($item['is_active']) aria-current="page" @endif>
                                <i class="fa-solid {{ $item['icon'] }}" aria-hidden="true"></i>
                                <span>{{ $item['label'] }}</span>
                            </a>
                        @endforeach
                    </div>
                @endforeach
            </nav>

            <div class="admin-sidebar-foot">
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="admin-logout">
                        <i class="fa-solid fa-right-from-bracket" aria-hidden="true"></i>
                        Đăng xuất
                    </button>
                </form>
            </div>
        </aside>

        <div class="admin-overlay" id="admin-overlay" aria-hidden="true"></div>

        <div class="admin-main">
            <header class="admin-topbar">
                <button type="button" class="admin-menu-btn" id="admin-menu-btn"
                    aria-label="Mở menu" aria-controls="admin-sidebar" aria-expanded="false">
                    <i class="fa-solid fa-bars" aria-hidden="true"></i>
                </button>

                <div class="admin-topbar-title">@yield('title')</div>

                <div class="admin-topbar-right">
                    <a href="{{ route('notifications.index') }}" class="admin-icon-link" aria-label="Thông báo" title="Thông báo">
                        <i class="fa-regular fa-bell" aria-hidden="true"></i>
                    </a>
                    <a href="{{ route('profile.edit') }}" class="admin-user" title="Hồ sơ của tôi">
                        @if ($user->avatarUrl())
                            <img src="{{ $user->avatarUrl() }}" alt="" class="admin-avatar" style="object-fit:cover">
                        @else
                            <span class="admin-avatar" aria-hidden="true">{{ $user->initial() }}</span>
                        @endif
                        <span class="admin-user-text">
                            <span class="admin-user-name">{{ $user->full_name }}</span>
                            <span class="admin-user-role">{{ $user->roleLabel() }}</span>
                        </span>
                    </a>
                </div>
            </header>

            <main class="admin-content" id="admin-content" tabindex="-1">
                @yield('content')
            </main>
        </div>

        @include('partials.notification-modal')
    </div>

    <script>
        (function () {
            const shell = document.getElementById('admin-shell');
            const btn = document.getElementById('admin-menu-btn');
            const overlay = document.getElementById('admin-overlay');
            if (!shell || !btn) return;

            document.querySelector('.admin-nav a.is-active')?.scrollIntoView({ block: 'nearest' });

            function setOpen(open) {
                shell.classList.toggle('nav-open', open);
                btn.setAttribute('aria-expanded', open ? 'true' : 'false');
                btn.setAttribute('aria-label', open ? 'Đóng menu' : 'Mở menu');
            }

            btn.addEventListener('click', () => setOpen(!shell.classList.contains('nav-open')));
            overlay.addEventListener('click', () => setOpen(false));
            document.addEventListener('keydown', (e) => {
                if (e.key === 'Escape' && shell.classList.contains('nav-open')) {
                    setOpen(false);
                    btn.focus();
                }
            });
        })();
    </script>
    @stack('scripts')
</body>

</html>
