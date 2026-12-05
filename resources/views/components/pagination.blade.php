@if($paginator->hasPages())
    <nav class="pagination" aria-label="Halaman hasil">
        <span>Baris {{ $paginator->firstItem() }}–{{ $paginator->lastItem() }}@if(method_exists($paginator, 'total')) dari {{ $paginator->total() }}@endif</span>
        <div>
            @if($paginator->onFirstPage())<span class="button subtle disabled">Sebelumnya</span>@else<a class="button subtle" href="{{ $paginator->previousPageUrl() }}">Sebelumnya</a>@endif
            @if($paginator->hasMorePages())<a class="button subtle" href="{{ $paginator->nextPageUrl() }}">Berikutnya</a>@else<span class="button subtle disabled">Berikutnya</span>@endif
        </div>
    </nav>
@endif
