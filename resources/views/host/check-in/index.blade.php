@extends('host.layouts.app')

@section('title', 'Check-in')

@section('content')
@include('host.partials.staff-page-styles')

<div class="staff-page" style="max-width:1150px;">
    <h1>Check-in (Nhận phòng)</h1>
    <p class="subtitle">Đặt phòng đã đến ngày nhận phòng. Kiểm tra giấy tờ của khách và xác nhận nhận phòng.</p>

    @if (session('error'))
        <div class="alert alert-error">{{ session('error') }}</div>
    @endif

    <form method="GET" action="{{ route('host.check-in.index') }}" class="card" style="display:flex;gap:12px;flex-wrap:wrap;align-items:flex-end;padding:16px;">
        <div style="flex:1 1 280px;">
            <label for="q">Tìm đặt phòng</label>
            <input type="search" id="q" name="q" class="form-control" value="{{ request('q') }}" placeholder="Mã đặt phòng (BK-...), tên khách, SĐT">
        </div>
        <button type="submit" class="btn btn-primary"><i class="fa-solid fa-magnifying-glass"></i> Tìm</button>
    </form>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Mã đặt phòng</th>
                    <th>Khách hàng</th>
                    <th>Phòng</th>
                    <th>Nhận - trả phòng</th>
                    <th>Tình trạng</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($bookings as $booking)
                    @php $problems = $booking->checkInProblems(); @endphp
                    <tr>
                        <td style="font-weight:700;">{{ $booking->booking_code }}</td>
                        <td>{{ $booking->customerName() }} <div class="muted">{{ $booking->contact_phone }}</div></td>
                        <td>{{ $booking->room?->room_code ?? '—' }} <div class="muted">{{ $booking->assignmentStatusLabel() }}</div></td>
                        <td style="white-space:nowrap;">
                            {{ $booking->check_in_date->format('d/m/Y') }} - {{ $booking->check_out_date->format('d/m/Y') }}
                            @if ($booking->check_in_date->lt(today())) <div class="muted" style="color:#7A5A12;">Đến muộn</div> @endif
                        </td>
                        <td>
                            @if ($problems)
                                <span class="badge badge-amber">Cần xử lý</span>
                                <div class="muted">{{ $problems[0][1] }}</div>
                            @else
                                <span class="badge badge-green">Sẵn sàng check-in</span>
                            @endif
                        </td>
                        <td style="text-align:right;">
                            <a href="{{ route('host.check-in.show', $booking) }}" class="btn {{ $problems ? 'btn-light' : 'btn-primary' }}" style="padding:7px 12px;font-size:.85rem;">
                                {{ $problems ? 'Xem' : 'Check-in' }}
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" style="text-align:center;padding:36px;color:#5A626E;">
                            <i class="fa-solid fa-magnifying-glass" style="display:block;font-size:22px;color:#5A626E;margin-bottom:8px;"></i>
                            {{ $notFoundMessage ?? 'Hôm nay không có đặt phòng nào cần check-in.' }}
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
