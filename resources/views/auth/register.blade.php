<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Đăng ký | Dolphins Hotel</title>
    @include('partials.tailwind-brand')

    <style>
        .luxury-input:focus ~ label,
        .luxury-input:not(:placeholder-shown) ~ label {
            transform: translateY(-1.25rem) scale(0.85);
            color: #856830;
        }
    </style>
</head>
<body class="font-sans bg-white md:bg-ivory text-charcoal min-h-screen flex items-center justify-center overflow-x-hidden">

    <div class="w-full min-h-screen flex flex-col md:flex-row shadow-2xl overflow-hidden">

        <div class="relative hidden md:flex md:w-1/2 lg:w-3/5 bg-navy items-center justify-center overflow-hidden">
            <div class="absolute inset-0 bg-cover bg-center transition-transform duration-[10000ms] hover:scale-105"
                 style="background-image: url('https://images.unsplash.com/photo-1542314831-068cd1dbfeeb?auto=format&fit=crop&q=80&w=1600');">
            </div>
            <div class="absolute inset-0 bg-gradient-to-t from-navy-dark via-navy/40 to-transparent"></div>

            <div class="relative z-10 p-12 lg:p-20 flex flex-col justify-between h-full w-full max-w-2xl">
                <div class="flex items-center space-x-3">
                    <span class="font-serif text-2xl tracking-[0.2em] text-gold font-semibold">DOLPHINS HOTEL</span>
                </div>

                <div class="space-y-6 mb-10">
                    <div class="w-16 h-[2px] bg-gold"></div>
                    <h2 class="font-serif text-4xl lg:text-5xl leading-tight text-white font-light">
                        Khởi đầu cho hành trình <br>
                        <span class="italic text-gold font-normal">Đặc Quyền</span> & <span class="font-normal">Thăng Hoa</span>
                    </h2>

                </div>

            </div>
        </div>

        <div class="w-full md:w-1/2 lg:w-2/5 bg-white p-8 sm:p-12 lg:p-16 flex flex-col justify-between relative">

            <div class="flex md:hidden justify-center mb-8">
                <span class="font-serif text-xl tracking-[0.25em] text-gold-text font-bold border-b border-gold pb-2">DOLPHINS HOTEL</span>
            </div>

            <div class="my-auto max-w-md w-full mx-auto space-y-8">
                <div class="text-center md:text-left space-y-2">
                    <span class="text-xs uppercase tracking-[0.3em] text-gold-text font-medium font-semibold">Thành viên mới</span>
                    <h1 class="font-serif text-3xl sm:text-4xl text-navy font-light tracking-wide">Đăng Ký Khách</h1>
                    <p class="text-muted text-sm">Điền thông tin để kiến tạo tài khoản đặc quyền</p>
                </div>

                @if ($errors->any())
                    <div class="bg-red-50 border border-red-200 rounded-lg p-4 text-sm text-red-700 space-y-1 backdrop-blur-sm">
                        <div class="flex items-center space-x-2 text-red-700 font-medium mb-1">
                            <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                            </svg>
                            <span>Đã xảy ra lỗi:</span>
                        </div>
                        <ul class="list-disc pl-5 space-y-1 text-xs text-red-700">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <form method="POST" action="/register" class="space-y-6">
                    @csrf

                    <div class="absolute -left-[9999px] w-px h-px overflow-hidden" aria-hidden="true">
                        <label for="website">Website (để trống)</label>
                        <input type="text" id="website" name="website" value="" tabindex="-1" autocomplete="off">
                    </div>

                    <div class="relative group">
                        <input type="text"
                               name="full_name"
                               value="{{ old('full_name') }}"
                               autocomplete="name"
                               placeholder=" "
                               required
                               class="luxury-input w-full bg-transparent border-b-2 border-line focus:border-gold text-navy py-3 px-1 outline-none transition-all duration-300 tracking-wide text-sm placeholder-transparent">
                        <label class="absolute left-1 top-3 text-muted text-sm tracking-wider pointer-events-none transition-all duration-300 transform origin-left uppercase">
                            Họ và Tên
                        </label>
                        <span class="absolute bottom-0 left-0 w-0 h-[2px] bg-gold transition-all duration-300 group-focus-within:w-full"></span>
                    </div>

                    <div class="relative group">
                        <input type="email"
                               name="email"
                               value="{{ old('email') }}"
                               autocomplete="email"
                               placeholder=" "
                               required
                               class="luxury-input w-full bg-transparent border-b-2 border-line focus:border-gold text-navy py-3 px-1 outline-none transition-all duration-300 tracking-wide text-sm placeholder-transparent">
                        <label class="absolute left-1 top-3 text-muted text-sm tracking-wider pointer-events-none transition-all duration-300 transform origin-left uppercase">
                            Địa chỉ Email
                        </label>
                        <span class="absolute bottom-0 left-0 w-0 h-[2px] bg-gold transition-all duration-300 group-focus-within:w-full"></span>
                    </div>

                    <div class="relative group">
                        <input type="tel"
                               name="phone"
                               value="{{ old('phone') }}"
                               autocomplete="tel"
                               placeholder=" "
                               required
                               class="luxury-input w-full bg-transparent border-b-2 border-line focus:border-gold text-navy py-3 px-1 outline-none transition-all duration-300 tracking-wide text-sm placeholder-transparent">
                        <label class="absolute left-1 top-3 text-muted text-sm tracking-wider pointer-events-none transition-all duration-300 transform origin-left uppercase">
                            Số điện thoại
                        </label>
                        <span class="absolute bottom-0 left-0 w-0 h-[2px] bg-gold transition-all duration-300 group-focus-within:w-full"></span>
                    </div>

                    <div class="relative group">
                        <input type="password"
                               name="password"
                               placeholder=" "
                               required
                               class="luxury-input w-full bg-transparent border-b-2 border-line focus:border-gold text-navy py-3 px-1 outline-none transition-all duration-300 tracking-wide text-sm placeholder-transparent">
                        <label class="absolute left-1 top-3 text-muted text-sm tracking-wider pointer-events-none transition-all duration-300 transform origin-left uppercase">
                            Mật khẩu bảo mật
                        </label>
                        <span class="absolute bottom-0 left-0 w-0 h-[2px] bg-gold transition-all duration-300 group-focus-within:w-full"></span>
                    </div>

                    <div class="relative group">
                        <input type="password"
                               name="password_confirmation"
                               placeholder=" "
                               required
                               class="luxury-input w-full bg-transparent border-b-2 border-line focus:border-gold text-navy py-3 px-1 outline-none transition-all duration-300 tracking-wide text-sm placeholder-transparent">
                        <label class="absolute left-1 top-3 text-muted text-sm tracking-wider pointer-events-none transition-all duration-300 transform origin-left uppercase">
                            Xác nhận mật khẩu
                        </label>
                        <span class="absolute bottom-0 left-0 w-0 h-[2px] bg-gold transition-all duration-300 group-focus-within:w-full"></span>
                    </div>

                    <p class="text-xs text-muted tracking-wide -mt-2">Mật khẩu tối thiểu 8 ký tự, gồm cả chữ và số.</p>

                    <button type="submit"
                            class="w-full bg-navy text-white font-semibold text-sm py-3.5 px-6 rounded-xl hover:bg-navy-dark focus:outline-none focus:ring-2 focus:ring-navy focus:ring-offset-2 focus:ring-offset-ivory transform active:scale-[0.98] transition-all duration-300">
                        Đăng Ký Ngay
                    </button>
                </form>

                <div class="relative flex items-center justify-center my-6">
                    <div class="border-t border-line w-full"></div>
                    <span class="absolute bg-white px-4 text-xs tracking-widest text-muted uppercase">Hoặc</span>
                </div>

                <div class="flex justify-between items-center text-xs tracking-wider text-muted border-t border-line pt-6">
                    <a href="{{ route('home') }}" class="flex items-center space-x-1.5 hover:text-navy transition-all duration-300 group">
                        <svg class="w-3.5 h-3.5 transform group-hover:-translate-x-1 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
                        </svg>
                        <span>Quay về Trang chủ</span>
                    </a>
                    <a href="{{ route('login') }}" class="flex items-center space-x-1.5 hover:text-navy transition-all duration-300 group">
                        <span>Đã là hội viên? Đăng nhập</span>
                        <svg class="w-3.5 h-3.5 transform group-hover:translate-x-1 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"/>
                        </svg>
                    </a>
                </div>
            </div>

        </div>
    </div>

</body>
</html>