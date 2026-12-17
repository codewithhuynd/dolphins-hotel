@extends('host.layouts.app')

@section('title', 'Quản lý thanh toán')

@section('content')

<style>
    .payments-container{
        font-family: inherit;
        max-width: 1280px;
        margin: 0 auto;
        padding: 20px;
        color: #23272E;
    }

    .page-header{
        display:flex;
        justify-content:space-between;
        align-items:center;
        margin-bottom:20px;
        flex-wrap:wrap;
        gap:12px;
    }

    .page-header h1{
        font-size:1.75rem;
        font-weight:800;
        margin:0;
        color:#1C3557;
    }

    .sub-text{
        color:#5A626E;
        font-size:14px;
        margin-top:6px;
    }

    .card{
        background:white;
        border-radius:14px;
        border:1px solid #E3E2DC;
        box-shadow:0 10px 30px rgba(28, 53, 87,0.06);
        padding:12px 16px;
        min-width:180px;
    }

    .card-title{
        font-size:12px;
        color:#5A626E;
    }

    .card-value{
        font-size:22px;
        font-weight:800;
        color:#1C3557;
    }

    .alert{
        padding:12px 16px;
        border-radius:10px;
        margin-bottom:14px;
        font-weight:600;
        font-size:14px;
    }

    .alert-success{
        background:#E3F1E7;
        color:#1F6B3A;
    }

    .alert-error{
        background:#FBE7E5;
        color:#8A2722;
    }

    .alert-info{
        background:#E4EAF2;
        color:#142844;
    }

    .table-wrapper{
        background:white;
        border-radius:16px;
        border:1px solid #E3E2DC;
        overflow:hidden;
        box-shadow:0 10px 30px rgba(28, 53, 87,0.06);
    }

    table{
        width:100%;
        border-collapse:collapse;
        min-width:960px;
    }

    thead th{
        background:#1C3557;
        color:white;
        font-size:13px;
        text-align:left;
        padding:14px;
        font-weight:700;
    }

    tbody td{
        padding:14px;
        border-bottom:1px solid #F3F1EA;
        color:#2C3139;
        font-size:14px;
        vertical-align:middle;
        word-break:break-word;
    }

    tbody tr:hover td{
        background:#FBFAF6;
    }

    .badge{
        display:inline-block;
        padding:6px 10px;
        border-radius:999px;
        font-size:12px;
        font-weight:700;
        background:#F3F1EA;
        color:#3F4651;
        white-space:nowrap;
    }

    .code{
        font-family:monospace;
        font-weight:700;
        color:#1C3557;
    }

    .amount{
        font-weight:800;
        color:#1C3557;
    }

    .btn{
        display:inline-block;
        padding:8px 12px;
        background:#1C3557;
        color:white;
        border-radius:10px;
        font-weight:700;
        font-size:13px;
        text-decoration:none;
        white-space:nowrap;
    }

    .right{
        text-align:right;
    }
</style>

<div class="payments-container">

    @include('host.payments.partials.tabs')

    <div class="page-header">

        <div>
            <h1>Quản lý thanh toán</h1>
            <div class="sub-text">Theo dõi tất cả giao dịch thanh toán trong hệ thống</div>
        </div>

        <div class="card">
            <div class="card-title">Tổng thanh toán</div>
            <div class="card-value">{{ $payments->total() }}</div>
        </div>

    </div>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    @if(session('error'))
        <div class="alert alert-error">{{ session('error') }}</div>
    @endif

    @if(!empty($expiredCount))
        <div class="alert alert-info">
            {{ $expiredCount }} khoản đặt cọc quá hạn.
        </div>
    @endif

    @include('host.partials.list-filter', [
        'action' => route('host.payments.index'),
        'placeholder' => 'Mã giao dịch, mã booking, tên khách, email...',
        'selects' => [
            ['name' => 'type', 'label' => 'Loại', 'options' => $typeOptions],
            ['name' => 'status', 'label' => 'Trạng thái', 'options' => $statusOptions],
        ],
    ])

    <div class="table-wrapper">

        <table>

            <thead>
                <tr>
                    <th>ID</th>
                    <th>Loại</th>
                    <th>Mã đặt phòng</th>
                    <th>Khách hàng</th>
                    <th>Số tiền</th>
                    <th>Phương thức</th>
                    <th>Trạng thái</th>
                    <th>Hạn thanh toán</th>
                    <th class="right">Thao tác</th>
                </tr>
            </thead>

            <tbody>

                @forelse($payments as $payment)

                <tr>

                    <td style="white-space:nowrap;"><strong>#{{ $payment->id }}</strong></td>

                    <td>
                        <span class="badge">
                            {{ $payment->displayTypeLabel() }}
                        </span>
                    </td>

                    <td class="code">
                        {{ $payment->booking?->booking_code ?? '—' }}
                    </td>

                    <td>
                        {{ $payment->booking?->customerName() ?? '—' }}
                    </td>

                    <td class="amount" style="white-space:nowrap;">
                        {{ number_format($payment->deposit_amount) }} VNĐ
                    </td>

                    <td>
                        <span class="badge">
                            {{ $payment->displayMethodLabel() }}
                        </span>
                    </td>

                    <td>
                        {{ $payment->displayStatusLabel() }}
                    </td>

                    <td style="color:#5A626E;">
                        {{ $payment->deposit_deadline?->format('d/m/Y H:i') ?? '—' }}
                    </td>

                    <td class="right">
                        <a href="{{ route('host.payments.show', $payment) }}" class="btn">
                            Xem
                        </a>
                    </td>

                </tr>

                @empty

                <tr>
                    <td colspan="9" style="text-align:center;padding:40px;color:#5A626E;">
                        Không có dữ liệu thanh toán.
                    </td>
                </tr>

                @endforelse

            </tbody>

        </table>

    </div>

    {{ $payments->links('host.partials.pagination') }}

</div>

@endsection