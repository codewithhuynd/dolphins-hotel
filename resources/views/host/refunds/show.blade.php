@extends('host.layouts.app')

@section('title', 'Hoàn tiền '.$booking->booking_code)

@section('content')
@include('host.partials.staff-page-styles')

@php
    $money = fn ($value) => number_format((float) $value, 0, ',', '.').' VND';
    $fieldClass = fn (string $field) => 'form-control'.($errors->has($field) ? ' is-invalid' : '');
    $method = old('method', filled($cancellation->bank_account_number) ? 'banking' : 'cash');
    $firstSource = $sources->sortByDesc('refundable')->first();
    $selectedSource = old('source', $firstSource['key'] ?? null);
    $suggested = $firstSource ? (int) min($remaining, $firstSource['refundable']) : 0;
    $paidTotal = $booking->transactions->sum('amount') + $sources->filter(fn ($s) => str_starts_with($s['key'], 'payment:'))->sum('amount');
@endphp

<div class="staff-page">
    <h1>Hoàn tiền · {{ $booking->booking_code }}</h1>
    <p class="subtitle">
        <a href="{{ route('host.refunds.index') }}" style="color:#1C3557;">← Danh sách hoàn tiền</a>
        · <a href="{{ route('host.bookings.show', $booking) }}" style="color:#1C3557;">Chi tiết đặt phòng</a>
    </p>

    @if (session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if (session('error'))
        <div class="alert alert-error">{{ session('error') }}</div>
    @endif

    @if ($errors->any())
        <div class="alert alert-error">
            <strong>Chưa ghi nhận được hoàn tiền:</strong>
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="card">
        <h2>Đặt phòng &amp; khách hàng</h2>
        <div class="summary-row"><span>Khách hàng</span><strong>{{ $booking->customerName() }} · {{ $booking->contact_phone }}</strong></div>
        <div class="summary-row"><span>Tài khoản</span><strong>{{ $booking->user ? $booking->user->email : 'Không có tài khoản (khách tại quầy)' }}</strong></div>
        <div class="summary-row"><span>Phòng</span><strong>{{ $booking->roomTypeLabel() }} · {{ $booking->roomLabel() }}</strong></div>
        <div class="summary-row"><span>Lưu trú</span><strong>{{ $booking->check_in_date->format('d/m/Y') }} - {{ $booking->check_out_date->format('d/m/Y') }}</strong></div>
        <div class="summary-row"><span>Hủy lúc</span><strong>{{ $cancellation->cancelled_at?->format('d/m/Y H:i') ?? '—' }}</strong></div>
        <div class="summary-row"><span>Người hủy</span><strong>{{ $cancellation->cancelledBy?->full_name ?? '—' }} ({{ $cancellation->cancelledByTypeLabel() }})</strong></div>
        <div class="summary-row"><span>Lý do hủy</span><strong>{{ $cancellation->reason ?? '—' }}</strong></div>
    </div>

    <div class="card">
        <h2>Số tiền hoàn theo chính sách</h2>
        <div class="stats">
            <div class="stat"><span>Khách đã thanh toán</span><strong>{{ $money($paidTotal) }}</strong></div>
            <div class="stat"><span>Giữ lại theo chính sách</span><strong style="color:#8A2722;">{{ $money($cancellation->forfeited_amount) }}</strong></div>
            <div class="stat"><span>Được hoàn</span><strong>{{ $money($cancellation->refund_amount) }}</strong></div>
            <div class="stat"><span>Đã hoàn</span><strong style="color:#1F6B3A;">{{ $money($refunded) }}</strong></div>
            <div class="stat"><span>Còn phải hoàn</span><strong style="color:{{ $remaining > 0 ? '#7A5A12' : '#1C3557' }};">{{ $money($remaining) }}</strong></div>
        </div>
        <p class="muted" style="margin:12px 0 0;">
            @if ($cancellation->cancelled_by_type === 'system' && (float) $cancellation->forfeited_amount > 0)
                Khách không đến nhận phòng (no-show): khách sạn giữ tiền cọc, phần khách trả dư được hoàn.
            @elseif ($cancellation->cancelled_by_type === 'system')
                Hệ thống tự hủy (quá hạn đặt cọc / quá hạn xác nhận) nên khách được hoàn toàn bộ số đã thanh toán.
            @elseif ($cancellation->cancelled_by_type === 'host')
                Khách sạn chủ động hủy nên khách được hoàn toàn bộ số đã thanh toán.
            @elseif ((float) $cancellation->forfeited_amount > 0)
                Khách hủy trong vòng {{ config('hotel.free_cancellation_days', 3) }} ngày trước ngày nhận phòng nên tiền cọc không được hoàn.
            @else
                Khách hủy trước ngày nhận phòng từ {{ config('hotel.free_cancellation_days', 3) }} ngày trở lên nên được hoàn toàn bộ.
            @endif
            Trạng thái hoàn tiền: <strong>{{ $cancellation->refundStatusLabel() }}</strong>.
        </p>
    </div>

    @if ($blockReason)
        <div class="alert alert-info">{{ $blockReason }}</div>
    @elseif ($needsApproval)
        <div class="card">
            <h2>Cần chủ khách sạn xác nhận</h2>
            <p>Khoản hoàn {{ $money($cancellation->refund_amount) }} vượt hạn mức lễ tân được xử lý
                ({{ $money(config('hotel.refund_approval_threshold')) }}).</p>
            @if ($cancellation->refund_approval_requested_at)
                <div class="alert alert-info" style="margin:0;">
                    Đã chuyển chủ khách sạn lúc {{ $cancellation->refund_approval_requested_at->format('d/m/Y H:i') }}
                    ({{ $cancellation->approvalRequestedBy?->full_name ?? '—' }}). Đang chờ duyệt.
                </div>
            @else
                <form method="POST" action="{{ route('host.refunds.request-approval', $booking) }}">
                    @csrf
                    <button type="submit" class="btn btn-primary"><i class="fa-solid fa-user-shield"></i> Chuyển chủ khách sạn xác nhận</button>
                </form>
            @endif
        </div>
    @else
        @if ($canApprove)
            <div class="alert alert-warning">
                Khoản hoàn vượt hạn mức của lễ tân.
                @if ($cancellation->refund_approval_requested_at)
                    {{ $cancellation->approvalRequestedBy?->full_name ?? 'Lễ tân' }} đã đề nghị duyệt lúc {{ $cancellation->refund_approval_requested_at->format('d/m/Y H:i') }}.
                @endif
                Bạn có thể tự hoàn tiền bên dưới hoặc duyệt để lễ tân thực hiện.
                <form method="POST" action="{{ route('host.refunds.approve', $booking) }}" style="display:inline;">
                    @csrf
                    <button type="submit" class="btn btn-success" style="padding:6px 12px;margin-left:8px;">Duyệt cho lễ tân hoàn tiền</button>
                </form>
            </div>
        @elseif ($cancellation->refund_approved_at)
            <div class="alert alert-info">Chủ khách sạn {{ $cancellation->approvedBy?->full_name }} đã duyệt lúc {{ $cancellation->refund_approved_at->format('d/m/Y H:i') }}.</div>
        @endif

        <form method="POST" action="{{ route('host.refunds.store', $booking) }}" class="card" id="refund-form">
            @csrf
            <input type="hidden" name="idempotency_key" value="{{ $idempotencyKey }}">
            <h2>Thực hiện hoàn tiền</h2>

            <div class="grid">
                <div style="grid-column:1 / -1;">
                    <label for="source">Giao dịch thanh toán ban đầu <span class="req">*</span></label>
                    <select id="source" name="source" class="{{ $fieldClass('source') }}" onchange="suggestAmount()">
                        @foreach ($sources as $source)
                            <option value="{{ $source['key'] }}" data-refundable="{{ (int) min($source['refundable'], $remaining) }}" @selected($selectedSource === $source['key'])>
                                {{ $source['label'] }} — đã thu {{ $money($source['amount']) }}, còn hoàn được {{ $money($source['refundable']) }}
                            </option>
                        @endforeach
                    </select>
                    <div class="hint">Mỗi lần hoàn được liên kết với giao dịch thu tiền ban đầu để đối soát.</div>
                </div>
                <div>
                    <label for="amount">Số tiền hoàn (VND) <span class="req">*</span></label>
                    <input type="text" inputmode="numeric" id="amount" name="amount" class="{{ $fieldClass('amount') }}"
                           value="{{ old('amount', $suggested) }}">
                    <div class="hint">Tối đa {{ $money($remaining) }} theo chính sách hủy.</div>
                </div>
                <div>
                    <label>Phương thức hoàn tiền <span class="req">*</span></label>
                    @foreach (\App\Models\PaymentTransaction::methodOptions() as $value => $label)
                        <label class="check" style="font-weight:500;margin-bottom:6px;">
                            <input type="radio" name="method" value="{{ $value }}" @checked($method === $value) onchange="toggleBank()">
                            {{ $label }}
                        </label>
                    @endforeach
                </div>
            </div>

            <div id="bank-wrap" class="grid" style="margin-top:14px;">
                <div>
                    <label for="bank_name">Ngân hàng nhận tiền <span class="req">*</span></label>
                    <input type="text" id="bank_name" name="bank_name" class="{{ $fieldClass('bank_name') }}" value="{{ old('bank_name', $cancellation->bank_name) }}" placeholder="VD: Vietcombank">
                </div>
                <div>
                    <label for="bank_account_number">Số tài khoản <span class="req">*</span></label>
                    <input type="text" id="bank_account_number" name="bank_account_number" class="{{ $fieldClass('bank_account_number') }}" value="{{ old('bank_account_number', $cancellation->bank_account_number) }}">
                </div>
                <div>
                    <label for="bank_account_name">Tên chủ tài khoản <span class="req">*</span></label>
                    <input type="text" id="bank_account_name" name="bank_account_name" class="{{ $fieldClass('bank_account_name') }}" value="{{ old('bank_account_name', $cancellation->bank_account_name) }}" placeholder="VD: NGUYEN VAN A">
                </div>
                <div>
                    <label for="reference_code">Mã giao dịch chuyển khoản <span class="req">*</span></label>
                    <input type="text" id="reference_code" name="reference_code" class="{{ $fieldClass('reference_code') }}" value="{{ old('reference_code') }}" placeholder="VD: FT24350123456">
                </div>
                @if (blank($cancellation->bank_account_number))
                    <div class="hint" style="grid-column:1 / -1;">Khách chưa cung cấp tài khoản nhận tiền: hỏi khách và nhập vào đây, hoặc chọn hoàn tiền mặt.</div>
                @endif
            </div>

            <div style="margin-top:14px;">
                <label for="note">Ghi chú / lý do</label>
                <input type="text" id="note" name="note" class="{{ $fieldClass('note') }}" value="{{ old('note') }}" placeholder="VD: khách nhận tiền mặt tại quầy">
            </div>

            <label class="check" style="margin-top:14px;">
                <input type="checkbox" name="refund_done" value="1" @checked(old('refund_done'))>
                <span id="done-label">Tôi xác nhận đã hoàn tiền thực tế cho khách thành công.</span>
            </label>

            <div class="actions">
                <button type="submit" class="btn btn-success"
                        onclick="return confirm('Xác nhận đã hoàn ' + Number(document.getElementById('amount').value.replace(/[^0-9]/g, '')).toLocaleString('vi-VN') + ' VND cho khách?')">
                    <i class="fa-solid fa-rotate-left"></i> Xác nhận đã hoàn tiền
                </button>
                <a href="{{ route('host.refunds.index') }}" class="btn btn-light">Hủy</a>
            </div>
        </form>

        <script>
            function toggleBank() {
                const banking = document.querySelector('input[name="method"]:checked')?.value === 'banking';
                document.getElementById('bank-wrap').style.display = banking ? '' : 'none';
                document.getElementById('done-label').textContent = banking
                    ? 'Tôi đã chuyển khoản cho khách và kiểm tra giao dịch thành công.'
                    : 'Tôi đã trả đủ tiền mặt cho khách.';
            }
            function suggestAmount() {
                const option = document.getElementById('source').selectedOptions[0];
                if (option) document.getElementById('amount').value = option.dataset.refundable;
            }
            toggleBank();
        </script>
    @endif

    <div class="card">
        <h2>Lịch sử hoàn tiền</h2>
        @if ($cancellation->refunds->isEmpty())
            <p class="muted" style="margin:0;">Chưa có lần hoàn tiền nào.</p>
        @else
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Mã hoàn tiền</th>
                            <th>Thời gian</th>
                            <th class="money">Số tiền</th>
                            <th>Phương thức</th>
                            <th>Giao dịch gốc</th>
                            <th>Trạng thái</th>
                            <th>Nhân viên</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($cancellation->refunds as $refund)
                            <tr class="{{ session('highlight') == $refund->id ? 'highlight' : '' }}">
                                <td style="font-weight:700;">
                                    {{ $refund->refund_code }}
                                    @if (session('highlight') == $refund->id) <span class="badge badge-green">Vừa ghi nhận</span> @endif
                                    @if ($refund->note) <div class="muted">{{ $refund->note }}</div> @endif
                                </td>
                                <td style="white-space:nowrap;">{{ $refund->refunded_at->format('d/m/Y H:i') }}</td>
                                <td class="money" style="font-weight:700;">{{ number_format($refund->amount, 0, ',', '.') }}</td>
                                <td>
                                    {{ $refund->methodLabel() }}
                                    @if ($refund->bank_account_number)
                                        <div class="muted">{{ $refund->bank_name }} · {{ $refund->bank_account_number }}@if ($refund->reference_code) · {{ $refund->reference_code }}@endif</div>
                                    @endif
                                </td>
                                <td>{{ $refund->paymentTransaction?->transaction_code ?? '—' }}</td>
                                <td><span class="badge badge-green">{{ $refund->statusLabel() }}</span></td>
                                <td>{{ $refund->refundedBy?->full_name ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
@endsection
