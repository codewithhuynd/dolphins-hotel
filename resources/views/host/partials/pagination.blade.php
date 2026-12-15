@if ($paginator->hasPages())
    <nav style="display:flex;justify-content:center;align-items:center;gap:6px;flex-wrap:wrap;margin-top:20px;font-family:inherit;" aria-label="Phân trang">

        @php
            $base = 'display:inline-block;min-width:36px;padding:8px 12px;border-radius:8px;font-size:13px;font-weight:700;text-align:center;text-decoration:none;border:1px solid #E3E2DC;';
            $normal = $base.'background:#fff;color:#2C3139;';
            $active = $base.'background:#1C3557;color:#fff;border-color:#1C3557;';
            $disabled = $base.'background:#FBFAF6;color:#CFCDC4;';
        @endphp

        @if ($paginator->onFirstPage())
            <span style="{{ $disabled }}">‹</span>
        @else
            <a href="{{ $paginator->previousPageUrl() }}" rel="prev" style="{{ $normal }}">‹</a>
        @endif

        @foreach ($elements as $element)
            @if (is_string($element))
                <span style="{{ $disabled }}">{{ $element }}</span>
            @endif

            @if (is_array($element))
                @foreach ($element as $page => $url)
                    @if ($page == $paginator->currentPage())
                        <span style="{{ $active }}" aria-current="page">{{ $page }}</span>
                    @else
                        <a href="{{ $url }}" style="{{ $normal }}">{{ $page }}</a>
                    @endif
                @endforeach
            @endif
        @endforeach

        @if ($paginator->hasMorePages())
            <a href="{{ $paginator->nextPageUrl() }}" rel="next" style="{{ $normal }}">›</a>
        @else
            <span style="{{ $disabled }}">›</span>
        @endif

        <span style="width:100%;text-align:center;font-size:12px;color:#5A626E;margin-top:4px;">
            Hiển thị {{ $paginator->firstItem() }}–{{ $paginator->lastItem() }} / {{ $paginator->total() }} kết quả
        </span>
    </nav>
@endif
