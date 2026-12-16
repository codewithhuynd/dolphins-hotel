<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kích hoạt tài khoản nhân viên | Dolphins Hotel</title>
    @include('partials.tailwind-brand')
</head>
<body class="min-h-screen bg-ivory text-charcoal flex items-center justify-center px-4 font-sans">
    <main class="w-full max-w-md rounded-2xl border border-line bg-white p-8 shadow-2xl sm:p-12">
        <p class="text-xs uppercase tracking-[0.3em] text-wait">Nhân viên mới</p>
        <h1 class="mt-3 font-serif text-3xl text-navy">Kích hoạt tài khoản</h1>
        <p class="mt-3 text-sm leading-relaxed text-muted">
            Tự đặt mật khẩu cho tài khoản của bạn: tối thiểu 8 ký tự, gồm cả chữ và số.
        </p>

        @if ($errors->any())
            <div class="mt-6 rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-700">
                @foreach ($errors->all() as $error)
                    <p>{{ $error }}</p>
                @endforeach
            </div>
        @endif

        <form method="POST" action="{{ route('staff-invitation.accept') }}" class="mt-8 space-y-5">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <div>
                <label for="email" class="mb-2 block text-sm text-charcoal">Email được mời</label>
                <input id="email" name="email" type="email" value="{{ old('email', $email) }}" required readonly
                       class="w-full rounded-lg border border-line bg-sand px-4 py-3 text-muted outline-none">
            </div>
            <div>
                <label for="password" class="mb-2 block text-sm text-charcoal">Mật khẩu</label>
                <input id="password" name="password" type="password" required autocomplete="new-password"
                       class="w-full rounded-lg border border-line bg-white px-4 py-3 text-navy outline-none transition focus:border-gold">
            </div>
            <div>
                <label for="password_confirmation" class="mb-2 block text-sm text-charcoal">Xác nhận mật khẩu</label>
                <input id="password_confirmation" name="password_confirmation" type="password" required
                       autocomplete="new-password"
                       class="w-full rounded-lg border border-line bg-white px-4 py-3 text-navy outline-none transition focus:border-gold">
            </div>
            <button type="submit"
                    class="w-full rounded-xl bg-navy py-3 font-semibold text-white transition hover:bg-navy-dark">
                Kích hoạt tài khoản
            </button>
        </form>
    </main>
</body>
</html>
