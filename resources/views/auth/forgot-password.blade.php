<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Quên mật khẩu | Dolphins Hotel</title>
    @include('partials.tailwind-brand')
</head>
<body class="min-h-screen bg-ivory text-charcoal flex items-center justify-center px-4 font-sans">
    <main class="w-full max-w-md rounded-2xl border border-line bg-white p-8 shadow-2xl sm:p-12">
        <p class="text-xs uppercase tracking-[0.3em] text-wait">Khôi phục tài khoản</p>
        <h1 class="mt-3 font-serif text-3xl text-navy">Quên mật khẩu?</h1>
        <p class="mt-3 text-sm leading-relaxed text-muted">
            Nhập email đã đăng ký. Nếu email tồn tại, chúng tôi sẽ gửi liên kết đặt lại mật khẩu.
        </p>

        @if (session('status'))
            <div class="mt-6 rounded-lg border border-ok-line bg-ok-soft p-4 text-sm text-ok">
                {{ session('status') }}
            </div>
        @endif

        @if ($errors->any())
            <div class="mt-6 rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-700">
                @foreach ($errors->all() as $error)
                    <p>{{ $error }}</p>
                @endforeach
            </div>
        @endif

        <form method="POST" action="{{ route('password.email') }}" class="mt-8 space-y-5">
            @csrf
            <div>
                <label for="email" class="mb-2 block text-sm text-charcoal">Địa chỉ email</label>
                <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus
                       autocomplete="email"
                       class="w-full rounded-lg border border-line bg-white px-4 py-3 text-navy outline-none transition focus:border-gold">
            </div>
            <button type="submit"
                    class="w-full rounded-xl bg-navy py-3 font-semibold text-white transition hover:bg-navy-dark">
                Gửi liên kết đặt lại mật khẩu
            </button>
        </form>

        <a href="{{ route('login') }}" class="mt-6 block text-center text-sm text-muted transition hover:text-wait">
            Quay lại đăng nhập
        </a>
    </main>
</body>
</html>
