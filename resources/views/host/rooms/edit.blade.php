@extends('host.layouts.app')

@section('title', 'Chỉnh sửa phòng')

@section('content')

<div style="font-family: inherit; padding: 24px; color: #1C3557; max-width: 1200px; margin: 0 auto;">

    <div style="display: flex; justify-content: space-between; align-items: center; gap: 20px; margin-bottom: 28px; flex-wrap: wrap;">

        <div>
            <p style="font-size: 12px; color: #5A626E; font-weight: 700; letter-spacing: 1px; text-transform: uppercase; margin-bottom: 6px;">
                Quản lý phòng
            </p>

            <h1 style="font-size: 32px; font-weight: 800; color: #1C3557; margin: 0;">
                Chỉnh sửa phòng
            </h1>
        </div>

        <a href="{{ route('host.rooms.index') }}"
            style="display: inline-flex; align-items: center; gap: 8px; padding: 12px 18px; border-radius: 12px; background: white; border: 1px solid #E3E2DC; color: #2C3139; text-decoration: none; font-weight: 600; transition: 0.2s;">
            ← Quay lại danh sách
        </a>

    </div>

    @if(session('success'))
        <div style="padding: 16px 18px; background: #EEF6F0; color: #1F6B3A; border: 1px solid #CDE5D4; border-radius: 16px; margin-bottom: 24px; font-size: 14px; font-weight: 600;">
            {{ session('success') }}
        </div>
    @endif

    @if($errors->any())
        <div style="padding: 18px; background: #FBF0EE; color: #8A2722; border: 1px solid #F0C9C5; border-radius: 16px; margin-bottom: 24px; font-size: 14px;">
            <div style="font-weight: 700; margin-bottom: 10px;">
                Vui lòng kiểm tra lại thông tin:
            </div>

            <ul style="padding-left: 20px; margin: 0;">
                @foreach($errors->all() as $error)
                    <li style="margin-bottom: 6px;">{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST"
          action="{{ route('host.rooms.update', $room) }}"
          style="background: white;
                 border-radius: 28px;
                 padding: 32px;
                 box-shadow: 0 10px 30px rgba(28, 53, 87, 0.08);
                 border: 1px solid #E3E2DC;
                 margin-bottom: 32px;">

        @csrf
        @method('PUT')

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 24px; margin-bottom: 24px;">

            <div>
                <label style="display: block; margin-bottom: 10px; font-size: 13px; font-weight: 700; color: #3F4651;">
                    Mã phòng
                </label>

                <input type="text"
                       name="room_code"
                       value="{{ old('room_code', $room->room_code) }}"
                       placeholder="Ví dụ: R-101"
                       style="width: 100%;
                              padding: 14px 16px;
                              border-radius: 14px;
                              border: 1px solid #CFCDC4;
                              font-size: 14px;
                              color: #1C3557;
                              outline: none;
                              background: #FBFAF6;">
            </div>

            <div>
                <label style="display: block; margin-bottom: 10px; font-size: 13px; font-weight: 700; color: #3F4651;">
                    Tên phòng
                </label>

                <input type="text"
                       name="room_name"
                       value="{{ old('room_name', $room->room_name) }}"
                       placeholder="Ví dụ: Deluxe Suite"
                       style="width: 100%;
                              padding: 14px 16px;
                              border-radius: 14px;
                              border: 1px solid #CFCDC4;
                              font-size: 14px;
                              color: #1C3557;
                              outline: none;
                              background: #FBFAF6;">
            </div>

        </div>

        <div style="margin-bottom: 24px;">

            <label style="display: block; margin-bottom: 10px; font-size: 13px; font-weight: 700; color: #3F4651;">
                Mô tả phòng
            </label>

            <textarea name="description"
                      placeholder="Nhập mô tả chi tiết về phòng..."
                      style="width: 100%;
                             min-height: 140px;
                             padding: 16px;
                             border-radius: 16px;
                             border: 1px solid #CFCDC4;
                             background: #FBFAF6;
                             resize: vertical;
                             outline: none;
                             font-size: 14px;
                             color: #1C3557;
                             font-family: inherit;">{{ old('description', $room->description) }}</textarea>

        </div>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 24px; margin-bottom: 30px;">

            <div>
                <label style="display: block; margin-bottom: 10px; font-size: 13px; font-weight: 700; color: #3F4651;">
                    Giá phòng (VND)
                </label>

                <input type="number"
                       name="price"
                       value="{{ old('price', $room->price) }}"
                       style="width: 100%;
                              padding: 14px 16px;
                              border-radius: 14px;
                              border: 1px solid #CFCDC4;
                              background: #FBFAF6;
                              font-size: 14px;
                              color: #1C3557;">
            </div>

            <div>
                <label style="display: block; margin-bottom: 10px; font-size: 13px; font-weight: 700; color: #3F4651;">
                    Sức chứa
                </label>

                <input type="number"
                       name="capacity"
                       value="{{ old('capacity', $room->capacity) }}"
                       style="width: 100%;
                              padding: 14px 16px;
                              border-radius: 14px;
                              border: 1px solid #CFCDC4;
                              background: #FBFAF6;
                              font-size: 14px;
                              color: #1C3557;">
            </div>

            <div>
                <label style="display: block; margin-bottom: 10px; font-size: 13px; font-weight: 700; color: #3F4651;">
                    Trạng thái
                </label>

                <select name="status"
                        style="width: 100%;
                               padding: 14px 16px;
                               border-radius: 14px;
                               border: 1px solid #CFCDC4;
                               background: #FBFAF6;
                               font-size: 14px;
                               color: #1C3557;">

                    @foreach (\App\Enums\RoomStatus::cases() as $roomStatus)
                        <option value="{{ $roomStatus->value }}" @selected(old('status', $room->status) === $roomStatus->value)>
                            {{ $roomStatus->label() }}
                        </option>
                    @endforeach

                </select>
            </div>

        </div>

        <button type="submit"
                style="padding: 14px 28px;
                       border: none;
                       border-radius: 14px;
                       background: linear-gradient(135deg, #1C3557, #142844);
                       color: white;
                       font-size: 14px;
                       font-weight: 700;
                       cursor: pointer;
                       box-shadow: 0 10px 20px rgba(28, 53, 87, 0.25);">
            Cập nhật thông tin phòng
        </button>

    </form>

    <div style="background: white;
                border-radius: 28px;
                padding: 32px;
                border: 1px solid #E3E2DC;
                box-shadow: 0 10px 30px rgba(28, 53, 87, 0.08);">

        <div style="display: flex; justify-content: space-between; align-items: center; gap: 20px; margin-bottom: 24px; flex-wrap: wrap;">

            <div>
                <h2 style="font-size: 24px; font-weight: 800; color: #1C3557; margin-bottom: 6px;">
                    Hình ảnh phòng
                </h2>

                <p style="font-size: 14px; color: #5A626E;">
                    Quản lý hình ảnh hiển thị của phòng khách sạn.
                </p>
            </div>

        </div>

        <form method="POST"
              action="{{ route('host.rooms.images.store', $room) }}"
              enctype="multipart/form-data"
              style="padding: 24px;
                     border-radius: 20px;
                     border: 2px dashed #CFCDC4;
                     background: #FBFAF6;
                     margin-bottom: 30px;
                     display: flex;
                     justify-content: space-between;
                     align-items: center;
                     gap: 16px;
                     flex-wrap: wrap;">

            @csrf

            <input type="file"
                   name="images[]"
                   multiple
                   accept="image/*"
                   style="font-size: 14px; color: #2C3139;">

            <button type="submit"
                    style="padding: 12px 22px;
                           border: none;
                           border-radius: 12px;
                           background: linear-gradient(135deg, #1C3557, #142844);
                           color: white;
                           font-size: 14px;
                           font-weight: 700;
                           cursor: pointer;">
                Tải ảnh lên
            </button>

        </form>

        <div style="display: grid;
                    grid-template-columns: repeat(auto-fill, minmax(240px, 1fr));
                    gap: 24px;">

            @forelse($room->images as $image)

                <div style="background: white;
                            border-radius: 22px;
                            overflow: hidden;
                            border: 1px solid #E3E2DC;
                            box-shadow: 0 6px 18px rgba(28, 53, 87, 0.06);">

                    <img src="{{ asset('storage/' . $image->image_path) }}"
                         alt="Ảnh phòng"
                         style="width: 100%;
                                height: 190px;
                                object-fit: cover;
                                display: block;">

                    <div style="padding: 18px;">

                        @if($image->is_main)

                            <div style="padding: 10px 14px;
                                        border-radius: 12px;
                                        background: #EEF6F0;
                                        color: #1F6B3A;
                                        font-size: 13px;
                                        font-weight: 700;
                                        text-align: center;
                                        margin-bottom: 12px;">

                                ✓ Ảnh đại diện chính

                            </div>

                        @else

                            <form method="POST"
                                  action="{{ route('host.rooms.images.main', $image) }}"
                                  style="margin-bottom: 12px;">

                                @csrf

                                <button type="submit"
                                        style="width: 100%;
                                               padding: 11px;
                                               border-radius: 12px;
                                               border: 1px solid #D4BC8A;
                                               background: #FBF6EC;
                                               color: #7A5A12;
                                               font-size: 13px;
                                               font-weight: 700;
                                               cursor: pointer;">
                                    Đặt làm ảnh chính
                                </button>

                            </form>

                        @endif

                        <form method="POST"
                              action="{{ route('host.rooms.images.destroy', $image) }}"
                              onsubmit="return confirm('Bạn có chắc muốn xóa ảnh này không?');">

                            @csrf
                            @method('DELETE')

                            <button type="submit"
                                    style="width: 100%;
                                           padding: 11px;
                                           border: none;
                                           border-radius: 12px;
                                           background: #FBF0EE;
                                           color: #A3302A;
                                           font-size: 13px;
                                           font-weight: 700;
                                           cursor: pointer;">

                                Xóa ảnh

                            </button>

                        </form>

                    </div>

                </div>

            @empty

                <div style="grid-column: 1 / -1;
                            padding: 50px 20px;
                            text-align: center;
                            border-radius: 22px;
                            background: #FBFAF6;
                            border: 2px dashed #CFCDC4;
                            color: #5A626E;">

                    <div style="font-size: 16px; font-weight: 700; margin-bottom: 8px;">
                        Chưa có hình ảnh nào
                    </div>

                    <div style="font-size: 14px;">
                        Hãy tải lên hình ảnh đầu tiên cho phòng này.
                    </div>

                </div>

            @endforelse

        </div>

    </div>

</div>

@endsection