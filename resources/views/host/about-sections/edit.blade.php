@extends('host.layouts.app')

@section('title', 'Chỉnh sửa mục Giới thiệu')

@section('content')

<style>
    .edit-section-container {
        font-family: inherit;
        max-width: 800px;
        margin: 0 auto;
        padding: 20px;
        color: #23272E;
    }
    .edit-section-container h1 {
        font-size: 1.75rem;
        font-weight: 700;
        color: #1C3557;
        margin-top: 0;
        margin-bottom: 1.5rem;
    }

    .edit-section-container .card {
        background: white;
        padding: 2rem;
        border-radius: 12px;
        border: 1px solid #E3E2DC;
        box-shadow: 0 1px 3px rgba(0, 0, 0, 0.02);
    }

    .form-group {
        display: flex;
        flex-direction: column;
        gap: 0.4rem;
        margin-bottom: 1.5rem;
    }
    .form-group label {
        font-size: 0.85rem;
        font-weight: 600;
        color: #3F4651;
        text-transform: uppercase;
        letter-spacing: 0.05em;
    }

    .form-group input[type="text"],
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

    .btn-update {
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
    .btn-update:hover {
        background: #142844;
    }
    .btn-update:active {
        transform: scale(0.98);
    }
</style>

<div class="edit-section-container">

    <h1>Chỉnh sửa mục Giới thiệu</h1>

    <div class="card">
        <form method="POST" action="{{ route('host.about-sections.update', $about_section) }}">
            @csrf
            @method('PUT')

            <div class="form-group">
                <label>Tiêu đề</label>
                <input
                    type="text"
                    name="title"
                    value="{{ old('title', $about_section->title) }}"
                >
                @error('title') <p class="error-message">{{ $message }}</p> @enderror
            </div>

            <div class="form-group">
                <label>Mô tả</label>
                <textarea
                    name="description"
                    rows="5"
                >{{ old('description', $about_section->description) }}</textarea>
                @error('description') <p class="error-message">{{ $message }}</p> @enderror
            </div>

            <div style="margin-top: 1.75rem; padding-top: 1.25rem; border-top: 1px solid #F3F1EA;">
                <button type="submit" class="btn-update">
                    Cập nhật
                </button>
            </div>
        </form>
    </div>

</div>

@endsection