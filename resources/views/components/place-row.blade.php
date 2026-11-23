@props(['place', 'color' => '#57534e'])
@php
    $initial = mb_strtoupper(preg_match('/[\p{L}\p{N}]/u', $place->name, $m) ? $m[0] : '#');
@endphp
{{-- Kartu horizontal untuk daftar "Rekomendasi" di beranda: kotak warna kategori di kiri, info di kanan. --}}
<a href="{{ route('places.show', $place) }}"
    class="group flex items-center gap-3 rounded-2xl border border-stone-200 bg-white p-3 transition hover:border-amber-300 hover:shadow-sm">
    <span class="flex size-16 shrink-0 items-center justify-center rounded-xl text-2xl font-bold text-white" style="background-color: {{ $color }};" aria-hidden="true">{{ $initial }}</span>
    <div class="min-w-0 flex-1">
        <h3 class="truncate font-semibold group-hover:text-amber-700">{{ $place->name }}</h3>
        <p class="truncate text-xs text-stone-500">{{ $place->category->name ?? '' }} &middot; {{ $place->district->name ?? '' }}</p>
        <x-place-meta :place="$place" class="mt-1.5" />
    </div>
</a>
