@props(['place', 'color' => '#57534e'])
@php
    $official = $place->relationLoaded('coverPhoto') ? $place->coverPhoto : null;
    $cover = $official?->thumbUrl() ?? $place->category?->coverUrl();
    $status = $place->openStatus();
    $avg = $place->averageRating();
    $startPrice = $place->startingPrice();
    $initial = mb_strtoupper(preg_match('/[\p{L}\p{N}]/u', $place->name, $m) ? $m[0] : '#');
@endphp
{{-- Kartu hasil pencarian: foto di kiri, info ringkas di kanan, lalu baris fasilitas (Wi-Fi/stopkontak/parkir).
     Di HP baris fasilitas selebar kartu dan seluruh kartu bisa diketuk; tombol Lihat Detail muncul mulai layar sm. --}}
<article class="group relative grid grid-cols-[6rem_minmax(0,1fr)] gap-x-3 gap-y-2.5 rounded-2xl border border-line/40 bg-white p-3 shadow-2xs transition-all hover:border-brand-container/50 hover:shadow-md sm:grid-cols-[9rem_minmax(0,1fr)] sm:grid-rows-[1fr_auto] sm:gap-x-4 sm:gap-y-1 sm:p-4">
    <a href="{{ route('places.show', $place) }}" class="relative block size-24 overflow-hidden rounded-xl sm:row-span-2 sm:size-36" tabindex="-1" aria-hidden="true">
        @if ($cover)
            <img src="{{ $cover }}" alt="" loading="lazy" @if (! $official) title="Ilustrasi kategori" @endif class="size-full object-cover transition-transform duration-300 group-hover:scale-105">
        @else
            <span class="flex size-full items-center justify-center text-4xl font-bold text-white" style="background-color: {{ $color }};">{{ $initial }}</span>
        @endif
        @if ($status && $status['open'])
            <span class="absolute left-1.5 top-1.5 rounded-full bg-open px-2 py-0.5 text-[10px] font-bold text-white shadow">● Buka</span>
        @endif
    </a>
    <div class="flex min-w-0 flex-col gap-1.5">
        <div class="flex items-start justify-between gap-2">
            <h3 class="min-w-0 text-base font-bold leading-snug"><a href="{{ route('places.show', $place) }}" class="transition-colors after:absolute after:inset-0 after:rounded-2xl after:content-[''] hover:text-brand">{{ $place->name }}</a></h3>
            @if ($avg !== null)
                <span class="shrink-0 text-sm font-bold text-brand" title="{{ $place->review_count }} review">★ {{ number_format($avg, 1, ',', '.') }}
                    <span class="text-xs font-normal text-ink-muted">({{ $place->review_count }})</span></span>
            @endif
        </div>
        <p class="text-xs text-ink-muted">{{ $place->category->name ?? '' }} &middot; {{ $place->district->name ?? '' }}</p>
        <x-place-meta :place="$place" :show-rating="false" :show-wifi="false" />
        @if ($place->address)
            <p class="line-clamp-1 text-xs text-ink-soft"><span aria-hidden="true">📍</span> {{ $place->address }}</p>
        @endif
    </div>
    <div class="col-span-2 flex flex-wrap items-end justify-between gap-2 border-t border-line/30 pt-2.5 sm:col-span-1 sm:col-start-2 sm:border-0 sm:pt-0">
        <x-place-amenities :place="$place" class="min-w-0" />
        <a href="{{ route('places.show', $place) }}" class="relative z-10 ml-auto hidden rounded-lg bg-surface-container px-4 py-2 text-xs font-bold text-ink transition-colors hover:bg-brand hover:text-white sm:inline-block">Lihat Detail</a>
    </div>
</article>
