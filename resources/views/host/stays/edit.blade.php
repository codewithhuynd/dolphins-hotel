@extends('host.layouts.app')

@section('title', 'Cập nhật lưu trú '.$booking->booking_code)

@section('content')
@include('host.partials.staff-page-styles')

@php
    $fieldClass = fn (string $field) => 'form-control'.($errors->has($field) ? ' is-invalid' : '');
    $types = \App\Models\StayGuest::documentTypes();
    $p = old('primary', $primary ? [
        'full_name' => $primary->full_name,
        'date_of_birth' => $primary->date_of_birth->format('Y-m-d'),
        'document_type' => $primary->document_type,
        'nationality' => $primary->nationality,
        'phone' => $primary->phone,
        'email' => $primary->email,
    ] : ['nationality' => 'Việt Nam']);
    $rows = old('companions', $companions->map(fn ($c) => [
        'id' => $c->id,
        'full_name' => $c->full_name,
        'date_of_birth' => $c->date_of_birth->format('Y-m-d'),
        'document_type' => $c->document_type,
        'nationality' => $c->nationality,
        'masked' => $c->document_last4 ? $c->maskedDocumentNumber() : null,
    ])->all());
    $maxCompanions = max((int) $booking->room?->capacity - 1, 0);
@endphp

<div class="staff-page">
    <h1>Cập nhật thông tin lưu trú · {{ $booking->booking_code }}</h1>
    <p class="subtitle">Phòng {{ $booking->room?->room_code }} · {{ $booking->check_in_date->format('d/m/Y') }} - {{ $booking->check_out_date->format('d/m/Y') }}</p>

    @if ($errors->any())
        <div class="alert alert-error">
            <strong>Chưa lưu được thông tin:</strong>
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('host.stays.update', $booking) }}" id="stay-form">
        @csrf
        @method('PUT')

        <div class="card">
            <h2>Người đứng tên nhận phòng</h2>
            <div class="grid">
                <div>
                    <label>Họ tên <span class="req">*</span></label>
                    <input type="text" name="primary[full_name]" class="{{ $fieldClass('primary.full_name') }}" value="{{ $p['full_name'] ?? '' }}">
                </div>
                <div>
                    <label>Ngày sinh <span class="req">*</span></label>
                    <input type="date" name="primary[date_of_birth]" class="{{ $fieldClass('primary.date_of_birth') }}" value="{{ $p['date_of_birth'] ?? '' }}">
                </div>
                <div>
                    <label>Loại giấy tờ <span class="req">*</span></label>
                    <select name="primary[document_type]" class="{{ $fieldClass('primary.document_type') }}">
                        @foreach ($types as $value => $label)
                            <option value="{{ $value }}" @selected(($p['document_type'] ?? 'cccd') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label>Số CCCD / hộ chiếu</label>
                    <input type="text" name="primary[document_number]" class="{{ $fieldClass('primary.document_number') }}" value="" autocomplete="off"
                           placeholder="{{ $primary?->document_last4 ? 'Đang lưu '.$primary->maskedDocumentNumber().' - để trống nếu không đổi' : 'Nhập số giấy tờ' }}">
                </div>
                <div>
                    <label>Quốc tịch <span class="req">*</span></label>
                    <input type="text" name="primary[nationality]" class="{{ $fieldClass('primary.nationality') }}" value="{{ $p['nationality'] ?? '' }}">
                </div>
                <div>
                    <label>Số điện thoại</label>
                    <input type="text" name="primary[phone]" class="{{ $fieldClass('primary.phone') }}" value="{{ $p['phone'] ?? '' }}">
                </div>
                <div>
                    <label>Email</label>
                    <input type="email" name="primary[email]" class="{{ $fieldClass('primary.email') }}" value="{{ $p['email'] ?? '' }}">
                </div>
            </div>
        </div>

        <div class="card">
            <div style="display:flex;justify-content:space-between;align-items:center;">
                <h2 style="margin:0;">Người đi cùng</h2>
                <button type="button" class="btn btn-light" onclick="addCompanion()" id="add-btn"><i class="fa-solid fa-plus"></i> Thêm người đi cùng</button>
            </div>
            <p class="muted">Tối đa {{ $maxCompanions }} người (phòng chứa {{ $booking->room?->capacity }} khách). Giấy tờ của người đi cùng không bắt buộc (vd trẻ em).</p>

            <div id="companions">
                @foreach ($rows as $i => $row)
                    @include('host.stays.partials.companion-row', ['index' => $i, 'row' => $row, 'types' => $types])
                @endforeach
            </div>
        </div>

        <div class="actions">
            <button type="submit" class="btn btn-primary" onclick="return confirm('Lưu thông tin lưu trú của đặt phòng {{ $booking->booking_code }}?')">Lưu thông tin</button>
            <a href="{{ route('host.stays.show', $booking) }}" class="btn btn-light">Hủy</a>
        </div>
    </form>

    <template id="companion-template">
        @include('host.stays.partials.companion-row', ['index' => '__INDEX__', 'row' => ['nationality' => 'Việt Nam'], 'types' => $types])
    </template>

    <script>
        let nextIndex = {{ count($rows) }};
        const maxCompanions = {{ $maxCompanions }};

        function refreshAddButton() {
            document.getElementById('add-btn').disabled = document.querySelectorAll('#companions .companion-row').length >= maxCompanions;
        }

        function addCompanion() {
            const html = document.getElementById('companion-template').innerHTML.replaceAll('__INDEX__', nextIndex++);
            document.getElementById('companions').insertAdjacentHTML('beforeend', html);
            refreshAddButton();
        }

        function removeCompanion(button) {
            button.closest('.companion-row').remove();
            refreshAddButton();
        }

        refreshAddButton();
    </script>
</div>
@endsection
