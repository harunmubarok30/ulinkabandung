{{-- Nomor halaman gaya Stitch (pengganti pagination::tailwind bawaan Laravel). HP: Sebelumnya / "x dari y" / Berikutnya;
     layar lebar: ringkasan jumlah dan tombol nomor. Target ketuk minimal 40px. --}}
@if ($paginator->hasPages())
    @php
        $btn = 'inline-flex min-h-10 min-w-10 items-center justify-center rounded-xl px-3 text-sm font-semibold transition-colors';
        $idle = 'border border-line/60 bg-white text-ink hover:border-brand-container/60 hover:text-brand';
        $off = 'border border-line/40 bg-surface-low text-ink-muted cursor-not-allowed';
    @endphp
    <nav role="navigation" aria-label="Navigasi halaman" class="flex min-w-0 flex-col items-center gap-3 lg:flex-row lg:justify-between">
        <p class="text-xs text-ink-muted">
            Menampilkan <span class="font-semibold text-ink">{{ $paginator->firstItem() }}&ndash;{{ $paginator->lastItem() }}</span>
            dari <span class="font-semibold text-ink">{{ number_format($paginator->total(), 0, ',', '.') }}</span>
        </p>

        <div class="flex max-w-full flex-wrap items-center justify-center gap-1.5">
            @if ($paginator->onFirstPage())
                <span class="{{ $btn }} {{ $off }}" aria-disabled="true" aria-label="Halaman sebelumnya">&larr;<span class="ml-1 sm:hidden">Sebelumnya</span></span>
            @else
                <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="{{ $btn }} {{ $idle }}" aria-label="Halaman sebelumnya">&larr;<span class="ml-1 sm:hidden">Sebelumnya</span></a>
            @endif

            <span class="px-2 text-sm font-semibold text-ink-soft sm:hidden">{{ $paginator->currentPage() }} / {{ $paginator->lastPage() }}</span>

            <span class="hidden flex-wrap items-center justify-center gap-1.5 sm:flex">
                @foreach ($elements as $element)
                    @if (is_string($element))
                        <span class="px-1 text-sm text-ink-muted" aria-hidden="true">{{ $element }}</span>
                    @endif
                    @if (is_array($element))
                        @foreach ($element as $page => $url)
                            @if ($page == $paginator->currentPage())
                                <span aria-current="page" class="{{ $btn }} bg-brand text-white shadow-sm">{{ $page }}</span>
                            @else
                                <a href="{{ $url }}" class="{{ $btn }} {{ $idle }}" aria-label="Ke halaman {{ $page }}">{{ $page }}</a>
                            @endif
                        @endforeach
                    @endif
                @endforeach
            </span>

            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="{{ $btn }} {{ $idle }}" aria-label="Halaman berikutnya"><span class="mr-1 sm:hidden">Berikutnya</span>&rarr;</a>
            @else
                <span class="{{ $btn }} {{ $off }}" aria-disabled="true" aria-label="Halaman berikutnya"><span class="mr-1 sm:hidden">Berikutnya</span>&rarr;</span>
            @endif
        </div>
    </nav>
@endif
