@php
    $class = match ($label) {
        'Đã thanh toán đủ' => 'badge-green',
        'Đã đặt cọc, còn nợ' => 'badge-blue',
        'Đã cọc một phần' => 'badge-amber',
        default => 'badge-gray',
    };
@endphp
<span class="badge {{ $class }}">{{ $label }}</span>
