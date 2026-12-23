@php
    $user = auth()->user();
    $isGuest = $user?->role === 'guest';
    $isStaff = $user?->isStaff() ?? false;
    $staffHome = $user?->homeRouteName();

    $menuItems = array_filter([
        ['home', 'nav-home', 'fa-house', 'Trang Chủ', 'home'],
        ['rooms.index', 'nav-room', 'fa-bed', 'Loại phòng', ['rooms.*', 'room-types.*']],
        ! $user ? ['booking-lookup.show', 'nav-booking', 'fa-magnifying-glass', 'Tra cứu đặt phòng', 'booking-lookup.*'] : null,
        $isGuest ? ['guest.bookings.index', 'nav-booking', 'fa-calendar-check', 'Đặt phòng của tôi', 'guest.bookings.*'] : null,
        $isGuest ? ['profile.edit', 'nav-profile', 'fa-user', 'Hồ sơ cá nhân', 'profile.*'] : null,
        $isStaff ? [$staffHome, 'nav-dashboard', 'fa-chart-line', 'Bảng Điều Khiển', 'host.*'] : null,
        $user ? ['notifications.index', 'nav-notification', 'fa-bell', 'Thông Báo', 'notifications.*'] : null,
    ]);
@endphp

<nav class="navbar">
    <a href="{{ route('home') }}" class="logo">
        <div class="logo-icon">
            <i class="fa-solid fa-hotel"></i>
        </div>

        <div class="logo-text">
            Dolphins
            <span>Khách Sạn Sang Trọng</span>
        </div>
    </a>

    <button type="button" class="nav-toggle" id="menuToggle" aria-label="Mở menu" aria-expanded="false">
        <i class="fa-solid fa-bars" aria-hidden="true"></i>
    </button>

    <div class="nav-wrapper">
        <div class="nav-left">
            @foreach ($menuItems as [$routeName, $colorClass, $icon, $label, $activePattern])
                <a href="{{ route($routeName) }}" title="{{ $label }}"
                    class="nav-link {{ $colorClass }} {{ request()->routeIs($activePattern) ? 'is-active' : '' }}">
                    <i class="fa-solid {{ $icon }}"></i>
                    <span>{{ $label }}</span>
                </a>
            @endforeach
        </div>

        <div class="nav-right">
            @guest
                <a href="{{ route('login') }}" class="auth-btn login-btn">
                    <i class="fa-solid fa-right-to-bracket"></i>
                    <span>Đăng Nhập</span>
                </a>

                <a href="{{ route('register') }}" class="auth-btn register-btn">
                    <i class="fa-solid fa-user-plus"></i>
                    <span>Đăng Ký</span>
                </a>
            @else
                <div class="user-dropdown">
                    <button type="button" class="user-btn">
                        @include('partials.user-avatar', ['user' => $user, 'size' => 28])
                        <span>{{ $user->full_name }}</span>
                        <i class="fa-solid fa-chevron-down"></i>
                    </button>

                    <div class="dropdown-menu">
                        @if ($isGuest)
                            <a href="{{ route('guest.bookings.index') }}" class="dropdown-item">
                                <i class="fa-solid fa-calendar-check"></i>
                                Đặt Phòng Của Tôi
                            </a>

                            <a href="{{ route('profile.edit') }}" class="dropdown-item">
                                <i class="fa-solid fa-user"></i>
                                Hồ Sơ Cá Nhân
                            </a>
                        @endif

                        @if ($isStaff)
                            <a href="{{ route($staffHome) }}" class="dropdown-item">
                                <i class="fa-solid fa-chart-line"></i>
                                Bảng Điều Khiển
                            </a>
                        @endif

                        <a href="{{ route('notifications.index') }}" class="dropdown-item">
                            <i class="fa-solid fa-bell"></i>
                            Thông Báo
                        </a>

                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="dropdown-item logout-btn">
                                <i class="fa-solid fa-right-from-bracket"></i>
                                Đăng Xuất
                            </button>
                        </form>
                    </div>
                </div>
            @endguest
        </div>
    </div>
</nav>

<script>
    (function () {
        const toggle = document.getElementById('menuToggle');
        const wrapper = document.querySelector('.navbar .nav-wrapper');
        if (!toggle || !wrapper) return;
        toggle.addEventListener('click', function () {
            const open = wrapper.classList.toggle('active');
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
    })();
</script>
