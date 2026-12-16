@extends('host.layouts.app')

@section('title', 'Chỉnh sửa người dùng')

@section('content')

<div style="
    font-family: inherit;
    max-width:760px;
;">

    <div style="
        display:flex;
        justify-content:space-between;
        align-items:center;
        gap:16px;
        margin-bottom:28px;
        flex-wrap:wrap;
    ">

        <div>

            <p style="
                font-size:12px;
                text-transform:uppercase;
                letter-spacing:2px;
                color:#1F6B3A;
                font-weight:700;
                margin-bottom:6px;
            ">
                Quản lý người dùng
            </p>

            <h1 style="
                font-size:36px;
                font-weight:800;
                color:#1C3557;
                line-height:1.2;
            ">
                Chỉnh sửa người dùng
            </h1>

        </div>

        <a href="{{ route('host.users.index') }}"
            style="
                display:inline-flex;
                align-items:center;
                gap:10px;
                padding:14px 18px;
                border-radius:16px;
                background:white;
                border:1px solid #E3E2DC;
                color:#2C3139;
                text-decoration:none;
                font-size:14px;
                font-weight:700;
                transition:0.25s ease;
                box-shadow:0 8px 20px rgba(28, 53, 87,0.05);
            "
            onmouseover="this.style.transform='translateY(-2px)'"
            onmouseout="this.style.transform='translateY(0)'">

            ← Quay lại danh sách

        </a>

    </div>

    <div style="
        background:white;
        border-radius:30px;
        overflow:hidden;
        border:1px solid #E3E2DC;
        box-shadow:0 20px 45px rgba(28, 53, 87,0.06);
    ">

        <div style="
            padding:28px 32px;
            border-bottom:1px solid #F3F1EA;
            background:linear-gradient(to right,#ffffff,#FBFAF6);
        ">

            <div style="
                display:flex;
                align-items:center;
                gap:18px;
            ">

                <div style="
                    width:68px;
                    height:68px;
                    border-radius:22px;
                    background:linear-gradient(135deg,#1C3557,#1C3557);
                    color:white;
                    display:flex;
                    align-items:center;
                    justify-content:center;
                    font-size:26px;
                    font-weight:800;
                    box-shadow:0 15px 30px rgba(28, 53, 87,0.2);
                ">
                    {{ strtoupper(substr($user->full_name, 0, 1)) }}
                </div>

                <div>

                    <h2 style="
                        font-size:24px;
                        font-weight:800;
                        color:#1C3557;
                        margin-bottom:4px;
                    ">
                        {{ $user->full_name }}
                    </h2>

                    <p style="
                        color:#5A626E;
                        font-size:14px;
                    ">
                        {{ $user->email }}
                    </p>

                </div>

            </div>

        </div>

        <form method="POST"
            action="{{ route('host.users.update', $user) }}"
            style="
                padding:32px;
            ">

            @csrf
            @method('PUT')

            @if($errors->any())
                <div style="padding:14px 16px;background:#FBF0EE;border-left:4px solid #A3302A;border-radius:8px;margin-bottom:22px;color:#8A2722;font-weight:600;">
                    {{ $errors->first() }}
                </div>
            @endif

            <div style="margin-bottom:26px;">

                <label style="
                    display:block;
                    margin-bottom:10px;
                    font-size:13px;
                    font-weight:700;
                    color:#2C3139;
                    text-transform:uppercase;
                    letter-spacing:1px;
                ">
                    <i class="fa-solid fa-user" aria-hidden="true"></i> Họ và tên
                </label>

                <input
                    type="text"
                    name="full_name"
                    value="{{ $user->full_name }}"
                    placeholder="Nhập họ và tên..."
                    style="
                        width:100%;
                        padding:16px 18px;
                        border-radius:18px;
                        border:1px solid #E3E2DC;
                        background:#FBFAF6;
                        font-size:15px;
                        color:#1C3557;
                        outline:none;
                        transition:0.25s ease;
                        box-sizing:border-box;
                    "
                    onfocus="this.style.borderColor='#1C3557';this.style.background='white';this.style.boxShadow='0 0 0 4px rgba(28,53,87,0.12)'"
                    onblur="this.style.borderColor='#E3E2DC';this.style.background='#FBFAF6';this.style.boxShadow='none'">

            </div>

            <div style="margin-bottom:26px;">

                <label style="
                    display:block;
                    margin-bottom:10px;
                    font-size:13px;
                    font-weight:700;
                    color:#2C3139;
                    text-transform:uppercase;
                    letter-spacing:1px;
                ">
                    <i class="fa-solid fa-phone" aria-hidden="true"></i> Số điện thoại
                </label>

                <input
                    type="text"
                    name="phone"
                    value="{{ $user->phone }}"
                    placeholder="Nhập số điện thoại..."
                    style="
                        width:100%;
                        padding:16px 18px;
                        border-radius:18px;
                        border:1px solid #E3E2DC;
                        background:#FBFAF6;
                        font-size:15px;
                        color:#1C3557;
                        outline:none;
                        transition:0.25s ease;
                        box-sizing:border-box;
                    "
                    onfocus="this.style.borderColor='#1C3557';this.style.background='white';this.style.boxShadow='0 0 0 4px rgba(28,53,87,0.12)'"
                    onblur="this.style.borderColor='#E3E2DC';this.style.background='#FBFAF6';this.style.boxShadow='none'">

            </div>

            <div style="margin-bottom:32px;">

                <label style="
                    display:block;
                    margin-bottom:10px;
                    font-size:13px;
                    font-weight:700;
                    color:#2C3139;
                    text-transform:uppercase;
                    letter-spacing:1px;
                ">
                    <i class="fa-solid fa-cake-candles" aria-hidden="true"></i> Ngày sinh
                </label>

                <input
                    type="date"
                    name="birthday"
                    value="{{ $user->birthday }}"
                    style="
                        width:100%;
                        padding:16px 18px;
                        border-radius:18px;
                        border:1px solid #E3E2DC;
                        background:#FBFAF6;
                        font-size:15px;
                        color:#1C3557;
                        outline:none;
                        transition:0.25s ease;
                        box-sizing:border-box;
                        font-family: inherit;
                    "
                    onfocus="this.style.borderColor='#1C3557';this.style.background='white';this.style.boxShadow='0 0 0 4px rgba(28,53,87,0.12)'"
                    onblur="this.style.borderColor='#E3E2DC';this.style.background='#FBFAF6';this.style.boxShadow='none'">

            </div>

            <div style="
                display:flex;
                align-items:center;
                gap:14px;
                flex-wrap:wrap;
                padding-top:10px;
                border-top:1px solid #F3F1EA;
            ">

                <button
                    type="submit"
                    style="
                        border:none;
                        cursor:pointer;
                        padding:16px 28px;
                        border-radius:18px;
                        background:linear-gradient(135deg,#1C3557,#1C3557);
                        color:white;
                        font-size:15px;
                        font-weight:800;
                        box-shadow:0 15px 30px rgba(28, 53, 87,0.2);
                        transition:0.25s ease;
                    "
                    onmouseover="this.style.transform='translateY(-2px)'"
                    onmouseout="this.style.transform='translateY(0)'">

                    <i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Lưu thay đổi

                </button>

                <a href="{{ route('host.users.index') }}"
                    style="
                        display:inline-flex;
                        align-items:center;
                        justify-content:center;
                        padding:16px 24px;
                        border-radius:18px;
                        border:1px solid #E3E2DC;
                        background:white;
                        color:#3F4651;
                        text-decoration:none;
                        font-size:15px;
                        font-weight:700;
                        transition:0.25s ease;
                    "
                    onmouseover="this.style.background='#FBFAF6'"
                    onmouseout="this.style.background='white'">

                    Hủy bỏ

                </a>

            </div>

        </form>

    </div>

</div>

@endsection