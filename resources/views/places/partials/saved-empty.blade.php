{{-- Keadaan kosong halaman Tersimpan & koleksi (gaya Stitch). --}}
<section class="flex flex-col items-center gap-4 rounded-3xl bg-white px-6 py-10 text-center shadow-sm">
    <span class="flex size-24 items-center justify-center rounded-full bg-brand-soft/80 text-brand" aria-hidden="true">
        <svg class="size-11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
            @if ($ikon === 'koleksi')<path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7Z"/><path d="M12 11v4M10 13h4"/>
            @else<path d="M6 3h12a1 1 0 0 1 1 1v17l-7-4-7 4V4a1 1 0 0 1 1-1Z"/><path d="M12 8v5M9.5 10.5h5"/>@endif
        </svg>
    </span>
    <h2 class="text-xl font-extrabold">{{ $judul }}</h2>
    <p class="max-w-md text-sm leading-relaxed text-ink-soft">{{ $isi }}</p>
    <a href="{{ route('search') }}" class="inline-flex items-center gap-2 rounded-xl bg-brand px-6 py-3 text-sm font-bold text-white shadow-sm hover:bg-brand-strong">Mulai jelajahi tempat</a>
    <a href="{{ route('home') }}" class="py-2 text-sm font-semibold text-brand hover:underline">Lihat rekomendasi terpopuler &rarr;</a>
</section>
