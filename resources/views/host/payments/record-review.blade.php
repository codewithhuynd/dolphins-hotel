@extends('host.layouts.app')

@section('title', 'Xác nhận thanh toán '.$booking->booking_code)

@section('content')
@include('host.partials.staff-page-styles')

@php
    $amount = (float) $data['amount'];
    $isCash = $data['method'] === \App\Models\PaymentTransaction::METHOD_CASH;
    $remainingAfter = max($remaining - $amount, 0);
@endphp

<div class="staff-page">
    <h1>Xác nhận ghi nhận thanh toán</h1>
    <p class="subtitle">Giao dịch <strong>chỉ được ghi nhận khi bạn tích xác nhận và bấm "Ghi nhận thanh toán"</strong>.</p>

    <div class="card">
        <h2>{{ $booking->booking_code }} · {{ $booking->customerName() }}</h2>
        <div class="summary-row"><span>Phương thức</span><strong>{{ \App\Models\PaymentTransaction::methodOptions()[$data['method']] }}</strong></div>
        @if (! $isCash)
            <div class="summary-row"><span>Mã giao dịch ngân hàng</span><strong>{{ $data['reference_code'] }}</strong></div>
        @endif
        <div class="summary-row"><span>Số tiền khách trả</span><span class="summary-total">{{ number_format($amount, 0, ',', '.') }} VND</span></div>
        <div class="summary-row"><span>Đã trả trước đó</span><strong>{{ number_format($paid, 0, ',', '.') }} VND</strong></div>
        <div class="summary-row"><span>Còn lại sau giao dịch này</span><strong style="color:{{ $remainingAfter > 0 ? '#8A2722' : '#1F6B3A' }};">{{ number_format($remainingAfter, 0, ',', '.') }} VND</strong></div>
        @if ($remainingAfter > 0)
            <div class="alert alert-warning" style="margin:12px 0 0;">Khách thanh toán <strong>một phần</strong>; hệ thống sẽ ghi nhận số đã trả và cập nhật số còn lại.</div>
        @endif
        @if (! empty($data['note']))
            <div class="summary-row"><span>Ghi chú</span><strong>{{ $data['note'] }}</strong></div>
        @endif
    </div>

    <form method="POST" action="{{ route('host.payments.record.store', $booking) }}" class="card">
        @csrf
        @foreach (['method', 'amount', 'reference_code', 'note', 'idempotency_key'] as $field)
            <input type="hidden" name="{{ $field }}" value="{{ $data[$field] ?? '' }}">
        @endforeach

        <label class="check" style="font-weight:600;">
            <input type="checkbox" name="received_confirmed" value="1">
            @if ($isCash)
                Tôi đã nhận đủ {{ number_format($amount, 0, ',', '.') }} VND tiền mặt từ khách.
            @else
                Tôi đã kiểm tra: khoản chuyển khoản {{ number_format($amount, 0, ',', '.') }} VND đã vào tài khoản khách sạn.
            @endif
        </label>
        <div class="hint">Nếu khách chưa chuyển khoản hoặc giao dịch chưa thành công, đừng tích ô này, hãy bấm "Huỷ".</div>

        <div class="actions">
            <a href="{{ route('host.payments.record', $booking) }}" class="btn btn-light">Huỷ</a>
            <button type="submit" name="action" value="edit" class="btn btn-light"><i class="fa-solid fa-pen"></i> Sửa</button>
            <button type="submit" name="action" value="confirm" class="btn btn-success"><i class="fa-solid fa-check"></i> Ghi nhận thanh toán</button>
        </div>
    </form>
</div>
@endsection
