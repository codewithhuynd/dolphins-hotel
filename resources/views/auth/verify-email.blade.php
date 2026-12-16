<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Vui lòng xác thực email | Dolphins Hotel</title>

    @include('partials.tailwind-brand')


    <style>
        .font-serif { font-family: Lora, 'Times New Roman', serif; }
    </style>
</head>

<body class="min-h-screen bg-ivory text-charcoal flex items-center justify-center px-4">

<div class="w-full max-w-3xl bg-white rounded-3xl shadow-2xl overflow-hidden border border-line">

    <div class="grid grid-cols-1 lg:grid-cols-2">

        <div class="hidden lg:block bg-cover bg-center"
             style="background-image:url('https://images.unsplash.com/photo-1505693416388-ac5ce068fe85?auto=format&fit=crop&q=80&w=1200');">
        </div>

        <div class="p-10 lg:p-14">

            <p class="text-sm uppercase tracking-[0.35em] text-wait font-semibold">
                Xác thực Email
            </p>

            <h1 >
                Hoàn tất đăng ký bằng Gmail
            </h1>

            <p class="mt-3 text-sm text-muted leading-relaxed">
                Một liên kết xác thực đã được gửi đến email của bạn. Vui lòng mở Gmail, nhấp vào liên kết để kích hoạt tài khoản.
            </p>

            @if (session('status') === 'verification-link-sent')
                <div class="mt-6 rounded-2xl bg-ok-soft border border-navy p-4 text-ok">
                    <strong>Đã gửi lại!</strong> Email xác thực mới đã được gửi.
                </div>
            @endif

            @if (session('success'))
                <div class="mt-6 rounded-2xl bg-ok-soft border border-navy p-4 text-ok">
                    {{ session('success') }}
                </div>
            @endif

            @if (session('error'))
                <div class="mt-6 rounded-2xl bg-red-50 border border-red-500 p-4 text-red-700">
                    {{ session('error') }}
                </div>
            @endif

            <div class="mt-6 rounded-3xl bg-sand border border-line p-6 space-y-5">

                <div>
                    <p class="text-sm text-muted">Email hiện tại:</p>
                    <p class="text-base text-navy font-semibold">
                        {{ auth()->user()->email }}
                    </p>
                </div>

                <div class="text-sm text-charcoal">
                    <p class="mb-2">Nếu bạn chưa nhận được email:</p>
                    <ul class="list-disc list-inside space-y-1 text-muted">
                        <li>Kiểm tra Spam / Quảng cáo</li>
                        <li>Kiểm tra email đăng ký</li>
                        <li>Gửi lại email xác thực</li>
                    </ul>
                </div>

                <form method="POST" action="{{ route('verification.send') }}">
                    @csrf
                    <button type="submit"
                        class="w-full rounded-xl bg-navy hover:bg-navy-dark transition text-white font-semibold py-3">
                        Gửi lại email xác thực
                    </button>
                </form>

                <form method="POST" action="{{ route('logout') }}" class="text-center">
                    @csrf
                    <button type="submit"
                        class="text-xs uppercase tracking-[0.35em] text-muted hover:text-navy transition">
                        Đăng xuất / Dùng email khác
                    </button>
                </form>

            </div>
        </div>
    </div>
</div>

</body>
</html>
