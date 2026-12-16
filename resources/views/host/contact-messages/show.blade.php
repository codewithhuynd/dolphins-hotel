@extends('host.layouts.app')

@section('title', 'Chi tiết tin nhắn liên hệ')

@section('content')

<style>
    .message-detail-container {
        font-family: inherit;
        max-width: 900px;
        margin: 0 auto;
        padding: 20px;
        color: #23272E;
    }
    .message-detail-container h1 {
        font-size: 1.75rem;
        font-weight: 700;
        color: #1C3557;
        margin-top: 0;
        margin-bottom: 1.5rem;
    }

    .alert-success {
        padding: 1rem;
        border-radius: 8px;
        margin-bottom: 1.5rem;
        font-size: 0.95rem;
        font-weight: 500;
        color: #1F6B3A;
        background: #EEF6F0;
        border-left: 4px solid #1F6B3A;
    }

    .detail-card {
        background: white;
        padding: 2rem;
        border-radius: 12px;
        border: 1px solid #E3E2DC;
        box-shadow: 0 1px 3px rgba(0, 0, 0, 0.02);
    }

    .meta-grid {
        display: grid;
        grid-template-columns: repeat(2, 1fr);
        gap: 1.25rem;
        margin-bottom: 2rem;
        padding-bottom: 1.5rem;
        border-bottom: 1px solid #F3F1EA;
    }
    .meta-row {
        display: flex;
        flex-direction: column;
        gap: 0.25rem;
    }
    .meta-label {
        font-size: 0.8rem;
        font-weight: 700;
        color: #5A626E;
        text-transform: uppercase;
        letter-spacing: 0.05em;
    }
    .meta-value {
        font-size: 1rem;
        color: #1C3557;
        font-weight: 500;
    }

    .status-badge {
        display: inline-block;
        padding: 4px 8px;
        border-radius: 6px;
        font-size: 0.75rem;
        font-weight: 700;
        letter-spacing: 0.05em;
        background: #F3F1EA;
        color: #3F4651;
        width: fit-content;
    }

    .content-section {
        margin-bottom: 1.5rem;
    }
    .content-title {
        font-size: 0.85rem;
        font-weight: 700;
        color: #2C3139;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        margin-bottom: 0.5rem;
    }
    .message-box {
        background: #FBFAF6;
        padding: 1.25rem;
        border-radius: 8px;
        color: #2C3139;
        line-height: 1.6;
        font-size: 0.95rem;
        border: 1px solid #F3F1EA;
        white-space: pre-line;
    }
    .reply-box {
        background: #E6EDE8;
        padding: 1.25rem;
        border-radius: 8px;
        color: #115e59;
        line-height: 1.6;
        font-size: 0.95rem;
        border: 1px solid #E6EDE8;
        white-space: pre-line;
    }

    .btn-action-primary {
        padding: 10px 20px;
        background: #1C3557;
        color: white;
        border: none;
        border-radius: 8px;
        cursor: pointer;
        font-size: 0.9rem;
        font-weight: 600;
        transition: background-color 0.15s ease;
    }
    .btn-action-primary:hover {
        background: #142844;
    }
    .btn-action-disabled {
        padding: 10px 20px;
        background: #CFCDC4;
        color: #5A626E;
        border: none;
        border-radius: 8px;
        cursor: not-allowed;
        font-size: 0.9rem;
        font-weight: 600;
    }
</style>

<div class="message-detail-container">

    <h1>Chi tiết tin nhắn liên hệ</h1>

    @if(session('success'))
        <div class="alert-success">{{ session('success') }}</div>
    @endif

    <div class="detail-card">

        <div class="meta-grid">
            <div class="meta-row">
                <span class="meta-label">Họ tên</span>
                <span class="meta-value">{{ $contactMessage->name }}</span>
            </div>
            <div class="meta-row">
                <span class="meta-label">Email</span>
                <span class="meta-value" style="color: #1C3557;">{{ $contactMessage->email }}</span>
            </div>
            <div class="meta-row">
                <span class="meta-label">Người dùng</span>
                <span class="meta-value">
                    {{ $contactMessage->user ? $contactMessage->user->full_name : 'Người dùng ẩn danh' }}
                </span>
            </div>
            <div class="meta-row">
                <span class="meta-label">Thời gian tạo</span>
                <span class="meta-value">{{ $contactMessage->created_at->format('d/m/Y H:i') }}</span>
            </div>
            <div class="meta-row" style="grid-column: span 2;">
                <span class="meta-label">Trạng thái</span>
                <span class="status-badge">
                    {{ $contactMessage->statusLabel() }}
                </span>
            </div>
        </div>

        <div class="content-section">
            <div class="content-title">Nội dung tin nhắn</div>
            <div class="message-box">
                {{ $contactMessage->message }}
            </div>
        </div>

        @if($contactMessage->reply_message)
            <div class="content-section" style="margin-top: 1.75rem;">
                <div class="content-title">Phản hồi gần nhất</div>
                <div class="reply-box">
                    {{ $contactMessage->reply_message }}
                </div>
            </div>
        @endif

        <div style="margin-top: 2rem; padding-top: 1.5rem; border-top: 1px solid #F3F1EA;">
            <div class="content-section" style="margin-bottom: 1rem;">
                <div class="content-title">Gửi phản hồi qua email</div>
                <p style="font-size: 0.92rem; color: #3F4651; margin-bottom: 0.75rem;">
                    Nhập nội dung phản hồi để gửi trực tiếp tới email khách: <strong>{{ $contactMessage->email }}</strong>
                </p>

                <form method="POST" action="{{ route('host.contact-messages.send-reply', $contactMessage) }}">
                    @csrf

                    <textarea name="reply_message" rows="5" placeholder="Nhập nội dung phản hồi cho khách..." style="width: 100%; border: 1px solid #CFCDC4; border-radius: 10px; padding: 12px 14px; font-size: 0.95rem; color: #1C3557; background: #fff; resize: vertical;">{{ old('reply_message', $contactMessage->reply_message ?? '') }}</textarea>

                    @error('reply_message')
                        <p style="color: #A3302A; font-size: 0.9rem; margin-top: 0.5rem;">{{ $message }}</p>
                    @enderror

                    <div style="display: flex; gap: 10px; margin-top: 1rem; flex-wrap: wrap;">
                        <button type="submit" class="btn-action-primary">
                            Gửi phản hồi
                        </button>

                        @if($contactMessage->status !== 'replied')
                            <button type="submit" formaction="{{ route('host.contact-messages.reply', $contactMessage) }}" class="btn-action-primary" style="background: #1C3557;">
                                Đánh dấu đã phản hồi
                            </button>
                        @else
                            <button type="button" class="btn-action-disabled" disabled>
                                Đã phản hồi
                            </button>
                        @endif
                    </div>
                </form>
            </div>
        </div>

    </div>

</div>

@endsection