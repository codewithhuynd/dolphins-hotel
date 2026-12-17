<div class="tabs" style="display:flex;gap:6px;border-bottom:1px solid #E3E2DC;margin-bottom:18px;">
    @foreach ([
        'host.payments.bookings' => ['Thu tiền theo đặt phòng', 'fa-cash-register'],
        'host.payments.index' => ['Khoản cọc & minh chứng chuyển khoản', 'fa-file-invoice-dollar'],
        'host.refunds.index' => ['Hoàn tiền', 'fa-rotate-left'],
    ] as $routeName => [$label, $icon])
        @php $active = request()->routeIs($routeName) || ($routeName === 'host.refunds.index' && request()->routeIs('host.refunds.*')); @endphp
        <a href="{{ route($routeName) }}"
           style="padding:10px 14px;text-decoration:none;font-weight:600;margin-bottom:-1px;border-bottom:2px solid {{ $active ? '#1C3557' : 'transparent' }};color:{{ $active ? '#1C3557' : '#5A626E' }};">
            <i class="fa-solid {{ $icon }}"></i> {{ $label }}
        </a>
    @endforeach
</div>
