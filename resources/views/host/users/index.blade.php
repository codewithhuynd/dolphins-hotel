@extends('host.layouts.app')

@section('title', 'Quản lý người dùng')

@section('content')

<div style="max-width:1280px;margin:0 auto;font-family: inherit;color:#23272E;">

    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:24px;flex-wrap:wrap;gap:12px;">

        <div>
            <p style="font-size:12px;color:#1F6B3A;font-weight:700;letter-spacing:1px;margin-bottom:6px;">
                Bảng quản trị
            </p>
            <h1 style="font-size:28px;font-weight:800;color:#1C3557;margin:0;">
                Quản lý người dùng
            </h1>
        </div>

        <div style="background:#fff;border:1px solid #E3E2DC;border-radius:12px;padding:12px 16px;min-width:180px;">
            <p style="font-size:12px;color:#5A626E;margin:0;">Tổng người dùng</p>
            <h3 style="margin:4px 0 0;font-size:22px;font-weight:800;">
                {{ $users->total() }}
            </h3>
        </div>

    </div>

    @if(session('success'))
        <div style="padding:14px 16px;background:#EEF6F0;border-left:4px solid #1F6B3A;border-radius:8px;margin-bottom:18px;color:#1F6B3A;font-weight:600;">
            {{ session('success') }}
        </div>
    @endif

    @if(session('error'))
        <div style="padding:14px 16px;background:#FBF6EC;border-left:4px solid #D4BC8A;border-radius:8px;margin-bottom:18px;color:#7A5A12;font-weight:600;">
            {{ session('error') }}
        </div>
    @endif

    @if($errors->any())
        <div style="padding:14px 16px;background:#FBF0EE;border-left:4px solid #A3302A;border-radius:8px;margin-bottom:18px;color:#8A2722;font-weight:600;">
            {{ $errors->first() }}
        </div>
    @endif

    @include('host.partials.list-filter', [
        'action' => route('host.users.index'),
        'placeholder' => 'Họ tên, email, số điện thoại...',
        'selects' => [
            ['name' => 'role', 'label' => 'Vai trò', 'options' => \App\Enums\UserRole::options()],
        ],
    ])

    <div style="background:#fff;border:1px solid #E3E2DC;border-radius:12px;overflow-x:auto;">

        <table style="width:100%;border-collapse:collapse;min-width:900px;">

            <thead>
                <tr style="background:#1C3557;color:#fff;">
                    <th style="padding:12px 10px;text-align:left;font-size:12px;">ID</th>
                    <th style="padding:12px 10px;text-align:left;font-size:12px;">Người dùng</th>
                    <th style="padding:12px 10px;text-align:left;font-size:12px;">Email</th>
                    <th style="padding:12px 10px;text-align:left;font-size:12px;">SĐT</th>
                    <th style="padding:12px 10px;text-align:left;font-size:12px;">Vai trò</th>
                    <th style="padding:12px 10px;text-align:left;font-size:12px;">Trạng thái</th>
                    <th style="padding:12px 10px;text-align:right;font-size:12px;">Thao tác</th>
                </tr>
            </thead>

            <tbody>

                @forelse($users as $user)

                @php
                    $roleText = 'Khách hàng';
                    $roleBg = '#E3F1E7';
                    $roleColor = '#1F6B3A';

                    if($user->isHost()){
                        $roleText = 'Quản trị';
                        $roleBg = '#E4EAF2';
                        $roleColor = '#142844';
                    } elseif ($user->isReceptionist()) {
                        $roleText = 'Lễ tân';
                        $roleBg = '#FBF0D9';
                        $roleColor = '#7A5A12';
                    }

                    [$statusText, $statusBg, $statusColor] = match (true) {
                        $user->isLocked() => ['Đã khoá', '#FBE7E5', '#8A2722'],
                        $user->isPendingInvitation() => ['Chờ kích hoạt', '#E4EAF2', '#142844'],
                        default => ['Hoạt động', '#EEF6F0', '#1F6B3A'],
                    };

                    $deleteBlockReason = $user->deletionBlockReason($user->bookings_count);
                    $isMe = auth()->id() === $user->id;
                    $btn = 'border:none;padding:8px 10px;border-radius:8px;font-size:12px;font-weight:700;margin-left:6px;cursor:pointer;';
                @endphp

                <tr style="border-bottom:1px solid #F3F1EA;">

                    <td style="padding:12px 10px;color:#5A626E;font-weight:600;">
                        #{{ $user->id }}
                    </td>

                    <td style="padding:12px 10px;font-weight:700;color:#1C3557;">
                        {{ $user->full_name }}
                    </td>

                    <td style="min-width:170px;overflow-wrap:anywhere;padding:12px 10px;color:#2C3139;">
                        {{ $user->email }}
                    </td>

                    <td style="padding:12px 10px;color:#2C3139;">
                        {{ $user->phone ?? '---' }}
                    </td>

                    <td style="padding:12px 10px;">
                        <span style="background:{{ $roleBg }};color:{{ $roleColor }};padding:6px 10px;border-radius:999px;font-size:12px;font-weight:700;">
                            {{ $roleText }}
                        </span>
                    </td>

                    <td style="padding:12px 10px;">
                        <span style="background:{{ $statusBg }};color:{{ $statusColor }};padding:6px 10px;border-radius:999px;font-size:12px;font-weight:700;">
                            {{ $statusText }}
                        </span>
                    </td>

                    <td style="padding:12px 10px;text-align:right;white-space:nowrap;">

                        <a href="{{ route('host.users.show', $user) }}"
                           style="text-decoration:none;background:#E4EAF2;color:#1C3557;padding:8px 10px;border-radius:8px;font-size:12px;font-weight:700;">
                            Xem
                        </a>

                        <a href="{{ route('host.users.edit', $user) }}"
                           style="text-decoration:none;background:#FBF6EC;color:#7A5A12;padding:8px 10px;border-radius:8px;font-size:12px;font-weight:700;margin-left:6px;">
                            Sửa
                        </a>

                        @if($user->isPendingInvitation() && ! $user->isLocked())
                            <form method="POST" action="{{ route('host.users.resend-invitation', $user) }}" style="display:inline;">
                                @csrf
                                <button style="{{ $btn }}background:#E4EAF2;color:#142844;">Gửi lại lời mời</button>
                            </form>
                        @endif

                        @if($user->isLocked())
                            <form method="POST" action="{{ route('host.users.unlock', $user) }}" style="display:inline;">
                                @csrf
                                <button style="{{ $btn }}background:#EEF6F0;color:#1F6B3A;">Mở khoá</button>
                            </form>
                        @elseif(! $user->isHost() && ! $isMe)
                            <form method="POST" action="{{ route('host.users.lock', $user) }}" style="display:inline;">
                                @csrf
                                <button onclick="return confirm('Khoá tài khoản {{ $user->email }}? Người này sẽ bị đăng xuất và không đăng nhập được nữa.')"
                                    style="{{ $btn }}background:#FBF0EE;color:#8A2722;">Khoá</button>
                            </form>
                        @endif

                        @if($deleteBlockReason || $isMe)
                            <span title="{{ $isMe ? 'Không thể xoá tài khoản của chính mình' : $deleteBlockReason }}"
                                style="display:inline-block;background:#F3F1EA;color:#5A626E;padding:8px 10px;border-radius:8px;font-size:12px;font-weight:700;margin-left:6px;cursor:not-allowed;">
                                Xóa
                            </span>
                        @else
                            <form method="POST" action="{{ route('host.users.destroy', $user) }}" style="display:inline;">
                                @csrf @method('DELETE')

                                <button onclick="return confirm('Xóa vĩnh viễn tài khoản {{ $user->email }}?')"
                                    style="{{ $btn }}background:#F3F1EA;color:#3F4651;">
                                    Xóa
                                </button>
                            </form>
                        @endif

                    </td>

                </tr>

                @empty

                <tr>
                    <td colspan="7" style="text-align:center;padding:40px;color:#5A626E;">Không tìm thấy người dùng nào.</td>
                </tr>

                @endforelse

            </tbody>

        </table>

    </div>

    {{ $users->links('host.partials.pagination') }}

</div>

@endsection