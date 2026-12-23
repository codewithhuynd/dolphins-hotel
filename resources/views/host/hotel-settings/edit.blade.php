@extends('host.layouts.app')

@section('title', 'Chỉnh sửa cài đặt khách sạn')

@section('content')

<style>
    .edit-settings-container {
        font-family: inherit;
        max-width: 900px;
        margin: 0 auto;
        padding: 20px;
        color: #23272E;
    }

    .edit-settings-container h1 {
        font-size: 1.75rem;
        font-weight: 700;
        color: #1C3557;
        margin-top: 0;
        margin-bottom: 1.5rem;
    }

    .edit-settings-container .card {
        background: white;
        padding: 2rem;
        border-radius: 12px;
        border: 1px solid #E3E2DC;
        box-shadow: 0 1px 3px rgba(0, 0, 0, 0.02);
    }

    .form-section {
        margin-bottom: 2rem;
    }

    .form-section h2 {
        font-size: 1.1rem;
        font-weight: 600;
        color: #3F4651;
        margin-top: 0;
        margin-bottom: 1.5rem;
        padding-bottom: 0.5rem;
        border-bottom: 1px solid #F3F1EA;
        text-transform: uppercase;
        letter-spacing: 0.05em;
    }

    .form-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(min(340px, 100%), 1fr));
        gap: 1.25rem;
    }

    .form-group {
        display: flex;
        flex-direction: column;
        gap: 0.4rem;
    }

    .form-group.full-width {
        grid-column: 1 / -1;
    }

    .form-group label {
        font-size: 0.85rem;
        font-weight: 600;
        color: #3F4651;
    }

    .form-group input[type="text"],
    .form-group input[type="email"],
    .form-group input[type="url"],
    .form-group input[type="number"],
    .form-group textarea {
        font-family: inherit;
        border: 1px solid #CFCDC4;
        border-radius: 8px;
        padding: 10px 14px;
        background-color: #fff;
        color: #23272E;
        font-size: 0.95rem;
        width: 100%;
        box-sizing: border-box;
        transition: border-color 0.15s ease, box-shadow 0.15s ease;
    }

    .form-group input:focus,
    .form-group textarea:focus {
        outline: none;
        border-color: #1C3557;
        box-shadow: 0 0 0 3px rgba(28, 53, 87, 0.1);
    }

    .error-message {
        color: #A3302A;
        font-size: 0.85rem;
        margin: 2px 0 0 0;
        font-weight: 500;
    }

    .file-upload-wrapper {
        display: flex;
        flex-direction: column;
        gap: 0.5rem;
    }

    .file-input-custom {
        font-size: 0.9rem;
        color: #3F4651;
    }

    .file-input-custom::-webkit-file-upload-button {
        background: #F3F1EA;
        border: 1px solid #CFCDC4;
        padding: 8px 14px;
        border-radius: 6px;
        font-weight: 600;
        color: #2C3139;
        cursor: pointer;
        margin-right: 10px;
        transition: background 0.15s ease;
    }

    .file-input-custom::-webkit-file-upload-button:hover {
        background: #E3E2DC;
    }

    .current-image-preview {
        display: flex;
        align-items: center;
        gap: 12px;
        margin-top: 0.5rem;
        padding: 8px;
        background: #FBFAF6;
        border: 1px solid #E3E2DC;
        border-radius: 8px;
        max-width: max-content;
    }

    .current-image-preview img {
        width: 80px;
        height: 50px;
        object-fit: cover;
        border-radius: 4px;
        border: 1px solid #CFCDC4;
    }

    .btn-submit {
        padding: 12px 24px;
        background: #1C3557;
        color: white;
        border: none;
        border-radius: 8px;
        cursor: pointer;
        font-size: 0.95rem;
        font-weight: 600;
        transition: background-color 0.15s ease, transform 0.1s ease;
        display: inline-flex;
        align-items: center;
        justify-content: center;
    }

    .btn-submit:hover {
        background: #142844;
    }

    .btn-submit:active {
        transform: scale(0.98);
    }
</style>

