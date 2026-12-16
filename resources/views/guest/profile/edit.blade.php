@extends('layouts.guest')

@section('title', 'Hồ Sơ Cá Nhân | Dolphins Hotel')

@push('scripts')
    <script>
        document.getElementById('avatar-input')?.addEventListener('change', function () {
            const file = this.files[0];
            if (!file) return;

            const preview = document.getElementById('avatar-preview');
            preview.src = URL.createObjectURL(file);
            preview.classList.remove('hidden');
            document.getElementById('avatar-current').classList.add('hidden');
            document.getElementById('avatar-save').classList.remove('hidden');
        });
    </script>
@endpush

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/pages/guest-profile-edit.css') }}">
@endpush

@section('content')

<div class="max-w-6xl mx-auto px-4 md:px-8">

    <div class="glass-card rounded-2xl p-8 md:p-10 mb-10 relative overflow-hidden">

        <div class="absolute top-0 right-0 w-72 h-72 bg-navy-soft blur-3xl rounded-full"></div>

        <div class="relative z-10 flex flex-col md:flex-row md:items-center gap-8">

            <div class="flex flex-col items-center gap-3 shrink-0">

                <div id="avatar-current" class="shadow-xl rounded-full">
                    @include('partials.user-avatar', ['user' => $user, 'size' => 112])
                </div>

                <img id="avatar-preview" alt="Xem trước ảnh đại diện"
                     class="hidden w-28 h-28 rounded-full object-cover border border-line shadow-xl">

                <form method="POST" action="{{ route('profile.avatar.update') }}" enctype="multipart/form-data"
                      class="flex flex-col items-center gap-2">
                    @csrf

                    <label class="cursor-pointer text-sm text-navy hover:text-navy">
                        <i class="fa-solid fa-camera mr-1"></i>
                        {{ $user->avatar_path ? 'Đổi ảnh' : 'Chọn ảnh' }}
                        <input id="avatar-input" type="file" name="avatar" accept="image/jpeg,image/png,image/webp" class="hidden" required>
                    </label>

                    <button id="avatar-save" type="submit"
                            class="hidden text-xs font-semibold px-4 py-2 rounded-full bg-navy hover:bg-navy text-white">
                        Lưu ảnh
                    </button>
                </form>

                @if($user->avatar_path)
                    <form method="POST" action="{{ route('profile.avatar.destroy') }}">
                        @csrf @method('DELETE')
                        <button type="submit" onclick="return confirm('Xoá ảnh đại diện?')"
                                class="text-xs text-muted hover:text-red-700">Xoá ảnh</button>
                    </form>
                @endif

                <p class="text-[11px] text-muted text-center leading-4">JPG, PNG, WEBP<br>tối đa 2MB</p>
            </div>

            <div>

                <div class="inline-flex items-center gap-2 px-4 py-2 rounded-full bg-white border border-line mb-4 text-sm text-navy font-semibold">

                    <i class="fa-solid fa-crown"></i>

                    Hội Viên Đặc Quyền

                </div>

                <h1 class="font-serif text-3xl md:text-4xl font-semibold mb-3">

                    Xin chào,
                    {{ $user->full_name }}

                </h1>

                <p class="text-charcoal leading-8 max-w-2xl">

                    Quản lý thông tin tài khoản,
                    bảo mật và trải nghiệm cá nhân của bạn
                    tại Dolphins Hotel.

                </p>

            </div>

        </div>

    </div>

    @if(session('success'))

        <div class="mb-8 rounded-2xl border border-ok-line bg-ok-soft px-5 py-4 text-ok flex items-center gap-3">

            <i class="fa-solid fa-circle-check"></i>

            <span>{{ session('success') }}</span>

        </div>

    @endif

    @if(session('error'))

        <div class="mb-8 rounded-2xl border border-red-200 bg-red-50 px-5 py-4 text-red-700 flex items-center gap-3">

            <i class="fa-solid fa-circle-xmark"></i>

            <span>{{ session('error') }}</span>

        </div>

    @endif

    @if($errors->any())

        <div class="mb-8 rounded-2xl border border-red-200 bg-red-50 px-5 py-5">

            <div class="flex items-center gap-2 text-red-700 font-semibold mb-3">

                <i class="fa-solid fa-triangle-exclamation"></i>

                <span>Thông tin chưa hợp lệ</span>

            </div>

            <ul class="list-disc pl-5 text-sm text-red-700 space-y-1">

                @foreach($errors->all() as $error)

                    <li>{{ $error }}</li>

                @endforeach

            </ul>

        </div>

    @endif

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">

        <div class="glass-card rounded-2xl p-8">

            <div class="flex items-center gap-3 mb-8">

                <div class="w-12 h-12 rounded-2xl bg-navy-soft flex items-center justify-center text-navy">

                    <i class="fa-solid fa-user text-lg"></i>

                </div>

                <div>

                    <h2 class="font-serif text-2xl">
                        Thông Tin Cá Nhân
                    </h2>

                    <p class="text-muted text-sm mt-1">
                        Cập nhật hồ sơ của bạn
                    </p>

                </div>

            </div>

            <form method="POST"
                action="{{ route('profile.update') }}"
                class="space-y-5">

                @csrf

                <div>

                    <label class="block text-sm text-charcoal mb-2">
                        Họ và tên
                    </label>

                    <input
                        type="text"
                        name="full_name"
                        value="{{ old('full_name', $user->full_name) }}"
                        class="glass-input"
                        placeholder="Nhập họ tên"
                        required
                        minlength="2"
                        maxlength="100">
                </div>

                <div>

                    <label class="block text-sm text-charcoal mb-2">
                        Email
                    </label>

                    <input
                        type="email"
                        name="email"
                        value="{{ old('email', $user->email) }}"
                        class="glass-input"
                        placeholder="Nhập email"
                        autocomplete="email"
                        required
                        maxlength="255">

                    <p class="text-xs text-muted mt-2">
                        Đổi email: email mới chỉ được áp dụng sau khi bạn bấm link xác nhận gửi tới email đó.
                    </p>
                </div>

                <div>

                    <label class="block text-sm text-charcoal mb-2">
                        Số điện thoại
                    </label>

                    <input
                        type="text"
                        name="phone"
                        value="{{ old('phone', $user->phone) }}"
                        class="glass-input"
                        placeholder="Ví dụ: 0901234567"
                        autocomplete="tel"
                        required
                        maxlength="20">
                </div>

                <div>

                    <label class="block text-sm text-charcoal mb-2">
                        Ngày sinh
                    </label>

                    <input
                        type="date"
                        name="birthday"
                        value="{{ old('birthday', optional($user->birthday)->format('Y-m-d')) }}"
                        class="glass-input"
                        max="{{ now()->format('Y-m-d') }}">
                </div>

                <button type="submit"
                    class="btn-primary btn-blue">

                    Cập Nhật Thông Tin

                </button>

            </form>

            @if($user->pending_email)
                <div class="mt-6 rounded-2xl border border-gold bg-wait-soft px-5 py-4 text-sm text-wait">
                    <p>
                        <i class="fa-solid fa-envelope-circle-check mr-1"></i>
                        Đang chờ xác nhận email mới <strong>{{ $user->pending_email }}</strong>.
                        Hãy mở hộp thư đó và bấm link xác nhận. Hiện bạn vẫn đăng nhập bằng <strong>{{ $user->email }}</strong>.
                    </p>
                    <form method="POST" action="{{ route('profile.email.cancel') }}" class="mt-3">
                        @csrf
                        <button type="submit" class="underline text-wait hover:text-navy">Huỷ đổi email</button>
                    </form>
                </div>
            @endif

        </div>

        <div class="glass-card rounded-2xl p-8">

            <div class="flex items-center gap-3 mb-8">

                <div class="w-12 h-12 rounded-2xl bg-white flex items-center justify-center text-navy">

                    <i class="fa-solid fa-lock text-lg"></i>

                </div>

                <div>

                    <h2 class="font-serif text-2xl">
                        Đổi Mật Khẩu
                    </h2>

                    <p class="text-muted text-sm mt-1">
                        Bảo vệ tài khoản của bạn bằng xác nhận email
                    </p>

                </div>

            </div>

            <form method="POST"
                action="{{ route('profile.change-password') }}"
                class="space-y-5">

                @csrf

                <div>

                    <label class="block text-sm text-charcoal mb-2">
                        Mật khẩu hiện tại
                    </label>

                    <input
                        type="password"
                        name="current_password"
                        class="glass-input"
                        placeholder="••••••••"
                        required>
                </div>

                <div>

                    <label class="block text-sm text-charcoal mb-2">
                        Mật khẩu mới
                    </label>

                    <input
                        type="password"
                        name="new_password"
                        class="glass-input"
                        placeholder="••••••••"
                        required
                        minlength="8">
                </div>

                <div>

                    <label class="block text-sm text-charcoal mb-2">
                        Xác nhận mật khẩu
                    </label>

                    <input
                        type="password"
                        name="new_password_confirmation"
                        class="glass-input"
                        placeholder="••••••••"
                        required>
                </div>

                <p class="text-xs text-muted leading-6">
                    Sau khi gửi yêu cầu, hệ thống sẽ tạo link xác nhận có hiệu lực 15 phút và gửi về email của bạn.
                </p>

                <button type="submit"
                    class="btn-primary btn-dark">

                    Đổi Mật Khẩu

                </button>

            </form>

        </div>

    </div>

</div>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        @if($errors->any())
            const messages = @json($errors->all());
            const text = 'Thông tin chưa hợp lệ:\n' + messages
                .map((message, index) => (index + 1) + '. ' + message)
                .join('\n');

            window.alert(text);
        @endif
    });
</script>
@endsection
