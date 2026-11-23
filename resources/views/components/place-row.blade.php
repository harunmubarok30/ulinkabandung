@props(['place', 'color' => '#57534e'])
@php
    $official = $place->relationLoaded('coverPhoto') ? $place->coverPhoto : null;
    $cover = $official?->thumbUrl() ?? $place->category?->coverUrl();
    $initial = mb_strtoupper(preg_match('/[\p{L}\p{N}]/u', $place->name, $m) ? $m[0] : '#');
@endphp
{{-- Kartu horizontal untuk daftar "Rekomendasi" di beranda: kotak warna kategori di kiri, info di kanan. --}}
<a href="{{ route('places.show', $place) }}"
    class="group flex items-start gap-3 rounded-2xl border border-line/40 bg-white p-3 shadow-2xs transition-all hover:border-brand-container/50 hover:shadow-xs">
    @if ($cover)
        <img src="{{ $cover }}" alt="" loading="lazy" @if (! $official) title="Ilustrasi kategori" @endif class="size-20 shrink-0 rounded-xl object-cover">
    @else
        <span class="flex size-20 shrink-0 items-center justify-center rounded-xl text-3xl font-bold text-white" style="background-color: {{ $color }};" aria-hidden="true">{{ $initial }}</span>
    @endif
    <div class="min-w-0 flex-1">
        <h3 class="truncate text-sm font-bold transition-colors group-hover:text-brand">{{ $place->name }}</h3>
        <p class="mt-0.5 truncate text-xs text-ink-muted">{{ $place->category->name ?? '' }} &middot; {{ $place->district->name ?? '' }}</p>
        <x-place-meta :place="$place" class="mt-1.5" />
    </div>
</a>
