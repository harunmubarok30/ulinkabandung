@props(['place', 'color' => '#57534e'])
@php
    // Belum ada foto tempat: kepala kartu memakai warna kategori (sama dengan titik di peta) dan huruf awal nama.
    $initial = mb_strtoupper(preg_match('/[\p{L}\p{N}]/u', $place->name, $m) ? $m[0] : '#');
    $avg = $place->averageRating();
    $official = $place->relationLoaded('coverPhoto') ? $place->coverPhoto : null;
    $cover = $official?->thumbUrl() ?? $place->category?->coverUrl();
@endphp
{{-- Kartu vertikal untuk baris geser "Populer" di beranda (gaya kartu Stitch: kategori di kiri atas, rating di kanan atas). --}}
<a href="{{ route('places.show', $place) }}"
    class="group flex w-64 shrink-0 snap-start flex-col overflow-hidden rounded-2xl border border-line/40 bg-white shadow-xs transition-all hover:shadow-md sm:w-60">
    <div class="relative flex h-36 items-end overflow-hidden p-3 text-white" style="background: linear-gradient(135deg, {{ $color }}, {{ $color }}b3);">
        @if ($cover)
            {{-- Foto resmi tempat bila ada; bila tidak, sampul generik kategori (bukan foto tempat ini). --}}
            <img src="{{ $cover }}" alt="" loading="lazy" class="absolute inset-0 size-full object-cover transition-transform duration-300 group-hover:scale-105">
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-black/20" aria-hidden="true"></div>
            @unless ($official)<span class="relative rounded bg-black/40 px-1.5 py-0.5 text-[10px] font-medium text-white/90 backdrop-blur-sm">Ilustrasi kategori</span>@endunless
        @else
            <span class="text-5xl font-bold leading-none opacity-90 transition-transform duration-300 group-hover:scale-105" aria-hidden="true">{{ $initial }}</span>
        @endif
        <div class="absolute inset-x-2.5 top-2.5 flex items-start justify-between">
            <span class="rounded-full bg-white/90 px-2.5 py-0.5 text-[11px] font-semibold text-brand shadow-xs">{{ $place->category->name ?? '' }}</span>
            @if ($avg !== null)
                <span class="rounded-full bg-black/60 px-2 py-0.5 text-[11px] font-bold text-amber-300 backdrop-blur-md" title="{{ $place->review_count }} review">★ {{ number_format($avg, 1, ',', '.') }} <span class="font-normal text-white/80">({{ $place->review_count }})</span></span>
            @endif
        </div>
    </div>
    <div class="flex flex-1 flex-col gap-1.5 p-3.5">
        <h3 class="line-clamp-2 text-sm font-bold leading-snug transition-colors group-hover:text-brand">{{ $place->name }}</h3>
        <p class="flex items-center gap-1 truncate text-xs text-ink-muted">
            <svg class="size-3.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 21s-7-6.2-7-11a7 7 0 1 1 14 0c0 4.8-7 11-7 11Z"/><circle cx="12" cy="10" r="2.5"/></svg>
            <span class="truncate">{{ $place->district->name ?? '' }}</span>
        </p>
        <x-place-meta :place="$place" :show-rating="false" class="mt-auto border-t border-line/30 pt-2" />
    </div>
</a>
