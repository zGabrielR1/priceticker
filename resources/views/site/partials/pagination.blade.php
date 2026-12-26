@if ($paginator->hasPages())
    <nav aria-label="Páginas" class="mt-8 flex items-center justify-center gap-3 text-sm">
        @if ($paginator->onFirstPage()) <span class="btn opacity-40">Anterior</span> @else <a class="btn" rel="prev" href="{{ $paginator->previousPageUrl() }}">Anterior</a> @endif
        <span class="text-soft">Página {{ $paginator->currentPage() }} de {{ $paginator->lastPage() }}</span>
        @if ($paginator->hasMorePages()) <a class="btn" rel="next" href="{{ $paginator->nextPageUrl() }}">Próxima</a> @else <span class="btn opacity-40">Próxima</span> @endif
    </nav>
@endif
