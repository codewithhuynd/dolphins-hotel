@extends('host.layouts.app')

@section('title', 'Check-in '.$booking->booking_code)

@section('content')
@include('host.partials.staff-page-styles')

@php
    $fieldClass = fn (string $field) => 'form-control'.($errors->has($field) ? ' is-invalid' : '');
    $documentType = old('document_type', \App\Models\StayGuest::DOCUMENT_CCCD);
@endphp

<div class="staff-page">
    <h1>Check-in · {{ $booking->booking_code }}</h1>
    <p class="subtitle">
        <a href="{{ route('host.check-in.index') }}" style="color:#1C3557;">← Danh sách check-in</a>
        · <a href="{{ route('host.bookings.show', $booking) }}" style="color:#1C3557;">Chi tiết đặt phòng</a>
    </p>

    @if ($errors->any())
        <div class="alert alert-error">
            <strong>Chưa check-in được:</strong>
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="card">
        <h2>Thông tin đặt phòng</h2>
        <div class="summary-row"><span>Khách đặt phòng</span><strong>{{ $booking->customerName() }} · {{ $booking->contact_phone }}</strong></div>
        <div class="summary-row"><span>Tài khoản</span><strong>{{ $booking->user?->email ?? 'Không có tài khoản (đặt tại quầy)' }}</strong></div>
        <div class="summary-row"><span>Phòng được phân</span><strong>
            {{ $booking->room ? $booking->room->room_code.' · '.$booking->room->room_name.' ('.$booking->room->statusLabel().')' : '—' }}
            · {{ $booking->assignmentStatusLabel() }}
        </strong></div>
        <div class="summary-row"><span>Số khách</span><strong>{{ $booking->guest_count }}</strong></div>
        <div class="summary-row"><span>Nhận phòng - trả phòng</span><strong>{{ $booking->check_in_date->format('d/m/Y') }} - {{ $booking->check_out_date->format('d/m/Y') }} ({{ $booking->nights() }} đêm)</strong></div>
        <div class="summary-row"><span>Thanh toán</span><strong>Đã trả {{ number_format($booking->paidAmount(), 0, ',', '.') }} / cọc yêu cầu {{ number_format((float) $booking->deposit_amount, 0, ',', '.') }} VND</strong></div>
        <div class="summary-row"><span>Trạng thái</span><strong>{{ $booking->displayStatusLabel() }}</strong></div>
    </div>

    @if ($booking->checked_in_at)
        <div class="card">
            <h2>Hồ sơ nhận phòng</h2>
            <div class="summary-row"><span>Check-in lúc</span><strong>{{ $booking->checked_in_at->format('d/m/Y H:i') }} · {{ $booking->checkedInBy?->full_name ?? '—' }}</strong></div>
            @foreach ($booking->stayGuests as $guest)
                <div class="summary-row"><span>Khách lưu trú</span><strong>{{ $guest->full_name }} · {{ $guest->date_of_birth->format('d/m/Y') }} · {{ $guest->nationality }}</strong></div>
                <div class="summary-row"><span>Giấy tờ</span><strong>{{ $guest->documentTypeLabel() }}: {{ $guest->maskedDocumentNumber() }}</strong></div>
            @endforeach
        </div>
    @endif

    @if ($problems)
        <div class="card">
            <h2>Cần xử lý trước khi check-in</h2>
            @foreach ($problems as [$type, $message])
                <div class="alert alert-warning" style="display:flex;justify-content:space-between;gap:12px;align-items:center;">
                    <span>{{ $message }}</span>
                    @if ($type === 'assignment' || $type === 'room')
                        <a href="{{ route('host.room-assignments.show', $booking) }}" class="btn btn-primary" style="padding:6px 12px;white-space:nowrap;">Phân phòng</a>
                    @elseif ($type === 'payment')
                        <a href="{{ route('host.payments.record', $booking) }}" class="btn btn-primary" style="padding:6px 12px;white-space:nowrap;">Thu tiền</a>
                    @endif
                </div>
            @endforeach
        </div>
    @else
        <form method="POST" action="{{ route('host.check-in.store', $booking) }}" class="card" id="checkin-form">
            @csrf
            <h2>Thông tin khách lưu trú</h2>
            <p class="muted" style="margin-top:0;">
                Yêu cầu khách xuất trình CCCD hoặc hộ chiếu bản gốc, đối chiếu ảnh và thông tin rồi nhập lại bên dưới.
                Không giữ giấy tờ bản gốc của khách và không chụp lưu ảnh giấy tờ.
            </p>

            <div class="grid">
                <div>
                    <label for="full_name">Họ tên (theo giấy tờ) <span class="req">*</span></label>
                    <input type="text" id="full_name" name="full_name" class="{{ $fieldClass('full_name') }}" value="{{ old('full_name', $booking->customerName()) }}">
                </div>
                <div>
                    <label for="date_of_birth">Ngày sinh <span class="req">*</span></label>
                    <input type="date" id="date_of_birth" name="date_of_birth" class="{{ $fieldClass('date_of_birth') }}" value="{{ old('date_of_birth', $booking->user?->birthday?->format('Y-m-d')) }}" max="{{ today()->subDay()->format('Y-m-d') }}">
                </div>
                <div>
                    <label for="document_type">Loại giấy tờ <span class="req">*</span></label>
                    <select id="document_type" name="document_type" class="{{ $fieldClass('document_type') }}">
                        @foreach (\App\Models\StayGuest::documentTypes() as $value => $label)
                            <option value="{{ $value }}" @selected($documentType === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="document_number">Số CCCD / hộ chiếu <span class="req">*</span></label>
                    <input type="text" id="document_number" name="document_number" class="{{ $fieldClass('document_number') }}" value="{{ old('document_number') }}" autocomplete="off" placeholder="CCCD: 12 chữ số">
                </div>
                <div>
                    <label for="nationality">Quốc tịch <span class="req">*</span></label>
                    <input type="text" id="nationality" name="nationality" class="{{ $fieldClass('nationality') }}" value="{{ old('nationality', 'Việt Nam') }}">
                </div>
                <div>
                    <label for="phone">Số điện thoại</label>
                    <input type="text" id="phone" name="phone" class="{{ $fieldClass('phone') }}" value="{{ old('phone', $booking->contact_phone) }}">
                </div>
                <div>
                    <label for="email">Email</label>
                    <input type="email" id="email" name="email" class="{{ $fieldClass('email') }}" value="{{ old('email', $booking->contact_email) }}">
                </div>
            </div>

            <label class="check" style="margin-top:14px;">
                <input type="checkbox" name="name_mismatch_confirmed" value="1" @checked(old('name_mismatch_confirmed'))>
                Người nhận phòng khác người đặt (đã xác minh với người đặt phòng).
            </label>

            <label class="check" style="margin-top:8px;">
                <input type="checkbox" name="document_verified" value="1" @checked(old('document_verified'))>
                Tôi đã kiểm tra giấy tờ tùy thân bản gốc và thông tin khớp với khách.
            </label>

            <div class="actions">
                <button type="submit" class="btn btn-success" onclick="return confirm('Xác nhận khách nhận phòng {{ $booking->room?->room_code }}?')">
                    <i class="fa-solid fa-door-open"></i> Xác nhận nhận phòng
                </button>
                <a href="{{ route('host.check-in.index') }}" class="btn btn-light">Hủy</a>
            </div>
        </form>
    @endif
</div>
@endsection
