@extends('host.layouts.app')

@section('title', 'Chi tiết thanh toán')

@section('content')

<style>
    .payment-detail-container {
        font-family: inherit;
        max-width: 900px;
        margin: 0 auto;
        padding: 20px;
        color: #23272E;
        background-color: #FBFAF6;
    }
    .payment-detail-container h1 {
        font-size: 1.75rem;
        font-weight: 700;
        color: #1C3557;
        margin-top: 0;
        margin-bottom: 0.25rem;
    }
    .payment-detail-container .back-link {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        color: #5A626E;
        text-decoration: none;
        font-size: 0.95rem;
        font-weight: 500;
        transition: color 0.15s ease;
        margin-top: 1.5rem;
    }
    .payment-detail-container .back-link:hover {
        color: #1C3557;
    }

    .payment-detail-container .alert {
        padding: 1rem;
        border-radius: 8px;
        margin-bottom: 1.5rem;
        font-size: 0.95rem;
        font-weight: 500;
        border-left: 4px solid transparent;
    }
    .payment-detail-container .alert-success {
        color: #1F6B3A;
        background: #EEF6F0;
        border-left-color: #1F6B3A;
    }
    .payment-detail-container .alert-error {
        color: #8A2722;
        background: #FBF0EE;
        border-left-color: #A3302A;
    }

    .payment-detail-container .card {
        background: white;
        padding: 1.75rem;
        border-radius: 12px;
        margin-bottom: 1.5rem;
        border: 1px solid #E3E2DC;
        box-shadow: 0 1px 3px rgba(0, 0, 0, 0.02);
    }
    .payment-detail-container .card h2 {
        font-size: 1.2rem;
        font-weight: 600;
        margin-top: 0;
        margin-bottom: 1.25rem;
        color: #2C3139;
        padding-bottom: 0.5rem;
        border-bottom: 1px solid #F3F1EA;
    }

    .payment-detail-container .grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
        gap: 1.5rem;
    }
    .payment-detail-container .field label {
        display: block;
        font-size: 0.75rem;
        font-weight: 600;
        color: #5A626E;
        margin-bottom: 0.35rem;
        text-transform: uppercase;
        letter-spacing: 0.05em;
    }
    .payment-detail-container .field .value {
        font-size: 1rem;
        font-weight: 500;
        color: #23272E;
    }
    .payment-detail-container .code-highlight {
        font-family: inherit;
        background: #F3F1EA;
        padding: 2px 6px;
        border-radius: 4px;
        font-size: 0.9rem;
    }

    .proof-wrapper {
        margin-top: 1.5rem;
        padding-top: 1.5rem;
        border-top: 1px solid #F3F1EA;
    }
    .proof-image {
        max-width: 100%;
        width: 420px;
        height: auto;
        border-radius: 8px;
        border: 1px solid #E3E2DC;
        box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05);
    }

    .form-group {
        display: flex;
        flex-direction: column;
        gap: 0.5rem;
        margin-bottom: 1.25rem;
    }
    .form-group input[type="text"] {
        font-family: inherit;
        border: 1px solid #CFCDC4;
        border-radius: 6px;
        padding: 10px 12px;
        background-color: #fff;
        color: #23272E;
        font-size: 0.95rem;
        width: 100%;
        max-width: 360px;
        box-sizing: border-box;
        transition: border-color 0.15s ease, box-shadow 0.15s ease;
    }
    .form-group input[type="text"]:focus {
        outline: none;
        border-color: #1C3557;
        box-shadow: 0 0 0 3px rgba(28, 53, 87, 0.1);
    }

    .btn-confirm {
        padding: 12px 24px;
        background: #1C3557;
        color: white;
        border: none;
        border-radius: 8px;
        cursor: pointer;
        font-size: 0.9rem;
        font-weight: 600;
        transition: background-color 0.15s ease, transform 0.1s ease;
        display: inline-flex;
        align-items: center;
        justify-content: center;
    }
    .btn-confirm:hover {
        background: #142844;
    }
    .btn-confirm:active {
        transform: scale(0.98);
    }
</style>

