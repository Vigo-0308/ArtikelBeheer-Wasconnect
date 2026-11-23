{{-- DENNIS – Epic 2: vorige/volgende, ook gebruikt door Prijslijst. --}}
<div class="pager">
    <span>
        {{ number_format($pagina->total(), 0, ',', '.') }} {{ $wat }}
        · pagina {{ $pagina->currentPage() }} van {{ $pagina->lastPage() }}
    </span>
    @if ($pagina->onFirstPage())
        <button type="button" disabled>Vorige</button>
    @else
        <a class="btn" href="{{ $pagina->previousPageUrl() }}">Vorige</a>
    @endif
    @if ($pagina->hasMorePages())
        <a class="btn" href="{{ $pagina->nextPageUrl() }}">Volgende</a>
    @else
        <button type="button" disabled>Volgende</button>
    @endif
</div>
