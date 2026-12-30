@if ($paginator->hasPages())
<nav class="inline-flex items-center gap-1" role="navigation">
    @if ($paginator->onFirstPage())
    <span class="pagination-link pagination-disabled" aria-disabled="true">
        ← Prev
    </span>
    @else
    <a href="{{ $paginator->previousPageUrl() }}" class="pagination-link" rel="prev">
        ← Prev
    </a>
    @endif

    @foreach ($elements as $element)
    @if (is_string($element))
    <span class="pagination-link pagination-disabled">{{ $element }}</span>
    @endif
    @if (is_array($element))
    @foreach ($element as $page => $url)
    @if ($page == $paginator->currentPage())
    <span class="pagination-link pagination-active" aria-current="page">{{ $page }}</span>
    @else
    <a href="{{ $url }}" class="pagination-link">{{ $page }}</a>
    @endif
    @endforeach
    @endif
    @endforeach

    @if ($paginator->hasMorePages())
    <a href="{{ $paginator->nextPageUrl() }}" class="pagination-link" rel="next">
        Next →
    </a>
    @else
    <span class="pagination-link pagination-disabled" aria-disabled="true">
        Next →
    </span>
    @endif
</nav>
@endif
