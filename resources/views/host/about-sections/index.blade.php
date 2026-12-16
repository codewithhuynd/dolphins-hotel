@extends('host.layouts.app')

@section('title', 'Quản lý mục Giới thiệu')

@section('content')

<style>
    .sections-container {
        font-family: inherit;
        max-width: 1100px;
        margin: 0 auto;
        padding: 20px;
        color: #23272E;
    }

    .page-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 1.5rem;
    }
    .page-header h1 {
        font-size: 1.75rem;
        font-weight: 700;
        color: #1C3557;
        margin: 0;
    }
    .btn-create {
        display: inline-flex;
        align-items: center;
        padding: 10px 16px;
        background: #1C3557;
        color: white !important;
        text-decoration: none;
        border-radius: 8px;
        font-size: 0.9rem;
        font-weight: 600;
        transition: background-color 0.15s ease;
        box-shadow: 0 1px 2px rgba(0, 0, 0, 0.05);
    }
    .btn-create:hover {
        background: #142844;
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

    .col-id { width: 80px; font-weight: 600; color: #5A626E !important; }
    .col-title { width: 220px; font-weight: 600; color: #ffffff !important; }
    .col-actions { width: 160px; white-space: nowrap; }

    .action-group {
        display: flex;
        gap: 8px;
        align-items: center;
    }
    .btn-edit {
        padding: 6px 12px;
        background: #1C3557;
        color: white !important;
        text-decoration: none;
        border-radius: 6px;
        font-size: 0.85rem;
        font-weight: 600;
        transition: background-color 0.15s ease;
    }
    .btn-edit:hover {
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
</style>

<div class="sections-container">

    <div class="page-header">
        <h1>Quản lý mục Giới thiệu</h1>
        <a href="{{ route('host.about-sections.create') }}" class="btn-create">
            Thêm mới
        </a>
    </div>

    @if(session('success'))
        <div class="alert-success">{{ session('success') }}</div>
    @endif

    <div class="table-responsive">
        <table class="admin-table">
            <thead>
                <tr>
                    <th class="col-id">ID</th>
                    <th class="col-title">Tiêu đề</th>
                    <th>Mô tả</th>
                    <th class="col-actions">Hành động</th>
                </tr>
            </thead>
            <tbody>
                @forelse($sections as $section)
                    <tr>
                        <td class="col-id">#{{ $section->id }}</td>
                        <td class="col-id">{{ $section->title }}</td>
                        <td style="line-height: 1.5; color: #3F4651;">
                            {{ Str::limit($section->description, 120, '...') }}
                        </td>
                        <td class="col-actions">
                            <div class="action-group">
                                <a href="{{ route('host.about-sections.edit', $section) }}" class="btn-edit">
                                    Sửa
                                </a>

                                <form action="{{ route('host.about-sections.destroy', $section) }}"
                                      method="POST"
                                      style="display:inline-block;"
                                      onsubmit="return confirm('Xóa mục này?')">
                                    @csrf
                                    @method('DELETE')

                                    <button type="submit" class="btn-delete">
                                        Xóa
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4" class="empty-row">
                            Không tìm thấy mục giới thiệu nào.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

</div>

@endsection