<div class="payment-detail-container">

    <h1>Chi tiết đơn thanh toán</h1>
    <p style="color:#5A626E; margin-top: 0; margin-bottom: 1.5rem; font-size: 0.95rem;">
        Quản lý và phê duyệt thông tin giao dịch của khách hàng.
    </p>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    @if(session('error'))
        <div class="alert alert-error">{{ session('error') }}</div>
    @endif

    <div class="card">
        <h2>Thông tin giao dịch</h2>

        <div class="grid">
            <div class="field">
                <label>Mã thanh toán</label>
                <div class="value"><strong>#{{ $payment->id }}</strong></div>
            </div>

            <div class="field">
                <label>Trạng thái</label>
                <div class="value" style="font-weight: 600; color: #1C3557;">
                    {{ $payment->displayStatusLabel() }}
                </div>
            </div>

            <div class="field">
                <label>Mã Booking</label>
                <div class="value">
                    @if($payment->booking?->booking_code)
                        <span class="code-highlight">{{ $payment->booking->booking_code }}</span>
                    @else
                        <span style="color: #5A626E;">—</span>
                    @endif
                </div>
            </div>

            <div class="field">
                <label>Khách hàng</label>
                <div class="value">{{ $payment->booking?->customerName() ?? '—' }}</div>
            </div>

            <div class="field">
                <label>Phòng đặt</label>
                <div class="value">{{ $payment->booking?->roomTypeLabel() ?? '—' }}</div>
            </div>

            <div class="field">
                <label>Số tiền</label>
                <div class="value" style="color: #1C3557; font-weight: 600;">
                    {{ number_format($payment->amount) }} VNĐ
                </div>
            </div>

            <div class="field">
                <label>Mã tham chiếu VNPay (vnp_TxnRef)</label>
                <div class="value">{{ $payment->gateway_txn_ref ?? '—' }}</div>
            </div>

            <div class="field">
                <label>Mã giao dịch (Hệ thống)</label>
                <div class="value">{{ $payment->transaction_code ?? '—' }}</div>
            </div>

            <div class="field">
                <label>Hạn thanh toán</label>
                <div class="value" style="color: #3F4651; font-size: 0.95rem;">
                    {{ $payment->deposit_deadline?->format('d/m/Y H:i') ?? '—' }}
                </div>
            </div>

            <div class="field">
                <label>Thời gian thanh toán</label>
                <div class="value" style="color: #3F4651; font-size: 0.95rem;">
                    {{ $payment->paid_at?->format('d/m/Y H:i') ?? '—' }}
                </div>
            </div>
        </div>

    </div>

    @if($payment->booking)
        <div class="card">
            <h2>Tình trạng thanh toán của đơn</h2>
            <x-payment-summary :booking="$payment->booking" />

            @if($payment->transactions->isNotEmpty())
                <h3 style="margin:18px 0 8px;font-size:.85rem;color:#5A626E;">Giao dịch</h3>
                @foreach($payment->transactions as $transaction)
                    <div style="display:flex;justify-content:space-between;gap:12px;padding:6px 0;border-bottom:1px solid #F3F1EA;font-size:.9rem;">
                        <span>{{ $transaction->recorded_at->format('d/m/Y H:i') }} · {{ $transaction->methodLabel() }}
                            @if($transaction->reference_code) · Mã GD {{ $transaction->reference_code }}@endif</span>
                        <strong>{{ number_format((float) $transaction->amount, 0, ',', '.') }} VND</strong>
                    </div>
                @endforeach
            @endif

            @if(! in_array($payment->booking->status, ['cancelled'], true) && $payment->booking->remainingToPay() > 0)
                <p style="margin:14px 0 0;color:#5A626E;font-size:.9rem;">
                    Khách nộp tiền tại quầy: ghi nhận ở <a href="{{ route('host.payments.record', $payment->booking_id) }}">trang thu tiền theo đặt phòng</a>.
                </p>
            @endif
        </div>
    @endif

    <a href="{{ route('host.payments.index') }}" class="back-link">
        ← Quay lại danh sách thanh toán
    </a>

</div>

@endsection