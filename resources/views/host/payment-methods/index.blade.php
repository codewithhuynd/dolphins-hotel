@extends('host.layouts.app')

@section('title', 'Phương thức thanh toán')

@section('content')

<style>
    .payment-container {
        font-family: inherit;
        max-width: 1200px;
        margin: 0 auto;
        padding: 20px;
        color: #23272E;
    }

    .page-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 2rem;
    }

    .page-header h1 {
        font-size: 1.75rem;
        font-weight: 700;
        color: #1C3557;
        margin: 0;
    }

    .btn-create {
        padding: 10px 18px;
        background: #1C3557;
        color: white !important;
        text-decoration: none;
        border-radius: 8px;
        font-size: 0.9rem;
        font-weight: 600;
        transition: background-color 0.15s ease;
        display: inline-flex;
        align-items: center;
    }

    .btn-create:hover {
        background: #142844;
    }

    .table-responsive {
        width: 100%;
        overflow-x: auto;
        background: white;
        border-radius: 12px;
        border: 1px solid #E3E2DC;
        box-shadow: 0 1px 3px rgba(0, 0, 0, 0.02);
    }

    .admin-table {
        width: 100%;
        border-collapse: collapse;
        text-align: left;
        font-size: 0.95rem;
    }

    .admin-table th {
        background:#1C3557;
        color: white;
        padding: 14px 16px;
        font-weight: 600;
        font-size: 0.85rem;
        text-transform: uppercase;
        letter-spacing: 0.05em;
    }

    .admin-table td {
        padding: 16px;
        border-bottom: 1px solid #F3F1EA;
        color: #2C3139;
        vertical-align: middle;
    }

    .admin-table tr:hover td {
        background-color: #FBFAF6;
    }

    .col-id { width: 70px; font-weight: 600; color: #5A626E !important; }
    .col-name { font-weight: 600; color: #1C3557 !important; }
    .col-type { font-weight: 500; color: #3F4651; }
    .col-qr { width: 120px; text-align: center; }
    .col-status { width: 130px; }
    .col-actions { width: 160px; white-space: nowrap; }

    .qr-preview {
        width: 70px;
        height: 70px;
        object-fit: cover;
        border-radius: 6px;
        border: 1px solid #E3E2DC;
        display: block;
        margin: 0 auto;
        background: #FBFAF6;
    }

    .no-qr {
        font-size: 0.85rem;
        color: #5A626E;
        font-style: italic;
    }

    .badge {
        display: inline-flex;
        padding: 4px 10px;
        border-radius: 9999px;
        font-size: 0.75rem;
        font-weight: 600;
    }

    .badge-active {
        background: #E3F1E7;
        color: #1F6B3A;
    }

    .badge-inactive {
        background: #FBE7E5;
        color: #8A2722;
    }

    .action-group {
        display: flex;
        gap: 8px;
        align-items: center;
    }

    .btn-edit {
        padding: 6px 14px;
        background: #1C3557;
        color: white !important;
        text-decoration: none;
        border-radius: 6px;
        font-size: 0.85rem;
        font-weight: 600;
    }

    .btn-edit:hover {
        background: #142844;
    }

    .btn-delete {
        padding: 6px 14px;
        background: #A3302A;
        color: white;
        border: none;
        border-radius: 6px;
        font-size: 0.85rem;
        font-weight: 600;
        cursor: pointer;
    }

    .btn-delete:hover {
        background: #8A2722;
    }
</style>

<div class="payment-container">

    <div class="page-header">
        <h1>Phương thức thanh toán</h1>

        <a href="{{ route('host.payment-methods.create') }}" class="btn-create">
            Tạo phương thức mới
        </a>
    </div>

    <div class="table-responsive">
        <table class="admin-table">
            <thead>
                <tr>
                    <th class="col-id">ID</th>
                    <th class="col-name">Tên</th>
                    <th>Loại</th>
                    <th class="col-qr" style="text-align:center;">Mã QR</th>
                    <th class="col-status">Trạng thái</th>
                    <th class="col-actions">Thao tác</th>
                </tr>
            </thead>

            <tbody>
                @foreach($paymentMethods as $method)
                    <tr>
                        <td class="col-id">#{{ $method->id }}</td>
                        <td class="col-name">{{ $method->name }}</td>
                        <td class="col-type">{{ $method->typeLabel() }}</td>

                        <td class="col-qr">
                            @if($method->qr_image)
                                <img src="{{ asset('storage/' . $method->qr_image) }}"
                                     class="qr-preview"
                                     alt="QR Code">
                            @else
                                <span class="no-qr">Không có QR</span>
                            @endif
                        </td>

                        <td class="col-status">
                            @if($method->is_active)
                                <span class="badge badge-active">Hoạt động</span>
                            @else
                                <span class="badge badge-inactive">Không hoạt động</span>
                            @endif
                        </td>

                        <td class="col-actions">
                            <div class="action-group">
                                <a href="{{ route('host.payment-methods.edit', $method) }}"
                                   class="btn-edit">
                                    Sửa
                                </a>

                                <form method="POST"
                                      action="{{ route('host.payment-methods.destroy', $method) }}"
                                      style="display:inline;">
                                    @csrf
                                    @method('DELETE')

                                    <button type="submit"
                                            class="btn-delete"
                                            onclick="return confirm('Bạn có chắc muốn xoá?')">
                                        Xoá
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>

        </table>
    </div>

</div>

@endsection