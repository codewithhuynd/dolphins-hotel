<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Đặt lại mật khẩu | Dolphins Hotel</title>
    @include('partials.tailwind-brand')
</head>
<body class="min-h-screen bg-ivory text-charcoal flex items-center justify-center px-4 font-sans">
    <main class="w-full max-w-md rounded-2xl border border-line bg-white p-8 shadow-2xl sm:p-12">
        <p class="text-xs uppercase tracking-[0.3em] text-wait">Bảo mật tài khoản</p>
        <h1 class="mt-3 font-serif text-3xl text-navy">Đặt lại mật khẩu</h1>
        <p class="mt-3 text-sm leading-relaxed text-muted">
            Tạo mật khẩu mới có ít nhất 8 ký tự, gồm cả chữ và số.
        </p>

        @if ($errors->any())
            <div class="mt-6 rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-700">
                @foreach ($errors->all() as $error)
                    <p>{{ $error }}</p>
                @endforeach
            </div>
        @endif

        <form method="POST" action="{{ route('password.update') }}" class="mt-8 space-y-5">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <div>
                <label for="email" class="mb-2 block text-sm text-charcoal">Địa chỉ email</label>
                <input id="email" name="email" type="email" value="{{ old('email', $email) }}" required
                       autocomplete="email"
                       class="w-full rounded-lg border border-line bg-white px-4 py-3 text-navy outline-none transition focus:border-gold">
            </div>
            <div>
                <label for="password" class="mb-2 block text-sm text-charcoal">Mật khẩu mới</label>
                <input id="password" name="password" type="password" required autocomplete="new-password"
                       class="w-full rounded-lg border border-line bg-white px-4 py-3 text-navy outline-none transition focus:border-gold">
            </div>
            <div>
                <label for="password_confirmation" class="mb-2 block text-sm text-charcoal">Xác nhận mật khẩu mới</label>
                <input id="password_confirmation" name="password_confirmation" type="password" required
                       autocomplete="new-password"
                       class="w-full rounded-lg border border-line bg-white px-4 py-3 text-navy outline-none transition focus:border-gold">
            </div>
            <button type="submit"
                    class="w-full rounded-xl bg-navy py-3 font-semibold text-white transition hover:bg-navy-dark">
                Cập nhật mật khẩu
            </button>
        </form>
    </main>
</body>
</html>
