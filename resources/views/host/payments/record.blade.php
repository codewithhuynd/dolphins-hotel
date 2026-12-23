@extends('host.layouts.app')

@section('title', 'Thanh toán '.$booking->booking_code)

@section('content')
@include('host.partials.staff-page-styles')

@php
    $fieldClass = fn (string $field) => 'form-control'.($errors->has($field) ? ' is-invalid' : '');
    $method = old('method', 'cash');
@endphp

<div class="staff-page">
    <h1>Thanh toán · {{ $booking->booking_code }}</h1>
    <p class="subtitle">
        <a href="{{ route('host.payments.bookings') }}" style="color:#1C3557;">← Danh sách thanh toán</a>
        · <a href="{{ route('host.bookings.show', $booking) }}" style="color:#1C3557;">Chi tiết đặt phòng</a>
    </p>

    @if (session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    @if ($errors->any())
        <div class="alert alert-error">
            <strong>Chưa ghi nhận được thanh toán:</strong>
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
        <div class="summary-row"><span>Tài khoản</span><strong>{{ $booking->user ? $booking->user->email : 'Không có tài khoản (thanh toán theo mã đặt phòng)' }}</strong></div>
        <div class="summary-row"><span>Phòng</span><strong>{{ $booking->roomTypeLabel() }} · {{ $booking->roomLabel() }}</strong></div>
        <div class="summary-row"><span>Lưu trú</span><strong>{{ $booking->check_in_date->format('d/m/Y') }} - {{ $booking->check_out_date->format('d/m/Y') }} ({{ $booking->nights() }} đêm)</strong></div>
        <div class="summary-row"><span>Trạng thái phiếu</span><strong>{{ $booking->displayStatusLabel() }}</strong></div>
    </div>

    <div class="card">
        <h2>Tình hình thanh toán</h2>
        <div class="stats">
            <div class="stat"><span>Tổng tiền</span><strong>{{ number_format($booking->grandTotal(), 0, ',', '.') }} VND</strong>@if((float) $booking->extra_charges_total > 0)<small style="display:block;color:#5A626E;font-weight:400;">gồm {{ number_format((float) $booking->extra_charges_total, 0, ',', '.') }} dịch vụ phát sinh</small>@endif</div>
            <div class="stat"><span>Tiền cọc yêu cầu</span><strong>{{ number_format($booking->deposit_amount, 0, ',', '.') }} VND</strong></div>
            <div class="stat"><span>Đã thanh toán</span><strong style="color:#1F6B3A;">{{ number_format($paid, 0, ',', '.') }} VND</strong></div>
            <div class="stat"><span>Còn lại</span><strong style="color:{{ $remaining > 0 ? '#8A2722' : '#1C3557' }};">{{ number_format($remaining, 0, ',', '.') }} VND</strong></div>
        </div>
        <div style="margin-top:12px;">Trạng thái thanh toán: @include('host.payments.partials.payment-state-badge', ['label' => $booking->paymentStatusLabel()])</div>
    </div>

    @if ($blockReason)
        <div class="alert alert-info">{{ $blockReason }}</div>
    @else
        <form method="POST" action="{{ route('host.payments.record.store', $booking) }}" class="card">
            @csrf
            <input type="hidden" name="idempotency_key" value="{{ $idempotencyKey }}">
            <h2>Ghi nhận thanh toán</h2>

            <div class="grid">
                <div>
                    <label>Phương thức <span class="req">*</span></label>
                    @foreach (\App\Models\PaymentTransaction::methodOptions() as $value => $label)
                        <label class="check" style="font-weight:500;margin-bottom:6px;">
                            <input type="radio" name="method" value="{{ $value }}" @checked($method === $value) onchange="toggleReference()">
                            {{ $label }}
                        </label>
                    @endforeach
                </div>
                <div>
                    <label for="amount">Số tiền khách trả (VND) <span class="req">*</span></label>
                    <input type="text" inputmode="numeric" id="amount" name="amount" class="{{ $fieldClass('amount') }}"
                           value="{{ old('amount') }}" placeholder="Tối đa {{ number_format($remaining, 0, ',', '.') }}">
                    <div class="hint">
                        <a href="#" onclick="document.getElementById('amount').value='{{ (int) $remaining }}';return false;" style="color:#1C3557;">Thu đủ số còn lại</a>
                        @if ($booking->status === 'awaiting_deposit' && $paid < $booking->deposit_amount)
                            · <a href="#" onclick="document.getElementById('amount').value='{{ (int) ($booking->deposit_amount - $paid) }}';return false;" style="color:#1C3557;">Thu tiền cọc ({{ number_format($booking->deposit_amount - $paid, 0, ',', '.') }})</a>
                        @endif
                    </div>
                </div>
                <div id="reference-wrap">
                    <label for="reference_code">Mã giao dịch ngân hàng <span class="req">*</span></label>
                    <input type="text" id="reference_code" name="reference_code" class="{{ $fieldClass('reference_code') }}"
                           value="{{ old('reference_code') }}" placeholder="VD: FT24350123456">
                    <div class="hint">Lấy trong sao kê / thông báo biến động số dư để đối soát.</div>
                </div>
            </div>

            <div style="margin-top:14px;">
                <label for="note">Ghi chú</label>
                <input type="text" id="note" name="note" class="{{ $fieldClass('note') }}" value="{{ old('note') }}" placeholder="VD: khách trả thêm khi check-in">
            </div>

            <div class="actions">
                <button type="submit" name="action" value="review" class="btn btn-primary">Tiếp tục: kiểm tra giao dịch <i class="fa-solid fa-arrow-right"></i></button>
            </div>
        </form>

        <script>
            function toggleReference() {
                const banking = document.querySelector('input[name="method"]:checked')?.value === 'banking';
                document.getElementById('reference-wrap').style.display = banking ? '' : 'none';
            }
            toggleReference();
        </script>
    @endif

    <div class="card">
        <h2>Lịch sử giao dịch</h2>
        @if ($booking->transactions->isEmpty())
            <p class="muted" style="margin:0;">Chưa có giao dịch nào.</p>
        @else
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Mã giao dịch</th>
                            <th>Thời gian</th>
                            <th class="money">Số tiền</th>
                            <th>Phương thức</th>
                            <th>Mã ngân hàng</th>
                            <th>Trạng thái</th>
                            <th>Người ghi nhận</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($booking->transactions as $transaction)
                            <tr class="{{ session('highlight') == $transaction->id ? 'highlight' : '' }}">
                                <td style="font-weight:700;">
                                    {{ $transaction->transaction_code }}
                                    @if (session('highlight') == $transaction->id) <span class="badge badge-green">Vừa ghi nhận</span> @endif
                                    @if ($transaction->note) <div class="muted">{{ $transaction->note }}</div> @endif
                                </td>
                                <td style="white-space:nowrap;">{{ $transaction->recorded_at->format('d/m/Y H:i') }}</td>
                                <td class="money" style="font-weight:700;">{{ number_format($transaction->amount, 0, ',', '.') }}</td>
                                <td>{{ $transaction->methodLabel() }}</td>
                                <td>{{ $transaction->reference_code ?? '—' }}</td>
                                <td><span class="badge {{ $transaction->status === 'refunded' ? 'badge-red' : 'badge-green' }}">{{ $transaction->statusLabel() }}</span></td>
                                <td>{{ $transaction->recordedBy?->full_name ?? 'Hệ thống' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
@endsection
