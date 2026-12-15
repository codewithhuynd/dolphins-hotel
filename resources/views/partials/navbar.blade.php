<nav class="navbar" aria-label="Điều hướng chính">

    <a href="/" class="logo">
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

            <a href="#rooms" class="nav-link nav-rooms">
                <i class="fa-solid fa-bed"></i>
                <span>Phòng</span>
            </a>

            <a href="#about" class="nav-link nav-about">
                <i class="fa-solid fa-circle-info"></i>
                <span>Giới Thiệu</span>
            </a>

            <a href="#services" class="nav-link nav-services">
                <i class="fa-solid fa-bell-concierge"></i>
                <span>Dịch Vụ</span>
            </a>

            <a href="#contact" class="nav-link nav-contact">
                <i class="fa-solid fa-envelope"></i>
                <span>Liên Hệ</span>
            </a>

            @guest
            <a href="{{ route('booking-lookup.show') }}" class="nav-link nav-services">
                <i class="fa-solid fa-magnifying-glass"></i>
                <span>Tra Cứu Đặt Phòng</span>
            </a>
            @endguest

        </div>

        <div class="nav-right">

            @guest

            <a
                href="{{ route('login') }}"
                class="auth-btn login-btn">

                <i class="fa-solid fa-right-to-bracket"></i>

                <span>Đăng Nhập</span>

            </a>

            <a
                href="{{ route('register') }}"
                class="auth-btn register-btn">

                <i class="fa-solid fa-user-plus"></i>

                <span>Đăng Ký</span>

            </a>

            @else

            @php
            $user = auth()->user();
            $unreadNotifications = $user ? $user->unreadNotifications()->latest()->limit(5)->get() : collect();
            $unreadCount = $unreadNotifications->count();
            $latestNotification = $unreadNotifications->first();
            @endphp

            <a href="{{ route('notifications.index') }}"
                class="notification-btn {{ $unreadCount > 0 ? 'has-unread' : '' }}">

                <div class="notification-icon-wrapper">

                    <i class="fa-solid fa-bell notification-icon"></i>

                    @if($unreadCount > 0)

                    <span class="notification-badge">
                        {{ $unreadCount }}
                    </span>

                    <span class="notification-ping"></span>

                    @endif

                </div>

                <span class="notification-text">
                    Thông Báo
                </span>

            </a>

            @if($user->isStaff())

            <a
                href="{{ route($user->homeRouteName()) }}"
                class="btn btn-dark">
                Bảng Điều Khiển
            </a>

            @endif

            <div class="user-dropdown">

                <button class="user-btn" style="display:flex;align-items:center;gap:8px;">
                    @include('partials.user-avatar', ['user' => $user, 'size' => 28])
                    <span>{{ $user->full_name }}</span>
                    <i class="fa-solid fa-chevron-down" aria-hidden="true"></i>
                </button>

                <div class="dropdown-menu">

                    @if($user->role === 'guest')

                    <a
                        href="{{ route('guest.bookings.index') }}"
                        class="dropdown-item">
                        Đặt Phòng Của Tôi
                    </a>

                    <a
                        href="{{ route('profile.edit') }}"
                        class="dropdown-item">
                        Hồ Sơ Cá Nhân
                    </a>

                    @endif

                    <form
                        method="POST"
                        action="{{ route('logout') }}">

                        @csrf

                        <button
                            type="submit"
                            class="dropdown-item logout-btn">
                            Đăng Xuất
                        </button>

                    </form>

                </div>

            </div>

            @endguest

        </div>

    </div>

</nav>