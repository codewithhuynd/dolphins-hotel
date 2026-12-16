@extends('host.layouts.app')

@section('title', 'Thêm phòng mới')

@section('content')

<div style="font-family: inherit; padding: 24px; color: #1C3557; max-width: 850px; margin: 0 auto;">

    <div style="
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 28px;
        flex-wrap: wrap;
        gap: 16px;
    ">

        <div>

            <p style="
                font-size: 13px;
                color: #5A626E;
                margin-bottom: 6px;
            ">
                Quản lý hệ thống phòng khách sạn
            </p>

            <h1 style="
                font-size: 32px;
                font-weight: 700;
                margin: 0;
                color: #1C3557;
            ">
                Thêm phòng mới
            </h1>

        </div>

        <a href="{{ route('host.rooms.index') }}"
           style="
                color: #1C3557;
                text-decoration: none;
                font-weight: 600;
                font-size: 14px;
                display: flex;
                align-items: center;
                gap: 8px;
                background: #E4EAF2;
                padding: 12px 16px;
                border-radius: 14px;
                transition: .2s;
           ">

            <i class="fa-solid fa-arrow-left"></i>

            Quay lại danh sách

        </a>

    </div>

    @if($errors->any())

        <div style="
            background: #FBF0EE;
            border: 1px solid #F0C9C5;
            color: #8A2722;
            padding: 18px 20px;
            border-radius: 18px;
            margin-bottom: 24px;
            font-size: 14px;
        ">

            <div style="
                display: flex;
                align-items: center;
                gap: 10px;
                font-weight: 700;
                margin-bottom: 10px;
            ">

                <i class="fa-solid fa-circle-exclamation"></i>

                Vui lòng kiểm tra lại thông tin

            </div>

            <ul style="
                margin: 0;
                padding-left: 22px;
                line-height: 1.8;
            ">

                @foreach($errors->all() as $error)

                    <li>{{ $error }}</li>

                @endforeach

            </ul>

        </div>

    @endif

    <form method="POST"
          action="{{ route('host.rooms.store') }}"
          style="
                background: white;
                border-radius: 28px;
                padding: 34px;
                border: 1px solid #E3E2DC;
                box-shadow: 0 12px 40px rgba(28, 53, 87,0.06);
          ">

        @csrf

        <div style="
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(260px,1fr));
            gap: 24px;
            margin-bottom: 24px;
        ">

            <div>

                <label style="
                    display: flex;
                    align-items: center;
                    gap: 8px;
                    font-size: 14px;
                    font-weight: 700;
                    color: #2C3139;
                    margin-bottom: 10px;
                ">

                    <i class="fa-solid fa-hashtag" style="color:#1C3557;"></i>

                    Mã phòng

                </label>

                <input type="text"
                       name="room_code"
                       value="{{ old('room_code') }}"
                       placeholder="Ví dụ: R-101"
                       style="
                            width: 100%;
                            padding: 14px 16px;
                            border: 1px solid #CFCDC4;
                            border-radius: 16px;
                            font-size: 14px;
                            box-sizing: border-box;
                            color: #1C3557;
                            outline: none;
                            transition: .2s;
                       ">

            </div>

            <div>

                <label style="
                    display: flex;
                    align-items: center;
                    gap: 8px;
                    font-size: 14px;
                    font-weight: 700;
                    color: #2C3139;
                    margin-bottom: 10px;
                ">

                    <i class="fa-solid fa-bed" style="color:#1C3557;"></i>

                    Tên phòng

                </label>

                <input type="text"
                       name="room_name"
                       value="{{ old('room_name') }}"
                       placeholder="Ví dụ: Deluxe Suite"
                       style="
                            width: 100%;
                            padding: 14px 16px;
                            border: 1px solid #CFCDC4;
                            border-radius: 16px;
                            font-size: 14px;
                            box-sizing: border-box;
                            color: #1C3557;
                            outline: none;
                            transition: .2s;
                       ">

            </div>

        </div>

        <div style="margin-bottom: 24px;">

            <label style="
                display: flex;
                align-items: center;
                gap: 8px;
                font-size: 14px;
                font-weight: 700;
                color: #2C3139;
                margin-bottom: 10px;
            ">

                <i class="fa-solid fa-align-left" style="color:#856830;"></i>

                Mô tả phòng

            </label>

            <textarea
                name="description"
                placeholder="Nhập mô tả chi tiết về phòng, hướng nhìn, loại giường, tiện nghi..."
                style="
                    width: 100%;
                    min-height: 140px;
                    padding: 16px;
                    border: 1px solid #CFCDC4;
                    border-radius: 18px;
                    font-size: 14px;
                    color: #1C3557;
                    resize: vertical;
                    font-family: inherit;
                    outline: none;
                    box-sizing: border-box;
                ">{{ old('description') }}</textarea>

        </div>

        <div style="
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px,1fr));
            gap: 24px;
            margin-bottom: 32px;
        ">

            <div>

                <label style="
                    display: flex;
                    align-items: center;
                    gap: 8px;
                    font-size: 14px;
                    font-weight: 700;
                    color: #2C3139;
                    margin-bottom: 10px;
                ">

                    <i class="fa-solid fa-money-bill-wave" style="color:#1F6B3A;"></i>

                    Giá phòng (VNĐ)

                </label>

                <input type="number"
                       name="price"
                       value="{{ old('price') }}"
                       placeholder="Nhập giá phòng"
                       style="
                            width: 100%;
                            padding: 14px 16px;
                            border: 1px solid #CFCDC4;
                            border-radius: 16px;
                            font-size: 14px;
                            box-sizing: border-box;
                            color: #1C3557;
                            outline: none;
                       ">

            </div>

            <div>

                <label style="
                    display: flex;
                    align-items: center;
                    gap: 8px;
                    font-size: 14px;
                    font-weight: 700;
                    color: #2C3139;
                    margin-bottom: 10px;
                ">

                    <i class="fa-solid fa-users" style="color:#7A5A12;"></i>

                    Sức chứa

                </label>

                <input type="number"
                       name="capacity"
                       value="{{ old('capacity') }}"
                       placeholder="Số lượng khách"
                       style="
                            width: 100%;
                            padding: 14px 16px;
                            border: 1px solid #CFCDC4;
                            border-radius: 16px;
                            font-size: 14px;
                            box-sizing: border-box;
                            color: #1C3557;
                            outline: none;
                       ">

            </div>

            <div>

                <label style="
                    display: flex;
                    align-items: center;
                    gap: 8px;
                    font-size: 14px;
                    font-weight: 700;
                    color: #2C3139;
                    margin-bottom: 10px;
                ">

                    <i class="fa-solid fa-circle-check" style="color:#1C3557;"></i>

                    Trạng thái

                </label>

                <select name="status"
                        style="
                            width: 100%;
                            padding: 14px 16px;
                            border: 1px solid #CFCDC4;
                            border-radius: 16px;
                            font-size: 14px;
                            color: #1C3557;
                            background: white;
                            outline: none;
                            height: 52px;
                        ">

                    @foreach (\App\Enums\RoomStatus::cases() as $roomStatus)
                        <option value="{{ $roomStatus->value }}" @selected(old('status', 'available') === $roomStatus->value)>
                            {{ $roomStatus->label() }}
                        </option>
                    @endforeach

                </select>

            </div>

        </div>

        <div style="
            display: flex;
            gap: 14px;
            align-items: center;
            flex-wrap: wrap;
        ">

            <button type="submit"
                    style="
                        background: linear-gradient(135deg,#1C3557,#142844);
                        color: white;
                        border: none;
                        padding: 14px 24px;
                        border-radius: 16px;
                        font-size: 14px;
                        font-weight: 700;
                        cursor: pointer;
                        display: flex;
                        align-items: center;
                        gap: 10px;
                        box-shadow: 0 10px 25px rgba(28, 53, 87,0.25);
                    ">

                <i class="fa-solid fa-plus"></i>

                Tạo phòng mới

            </button>

            <a href="{{ route('host.rooms.index') }}"
               style="
                    text-decoration: none;
                    color: #3F4651;
                    font-size: 14px;
                    font-weight: 600;
                    padding: 14px 18px;
                    border-radius: 16px;
                    border: 1px solid #CFCDC4;
                    background: white;
                    display: flex;
                    align-items: center;
                    gap: 8px;
               ">

                <i class="fa-solid fa-xmark"></i>

                Hủy bỏ

            </a>

        </div>

    </form>

</div>

@endsection