<div class="edit-settings-container">

    <h1>Chỉnh sửa cài đặt khách sạn</h1>

    <div class="card">
        <form method="POST" action="{{ route('host.hotel-settings.update') }}" enctype="multipart/form-data">
            @csrf
            @method('PUT')

            <div class="form-section">
                <h2>Thiết lập Hero</h2>

                <div class="form-grid">
                    <div class="form-group full-width">
                        <label>Tên khách sạn</label>
                        <input type="text" name="hotel_name" maxlength="150" value="{{ old('hotel_name', $setting->hotel_name ?? 'Dolphins Hotel') }}">
                        <small style="color:#5A626E">Hiển thị trên email, phiếu thanh toán và phiếu đổi phòng.</small>
                        @error('hotel_name') <p class="error-message">{{ $message }}</p> @enderror
                    </div>

                    <div class="form-group">
                        <label>Giờ nhận phòng</label>
                        <input type="time" name="check_in_time" value="{{ old('check_in_time', $setting->checkInTimeLabel()) }}">
                        @error('check_in_time') <p class="error-message">{{ $message }}</p> @enderror
                    </div>

                    <div class="form-group">
                        <label>Giờ trả phòng</label>
                        <input type="time" name="check_out_time" value="{{ old('check_out_time', $setting->checkOutTimeLabel()) }}">
                        @error('check_out_time') <p class="error-message">{{ $message }}</p> @enderror
                    </div>

                    <div class="form-group">
                        <label>Tỷ lệ đặt cọc (%)</label>
                        <input type="number" name="deposit_percent" min="1" max="99" value="{{ old('deposit_percent', $setting->deposit_percent ?? 30) }}" required>
                        <small style="color:#5A626E">
                            Tỷ lệ tiền cọc áp dụng cho đặt phòng. Số tiền còn lại = 100% - tiền cọc.
                        </small>
                        @error('deposit_percent') <p class="error-message">{{ $message }}</p> @enderror
                    </div>

                    <div class="form-group full-width">
                        <label>Tiêu đề Hero</label>
                        <input
                            type="text"
                            name="hero_title"
                            value="{{ old('hero_title', $setting->hero_title) }}">
                        @error('hero_title') <p class="error-message">{{ $message }}</p> @enderror
                    </div>

                    <div class="form-group">
                        <label>Mô tả Hero</label>
                        <textarea
                            name="hero_description"
                            rows="4">{{ old('hero_description', $setting->hero_description) }}</textarea>
                        @error('hero_description') <p class="error-message">{{ $message }}</p> @enderror
                    </div>

                    <div class="form-group">
                        <label>Ảnh Hero</label>
                        <div class="file-upload-wrapper">
                            <input type="file" name="hero_image" class="file-input-custom">

                            @if($setting->hero_image)
                            <div class="current-image-preview">
                                <img src="{{ asset('storage/' . $setting->hero_image) }}" alt="Ảnh Hero hiện tại">
                                <div style="font-size: 0.85rem; color: #5A626E;">
                                    <span style="display:block; font-weight: 500; color: #2C3139;">
                                        Hiện tại:
                                    </span>
                                    <span style="font-family: inherit; font-size: 0.8rem;">
                                        {{ $setting->hero_image }}
                                    </span>
                                </div>
                            </div>
                            @endif
                        </div>
                        @error('hero_image') <p class="error-message">{{ $message }}</p> @enderror
                    </div>
                </div>
            </div>

            <div class="form-section">
                <h2>Thông tin liên hệ</h2>

                <div class="form-grid">
                    <div class="form-group">
                        <label>Hotline</label>
                        <input type="text" name="hotline" value="{{ old('hotline', $setting->hotline) }}">
                    </div>

                    <div class="form-group">
                        <label>Email</label>
                        <input type="email" name="email" value="{{ old('email', $setting->email) }}">
                    </div>

                    <div class="form-group">
                        <label>Giờ làm việc</label>
                        <input type="text" name="working_hours" value="{{ old('working_hours', $setting->working_hours) }}">
                    </div>

                    <div class="form-group full-width">
                        <label>Địa chỉ</label>
                        <input type="text" name="address" value="{{ old('address', $setting->address) }}">
                    </div>

                    <div class="form-group">
                        <label>Facebook</label>
                        <input type="url" name="facebook_link" value="{{ old('facebook_link', $setting->facebook_link) }}">
                    </div>

                    <div class="form-group">
                        <label>Google Maps</label>
                        <input type="url" name="google_map_link" value="{{ old('google_map_link', $setting->google_map_link) }}">
                    </div>

                    <div class="form-group full-width">
                        <label>Địa chỉ khách sạn</label>
                        <input type="text" name="hotel_address" value="{{ old('hotel_address', $setting->hotel_address) }}">
                    </div>

                    <div class="form-group full-width">
                        <label>Google Maps Embed</label>
                        <textarea name="google_map_embed" rows="5">{{ old('google_map_embed', $setting->google_map_embed) }}</textarea>

                        <small style="color:#5A626E">
                            Dán mã iframe Google Maps
                        </small>
                    </div>
                </div>
            </div>

            <div style="margin-top: 2rem; padding-top: 1.5rem; border-top: 1px solid #F3F1EA;">
                <button type="submit" class="btn-submit">
                    Lưu thay đổi
                </button>
            </div>
        </form>
    </div>

</div>

@endsection