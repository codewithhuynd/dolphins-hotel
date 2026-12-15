@php($size = $size ?? 40)
@if($user->avatarUrl())
    <img src="{{ $user->avatarUrl() }}" alt="Ảnh đại diện của {{ $user->full_name }}"
         style="width:{{ $size }}px;height:{{ $size }}px;border-radius:9999px;object-fit:cover;flex-shrink:0;border:1px solid #E3E2DC;">
@else
    <span aria-hidden="true"
          style="width:{{ $size }}px;height:{{ $size }}px;border-radius:9999px;flex-shrink:0;display:inline-flex;align-items:center;justify-content:center;background:linear-gradient(135deg,#E4EAF2,#F9F7F2);color:#1C3557;font-weight:700;font-size:{{ round($size * 0.42) }}px;line-height:1;">
        {{ $user->initial() }}
    </span>
@endif
