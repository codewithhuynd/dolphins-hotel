@extends('host.layouts.app')

@section('title', 'Tiếp nhận đặt phòng')

@section('content')
@include('host.partials.staff-page-styles')

@php
    $percent = rtrim(rtrim(number_format($depositPercent, 2), '0'), '.');
    $fieldClass = fn (string $field) => 'form-control'.($errors->has($field) ? ' is-invalid' : '');
@endphp

<div class="staff-page">
    <h1>Tiếp nhận đặt phòng</h1>
    <p class="subtitle">Dành cho khách đặt tại quầy hoặc qua điện thoại. Phiếu chỉ được tạo sau khi bạn xem lại và bấm xác nhận.</p>

    @if ($errors->any())
        <div class="alert alert-error">
            <strong>Vui lòng kiểm tra lại thông tin:</strong>
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="card">
        <h2>1. Thời gian lưu trú &amp; số khách</h2>
        <form method="GET" action="{{ route('host.bookings.create') }}">
            <div class="grid">
                <div>
                    <label for="check_in">Ngày nhận phòng <span class="req">*</span></label>
                    <input type="date" id="check_in" name="check_in" class="{{ $fieldClass('check_in') }}"
                           min="{{ today()->toDateString() }}" value="{{ old('check_in', $checkIn) }}">
                </div>
                <div>
                    <label for="check_out">Ngày trả phòng <span class="req">*</span></label>
                    <input type="date" id="check_out" name="check_out" class="{{ $fieldClass('check_out') }}"
                           value="{{ old('check_out', $checkOut) }}">
                </div>
                <div>
                    <label for="guests">Số lượng khách <span class="req">*</span></label>
                    <input type="number" id="guests" name="guests" min="1" class="{{ $fieldClass('guests') }}"
                           value="{{ old('guests', $guests ?? 1) }}">
                    <div class="hint">Loại phòng lớn nhất chứa được {{ $maxCapacity }} khách.</div>
                </div>
            </div>
            <div class="actions">
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-magnifying-glass"></i> Tìm loại phòng còn chỗ</button>
            </div>
        </form>
    </div>

    @if ($searched)
        @if ($roomTypes->isEmpty())
            <div class="alert alert-warning">
                <strong>Không có phòng nào đáp ứng yêu cầu</strong>
                ({{ $guests }} khách, từ {{ \Illuminate\Support\Carbon::parse($checkIn)->format('d/m/Y') }}
                đến {{ \Illuminate\Support\Carbon::parse($checkOut)->format('d/m/Y') }}).
                Hãy đổi ngày lưu trú hoặc chia khách ra nhiều phòng.
            </div>
        @else
            <form method="POST" action="{{ route('host.bookings.store') }}">
                @csrf
                <input type="hidden" name="check_in_date" value="{{ $checkIn }}">
                <input type="hidden" name="check_out_date" value="{{ $checkOut }}">
                <input type="hidden" name="guest_count" value="{{ $guests }}">

                <div class="card">
                    <h2>2. Chọn loại phòng và phòng cụ thể ({{ $nights }} đêm · {{ $guests }} khách)</h2>
                    @foreach ($roomTypes as ['type' => $type, 'available' => $available, 'rooms' => $freeRooms])
                        <div style="margin-bottom:16px;">
                            <div style="display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;align-items:baseline;margin-bottom:8px;">
                                <div><strong style="color:#1C3557;">{{ $type->name }}</strong> <span class="muted">· tối đa {{ $type->capacity }} khách · {{ number_format($type->price, 0, ',', '.') }} VND/đêm · còn {{ $available }} phòng</span></div>
                                <div class="muted">Tổng {{ number_format($type->price * $nights, 0, ',', '.') }} VND · Cọc {{ $percent }}%: {{ number_format(round($type->price * $nights * $depositPercent / 100), 0, ',', '.') }} VND</div>
                            </div>
                            <div class="room-list">
                                @foreach ($freeRooms as $room)
                                    <label class="room-option">
                                        <input type="radio" name="room_id" value="{{ $room->id }}" @checked((string) old('room_id') === (string) $room->id)>
                                        <div>
                                            <div class="name">{{ $room->room_code }} <span class="muted">· Tầng {{ $room->floor }} · {{ $room->statusLabel() }}</span></div>
                                            <div class="muted">{{ $room->note ?: 'Không có ghi chú' }}</div>
                                        </div>
                                    </label>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>

                <div class="card">
                    <h2>3. Thông tin khách hàng</h2>
                    <div class="grid">
                        <div>
                            <label for="contact_name">Họ tên <span class="req">*</span></label>
                            <input type="text" id="contact_name" name="contact_name" class="{{ $fieldClass('contact_name') }}"
                                   value="{{ old('contact_name') }}" placeholder="Nguyễn Văn A">
                            @error('contact_name') <div class="field-error">{{ $message }}</div> @enderror
                        </div>
                        <div>
                            <label for="contact_phone">Số điện thoại <span class="req">*</span></label>
                            <input type="tel" id="contact_phone" name="contact_phone" class="{{ $fieldClass('contact_phone') }}"
                                   value="{{ old('contact_phone') }}" placeholder="0901234567">
                            @error('contact_phone') <div class="field-error">{{ $message }}</div> @enderror
                        </div>
                        <div>
                            <label for="contact_email">Email (nếu có)</label>
                            <input type="email" id="contact_email" name="contact_email" class="{{ $fieldClass('contact_email') }}"
                                   value="{{ old('contact_email') }}" placeholder="khach@example.com">
                            @error('contact_email') <div class="field-error">{{ $message }}</div> @enderror
                            <div class="hint">Nếu email trùng tài khoản khách trên website, phiếu sẽ hiện trong "Đặt phòng của tôi" của khách.</div>
                        </div>
                    </div>

                    <div style="margin-top:14px;">
                        <label for="note">Ghi chú</label>
                        <textarea id="note" name="note" rows="3" class="{{ $fieldClass('note') }}"
                                  placeholder="Yêu cầu đặc biệt, giờ đến dự kiến...">{{ old('note') }}</textarea>
                    </div>

                    <div style="margin-top:14px;">
                        <label class="check">
                            <input type="checkbox" name="deposit_paid" value="1" @checked(old('deposit_paid'))>
                            Khách đã đặt cọc tiền mặt tại quầy
                        </label>
                        <div class="hint">Không tích: phiếu ở trạng thái "Chờ đặt cọc", xác nhận cọc sau ở trang Thanh toán.</div>
                    </div>

                    <div id="deadline-wrap" style="margin-top:14px;max-width:320px;">
                        <label for="deposit_deadline_hours">Hạn đặt cọc</label>
                        <select id="deposit_deadline_hours" name="deposit_deadline_hours" class="{{ $fieldClass('deposit_deadline_hours') }}">
                            @foreach (config('hotel.walk_in_deposit_deadline_options') as $hours)
                                <option value="{{ $hours }}" @selected((int) old('deposit_deadline_hours', config('hotel.deposit_deadline_hours', 24)) === $hours)>
                                    {{ \App\Http\Requests\StoreWalkInBookingRequest::deadlineLabel($hours) }}{{ $loop->first ? ' (mặc định)' : '' }}
                                </option>
                            @endforeach
                        </select>
                        @error('deposit_deadline_hours') <div class="field-error">{{ $message }}</div> @enderror
                        <div class="hint">Quá hạn mà chưa đặt cọc, phiếu tự huỷ. Hạn không được vượt quá ngày nhận phòng.</div>
                    </div>
                    <script>
                        (function () {
                            const paid = document.querySelector('input[name="deposit_paid"]');
                            const wrap = document.getElementById('deadline-wrap');
                            const sync = () => { wrap.style.display = paid.checked ? 'none' : ''; };
                            paid.addEventListener('change', sync);
                            sync();
                        })();
                    </script>
                </div>

                <div class="actions">
                    <a href="{{ route('host.bookings.index') }}" class="btn btn-light">Huỷ</a>
                    <button type="submit" name="action" value="review" class="btn btn-primary">
                        Tiếp tục: xem lại phiếu <i class="fa-solid fa-arrow-right"></i>
                    </button>
                </div>
            </form>
        @endif
    @endif
</div>
@endsection
