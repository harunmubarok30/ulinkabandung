{{-- Tombol "Kembali" (tujuan dihitung App\Support\BackLink). compact = tombol ikon saja, untuk di atas peta. --}}
@props(['href', 'compact' => false])

@if ($compact)
    <a href="{{ $href }}" data-back-link aria-label="Kembali ke halaman sebelumnya" title="Kembali"
        {{ $attributes->class('flex size-12 shrink-0 items-center justify-center rounded-2xl border border-line/50 bg-white text-brand shadow-md transition-colors hover:bg-brand-soft/60') }}>
        <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 12H5M11 18l-6-6 6-6"/></svg>
    </a>
@else
    <a href="{{ $href }}" data-back-link aria-label="Kembali ke halaman sebelumnya"
        {{ $attributes->class('group inline-flex min-h-10 items-center gap-2 self-start rounded-full py-1 pr-3 text-sm font-semibold text-brand transition-colors hover:text-brand-strong focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand') }}>
        <span class="flex size-8 items-center justify-center rounded-full bg-brand-soft text-brand ring-1 ring-amber-200/80 transition-transform duration-150 group-hover:-translate-x-0.5 group-hover:bg-amber-100" aria-hidden="true">
            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M19 12H5M11 18l-6-6 6-6"/></svg>
        </span>
        Kembali
    </a>
@endif
