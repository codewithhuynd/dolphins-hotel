@extends('host.layouts.app')

@section('title', 'Tạo tài khoản nhân viên')

@section('content')

<style>
    .form-container {
        font-family: inherit;
        max-width: 500px;
        margin: 2rem auto;
        padding: 0 20px;
        color: #23272E;
    }
    .form-container h1 {
        font-size: 1.75rem;
        font-weight: 700;
        color: #1C3557;
        margin-top: 0;
        margin-bottom: 1.5rem;
        text-align: center;
    }

    .error-alert {
        background-color: #FBF0EE;
        border: 1px solid #FBE7E5;
        border-radius: 8px;
        padding: 1rem;
        margin-bottom: 1.5rem;
    }
    .error-alert-title {
        font-size: 0.9rem;
        font-weight: 700;
        color: #A3302A;
        margin-bottom: 0.5rem;
    }
    .error-list {
        margin: 0;
        padding-left: 1.25rem;
        font-size: 0.875rem;
        color: #8A2722;
    }
    .error-list li {
        margin-bottom: 0.25rem;
    }

    .form-card {
        background: white;
        padding: 2rem;
        border-radius: 12px;
        border: 1px solid #E3E2DC;
        box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05), 0 2px 4px -1px rgba(0, 0, 0, 0.03);
    }

    .form-group {
        display: flex;
        flex-direction: column;
        gap: 0.5rem;
        margin-bottom: 1.25rem;
    }
    .form-group label {
        font-size: 0.85rem;
        font-weight: 600;
        color: #3F4651;
    }

    .form-control {
        width: 100%;
        padding: 11px 14px;
        font-size: 0.95rem;
        border: 1px solid #CFCDC4;
        border-radius: 8px;
        color: #1C3557;
        background-color: #fff;
        box-sizing: border-box;
        transition: border-color 0.15s ease, box-shadow 0.15s ease;
    }
    .form-control:focus {
        outline: none;
        border-color: #1C3557;
        box-shadow: 0 0 0 3px rgba(28, 53, 87, 0.1);
    }
    .form-control::placeholder {
        color: #5A626E;
    }

    .btn-submit {
        width: 100%;
        padding: 12px 24px;
        background: #1C3557;
        color: white;
        border: none;
        border-radius: 8px;
        cursor: pointer;
        font-size: 0.95rem;
        font-weight: 600;
        margin-top: 0.5rem;
        transition: background-color 0.15s ease;
    }
    .btn-submit:hover {
        background: #142844;
    }

    .form-footer-nav {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-top: 1.5rem;
        padding: 0 4px;
        font-size: 0.875rem;
    }
    .form-link {
        color: #5A626E;
        text-decoration: none;
        transition: color 0.15s ease;
    }
    .form-link:hover {
        color: #1C3557;
        text-decoration: underline;
    }
    .invite-note {
        background: #FBFAF6;
        border: 1px solid #E3E2DC;
        border-radius: 8px;
        padding: 12px 14px;
        font-size: 0.85rem;
        line-height: 1.6;
        color: #3F4651;
        margin: 0 0 1rem;
    }
    .nav-divider {
        color: #CFCDC4;
    }
</style>

<div class="form-container">

    <h1>Tạo tài khoản nhân viên</h1>

    @if ($errors->any())
        <div class="error-alert">
            <div class="error-alert-title">Vui lòng kiểm tra lại thông tin:</div>
            <ul class="error-list">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="form-card">
        <form method="POST" action="{{ route('host.register-host.store') }}">
            @csrf

            <div class="form-group">
                <label for="full_name">Họ và tên</label>
                <input
                    type="text"
                    name="full_name"
                    id="full_name"
                    class="form-control"
                    placeholder="Nhập họ và tên"
                    value="{{ old('full_name') }}"
                >
            </div>

            <div class="form-group">
                <label for="email">Địa chỉ Email</label>
                <input
                    type="email"
                    name="email"
                    id="email"
                    class="form-control"
                    placeholder="name@example.com"
                    value="{{ old('email') }}"
                >
            </div>

            <div class="form-group">
                <label for="role">Vai trò</label>
                <select name="role" id="role" class="form-control">
                    @foreach ([\App\Enums\UserRole::Receptionist, \App\Enums\UserRole::Host] as $staffRole)
                        <option value="{{ $staffRole->value }}" @selected(old('role', 'receptionist') === $staffRole->value)>
                            {{ $staffRole->label() }}
                        </option>
                    @endforeach
                </select>
            </div>

            <p class="invite-note">
                Nhân viên sẽ nhận <strong>email mời</strong> và tự đặt mật khẩu của mình.
                Link có hiệu lực <strong>72 giờ</strong>; hết hạn thì bấm "Gửi lại lời mời" ở trang Người dùng.
            </p>

            <button type="submit" class="btn-submit">
                Gửi lời mời
            </button>
        </form>
    </div>

    <div class="form-footer-nav">
        <a href="{{ route('host.dashboard') }}" class="form-link">
            ← Về Host Dashboard
        </a>
        <span class="nav-divider">·</span>
        <a href="{{ route('home') }}" class="form-link">
            Trang chủ
        </a>
    </div>

</div>

@endsection