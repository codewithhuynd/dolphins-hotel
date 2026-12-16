@extends('host.layouts.app')

@section('title', 'Tin nhắn liên hệ')

@section('content')

<style>
    .messages-container {
        font-family: inherit;
        max-width: 1200px;
        margin: 0 auto;
        padding: 20px;
        color: #23272E;
    }

    .page-header {
        margin-bottom: 1.5rem;
    }
    .page-header h1 {
        font-size: 1.75rem;
        font-weight: 700;
        color: #1C3557;
        margin: 0;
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

    .table-responsive {
        width: 100%;
        overflow-x: auto;
        background: white;
        border-radius: 12px;
        border: 1px solid #E3E2DC;
        box-shadow: 0 1px 3px rgba(0, 0, 0, 0.02);
        margin-bottom: 1.5rem;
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
    .admin-table tr:last-child td {
        border-bottom: none;
    }
    .admin-table tr:hover td {
        background-color: #FBFAF6;
    }

    .col-id { width: 70px; font-weight: 600; color: #5A626E !important; }
    .col-name { font-weight: 600; color: #1C3557 !important; }
    .col-status { width: 120px; }
    .col-created { width: 160px; color: #5A626E; font-size: 0.9rem; }
    .col-actions { width: 160px; white-space: nowrap; }

    .status-badge {
        display: inline-block;
        padding: 4px 8px;
        border-radius: 6px;
        font-size: 0.75rem;
        font-weight: 700;
        letter-spacing: 0.05em;
        background: #F3F1EA;
        color: #3F4651;
    }

    .action-group {
        display: flex;
        gap: 8px;
        align-items: center;
    }
    .btn-view {
        padding: 6px 12px;
        background: #1C3557;
        color: white !important;
        text-decoration: none;
        border-radius: 6px;
        font-size: 0.85rem;
        font-weight: 600;
        transition: background-color 0.15s ease;
    }
    .btn-view:hover {
        background: #142844;
    }
    .btn-delete {
        padding: 6px 12px;
        background: #A3302A;
        color: white;
        border: none;
        border-radius: 6px;
        font-size: 0.85rem;
        font-weight: 600;
        cursor: pointer;
        transition: background-color 0.15s ease;
    }
    .btn-delete:hover {
        background: #8A2722;
    }

    .empty-row {
        text-align: center !important;
        padding: 3rem !important;
        color: #5A626E !important;
        font-style: italic;
    }

    .pagination-wrapper {
        margin-top: 1rem;
    }
</style>

<div class="messages-container">

    <div class="page-header">
        <h1>Tin nhắn liên hệ</h1>
    </div>

    @if(session('success'))
        <div class="alert-success">{{ session('success') }}</div>
    @endif

    <div class="table-responsive">
        <table class="admin-table">
            <thead>
                <tr>
                    <th class="col-id">ID</th>
                    <th class="col-name">Tên</th>
                    <th>Email</th>
                    <th>Người dùng</th>
                    <th class="col-status">Trạng thái</th>
                    <th class="col-created">Ngày tạo</th>
                    <th class="col-actions">Hành động</th>
                </tr>
            </thead>
            <tbody>
                @forelse($messages as $message)
                    <tr>
                        <td class="col-id">#{{ $message->id }}</td>
                        <td class="col-name">{{ $message->name }}</td>
                        <td>{{ $message->email }}</td>
                        <td style="color: #3F4651;">
                            {{ $message->user ? $message->user->full_name : 'Người dùng khách' }}
                        </td>
                        <td class="col-status">
                            <span class="status-badge">
                                {{ $message->statusLabel() }}
                            </span>
                        </td>
                        <td class="col-created">
                            {{ $message->created_at->format('d/m/Y H:i') }}
                        </td>
                        <td class="col-actions">
                            <div class="action-group">
                                <a href="{{ route('host.contact-messages.show', $message) }}" class="btn-view">
                                    Xem
                                </a>

                                @if (auth()->user()->isHost())
                                <form method="POST"
                                      action="{{ route('host.contact-messages.destroy', $message) }}"
                                      style="display:inline;"
                                      onsubmit="return confirm('Xóa tin nhắn này?')">
                                    @csrf
                                    @method('DELETE')

                                    <button type="submit" class="btn-delete">
                                        Xóa
                                    </button>
                                </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="empty-row">
                            Không có tin nhắn nào.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="pagination-wrapper">
        {{ $messages->links() }}
    </div>

</div>

@endsection