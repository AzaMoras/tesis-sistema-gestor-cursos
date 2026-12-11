@if ($pagina->hasPages())
    <nav class="panel-paginacion" aria-label="{{ $etiqueta }}">
        @if ($pagina->onFirstPage())
            <span class="panel-pagina-inactiva">Anterior</span>
        @else
            <a class="btn btn-outline" href="{{ $pagina->previousPageUrl() }}" rel="prev">Anterior</a>
        @endif
        @if ($pagina->currentPage() <= $pagina->lastPage())
            <span>Página {{ $pagina->currentPage() }} de {{ $pagina->lastPage() }}</span>
        @else
            <a class="btn btn-outline" href="{{ $pagina->url(1) }}">Primera página</a>
        @endif
        @if ($pagina->hasMorePages())
            <a class="btn btn-outline" href="{{ $pagina->nextPageUrl() }}" rel="next">Siguiente</a>
        @else
            <span class="panel-pagina-inactiva">Siguiente</span>
        @endif
    </nav>
@endif
