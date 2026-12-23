@extends('host.layouts.app')

@section('title', 'Chi tiết người dùng')

@section('content')

<div style="
    font-family: inherit;
">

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
                Chi tiết người dùng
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
        margin-bottom:30px;
    ">

        <div style="
            padding:32px;
            border-bottom:1px solid #F3F1EA;
            background:linear-gradient(to right,#ffffff,#FBFAF6);
        ">

            <div style="
                display:flex;
                align-items:center;
                gap:20px;
                flex-wrap:wrap;
            ">

                <div style="
                    width:80px;
                    height:80px;
                    border-radius:24px;
                    background:linear-gradient(135deg,#1C3557,#1C3557);
                    color:white;
                    display:flex;
                    align-items:center;
                    justify-content:center;
                    font-size:32px;
                    font-weight:800;
                    box-shadow:0 18px 35px rgba(28, 53, 87,0.2);
                ">
                    {{ strtoupper(substr($user->full_name, 0, 1)) }}
                </div>

                <div>

                    <h2 style="
                        font-size:30px;
                        font-weight:800;
                        color:#1C3557;
                        margin-bottom:6px;
                    ">
                        {{ $user->full_name }}
                    </h2>

                    <p style="
                        color:#5A626E;
                        font-size:15px;
                        margin-bottom:10px;
                    ">
                        {{ $user->email }}
                    </p>

                    @php
                        $roleText = 'Khách hàng';
                        $roleBg = '#E3F1E7';
                        $roleColor = '#1F6B3A';

                        if($user->isHost()) {
                            $roleText = 'Quản trị viên';
                            $roleBg = '#E4EAF2';
                            $roleColor = '#142844';
                        } elseif ($user->isReceptionist()) {
                            $roleText = 'Lễ tân';
                            $roleBg = '#FBF0D9';
                            $roleColor = '#7A5A12';
                        }
                    @endphp

                    <span style="
                        display:inline-flex;
                        align-items:center;
                        gap:8px;
                        padding:10px 14px;
                        border-radius:999px;
                        background:{{ $roleBg }};
                        color:{{ $roleColor }};
                        font-size:13px;
                        font-weight:700;
                    ">

                        <span style="
                            width:8px;
                            height:8px;
                            border-radius:999px;
                            background:{{ $roleColor }};
                        "></span>

                        {{ $roleText }}

                    </span>

                </div>

            </div>

        </div>

        <div style="
            padding:32px;
        ">

            <div style="
                display:grid;
                grid-template-columns:repeat(auto-fit,minmax(240px,1fr));
                gap:24px;
            ">

                <div style="
                    padding:24px;
                    border-radius:22px;
                    background:#FBFAF6;
                    border:1px solid #E3E2DC;
                ">

                    <p style="
                        font-size:12px;
                        text-transform:uppercase;
                        letter-spacing:1px;
                        color:#5A626E;
                        font-weight:700;
                        margin-bottom:10px;
                    ">
                        <i class="fa-solid fa-user" aria-hidden="true"></i> Họ và tên
                    </p>

                    <h3 style="
                        font-size:18px;
                        color:#1C3557;
                        font-weight:700;
                    ">
                        {{ $user->full_name }}
                    </h3>

                </div>

                <div style="
                    padding:24px;
                    border-radius:22px;
                    background:#FBFAF6;
                    border:1px solid #E3E2DC;
                ">

                    <p style="
                        font-size:12px;
                        text-transform:uppercase;
                        letter-spacing:1px;
                        color:#5A626E;
                        font-weight:700;
                        margin-bottom:10px;
                    ">
                        <i class="fa-solid fa-envelope" aria-hidden="true"></i> Địa chỉ email
                    </p>

                    <h3 style="
                        font-size:18px;
                        color:#1C3557;
                        font-weight:700;
                        word-break:break-word;
                    ">
                        {{ $user->email }}
                    </h3>

                </div>

                <div style="
                    padding:24px;
                    border-radius:22px;
                    background:#FBFAF6;
                    border:1px solid #E3E2DC;
                ">

                    <p style="
                        font-size:12px;
                        text-transform:uppercase;
                        letter-spacing:1px;
                        color:#5A626E;
                        font-weight:700;
                        margin-bottom:10px;
                    ">
                        <i class="fa-solid fa-phone" aria-hidden="true"></i> Số điện thoại
                    </p>

                    <h3 style="
                        font-size:18px;
                        color:#1C3557;
                        font-weight:700;
                    ">
                        {{ $user->phone ?: 'Chưa cập nhật' }}
                    </h3>

                </div>

            </div>

        </div>

    </div>

    <div style="
        display:flex;
        justify-content:space-between;
        align-items:center;
        margin-bottom:18px;
        flex-wrap:wrap;
        gap:12px;
    ">

        <div>

            <h2 style="
                font-size:28px;
                font-weight:800;
                color:#1C3557;
                margin-bottom:4px;
            ">
                Lịch sử đặt phòng
            </h2>

            <p style="
                color:#5A626E;
                font-size:14px;
            ">
                Theo dõi toàn bộ đơn đặt phòng của người dùng này.
            </p>

        </div>

        <div style="
            background:white;
            border:1px solid #E3E2DC;
            padding:14px 18px;
            border-radius:18px;
            box-shadow:0 8px 20px rgba(28, 53, 87,0.05);
        ">

            <p style="
                font-size:12px;
                color:#5A626E;
                margin-bottom:4px;
            ">
                Tổng đơn đặt phòng
            </p>

            <h3 style="
                font-size:24px;
                font-weight:800;
                color:#1C3557;
            ">
                {{ $bookings->count() }}
            </h3>

        </div>

    </div>

    @if($bookings->isEmpty())

    <div style="
        background:white;
        border:2px dashed #CFCDC4;
        border-radius:30px;
        padding:60px 30px;
        text-align:center;
        color:#5A626E;
    ">

        <div style="
            font-size:56px;
            margin-bottom:18px;
        ">
            <i class="fa-solid fa-hotel" aria-hidden="true"></i>
        </div>

        <h3 style="
            font-size:24px;
            font-weight:800;
            color:#1C3557;
            margin-bottom:10px;
        ">
            Chưa có đơn đặt phòng
        </h3>

        <p style="
            font-size:15px;
            max-width:420px;
            margin:auto;
            line-height:1.7;
        ">
            Người dùng này hiện chưa thực hiện bất kỳ đơn đặt phòng nào trên hệ thống.
        </p>

    </div>

    @else

    <div style="
        background:white;
        border-radius:30px;
        overflow:hidden;
        border:1px solid #E3E2DC;
        box-shadow:0 20px 45px rgba(28, 53, 87,0.06);
    ">

        <div style="overflow-x:auto;">

            <table style="
                width:100%;
                border-collapse:collapse;
                min-width:1100px;
            ">

                <thead>

                    <tr style="
                        background:#FBFAF6;
                        border-bottom:1px solid #E3E2DC;
                    ">

                        <th style="padding:18px 22px; text-align:left; font-size:13px; color:#5A626E; font-weight:700;">
                            ID
                        </th>

                        <th style="padding:18px 22px; text-align:left; font-size:13px; color:#5A626E; font-weight:700;">
                            Phòng
                        </th>

                        <th style="padding:18px 22px; text-align:left; font-size:13px; color:#5A626E; font-weight:700;">
                            Ngày nhận phòng
                        </th>

                        <th style="padding:18px 22px; text-align:left; font-size:13px; color:#5A626E; font-weight:700;">
                            Ngày trả phòng
                        </th>

                        <th style="padding:18px 22px; text-align:left; font-size:13px; color:#5A626E; font-weight:700;">
                            Trạng thái
                        </th>

                        <th style="padding:18px 22px; text-align:left; font-size:13px; color:#5A626E; font-weight:700;">
                            Tổng tiền
                        </th>

                        <th style="padding:18px 22px; text-align:left; font-size:13px; color:#5A626E; font-weight:700;">
                            Thời gian đặt
                        </th>

                    </tr>

                </thead>

                <tbody>

                    @foreach($bookings as $booking)

                    @php

                    $statusText = 'Chờ xác nhận';
                    $statusBg = '#FBF0D9';
                    $statusColor = '#7A5A12';

                    if($booking->status === 'confirmed') {
                        $statusText = 'Đã xác nhận';
                        $statusBg = '#E3F1E7';
                        $statusColor = '#1F6B3A';
                    }

                    if($booking->status === 'checked_in') {
                        $statusText = 'Đã nhận phòng';
                        $statusBg = '#E4EAF2';
                        $statusColor = '#142844';
                    }

                    if($booking->status === 'checked_out') {
                        $statusText = 'Đã trả phòng';
                        $statusBg = '#F5EEDF';
                        $statusColor = '#856830';
                    }

                    if($booking->status === 'completed') {
                        $statusText = 'Hoàn thành';
                        $statusBg = '#E3F1E7';
                        $statusColor = '#1F6B3A';
                    }

                    if($booking->status === 'cancelled') {
                        $statusText = 'Đã hủy';
                        $statusBg = '#FBE7E5';
                        $statusColor = '#8A2722';
                    }

                    @endphp

                    <tr style="
                        border-bottom:1px solid #F3F1EA;
                        transition:0.25s ease;
                    "
                    onmouseover="this.style.background='#FBFAF6'"
                    onmouseout="this.style.background='white'">

                        <td style="
                            padding:22px;
                            color:#5A626E;
                            font-weight:700;
                        ">
                            #{{ $booking->id }}
                        </td>

                        <td style="
                            padding:22px;
                            font-weight:700;
                            color:#1C3557;
                        ">
                            <i class="fa-solid fa-bed" aria-hidden="true"></i> {{ $booking->roomTypeLabel() }}{{ $booking->room ? ' · '.$booking->room->room_code : '' }}
                        </td>

                        <td style="
                            padding:22px;
                            color:#2C3139;
                            font-weight:500;
                        ">
                            {{ $booking->check_in_date?->format('d/m/Y') }}
                        </td>

                        <td style="
                            padding:22px;
                            color:#2C3139;
                            font-weight:500;
                        ">
                            {{ $booking->check_out_date?->format('d/m/Y') }}
                        </td>

                        <td style="padding:22px;">

                            <span style="
                                display:inline-flex;
                                align-items:center;
                                gap:8px;
                                padding:10px 14px;
                                border-radius:999px;
                                background:{{ $statusBg }};
                                color:{{ $statusColor }};
                                font-size:13px;
                                font-weight:700;
                            ">

                                <span style="
                                    width:8px;
                                    height:8px;
                                    border-radius:999px;
                                    background:{{ $statusColor }};
                                "></span>

                                {{ $statusText }}

                            </span>

                        </td>

                        <td style="
                            padding:22px;
                            color:#1F6B3A;
                            font-weight:800;
                            font-size:15px;
                        ">
                            {{ number_format($booking->total_price) }} VNĐ
                        </td>

                        <td style="
                            padding:22px;
                            color:#5A626E;
                            font-size:13px;
                            font-weight:500;
                        ">
                            {{ $booking->booked_at?->format('d/m/Y H:i') }}
                        </td>

                    </tr>

                    @endforeach

                </tbody>

            </table>

        </div>

    </div>

    @endif

</div>

@endsection