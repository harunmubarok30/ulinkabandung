@props(['place', 'color' => '#57534e'])
@php
    // Belum ada foto tempat: kepala kartu memakai warna kategori (sama dengan titik di peta) dan huruf awal nama.
    $initial = mb_strtoupper(preg_match('/[\p{L}\p{N}]/u', $place->name, $m) ? $m[0] : '#');
@endphp
{{-- Kartu vertikal untuk baris geser "Populer" di beranda. --}}
<a href="{{ route('places.show', $place) }}"
    class="group flex w-64 shrink-0 snap-start flex-col overflow-hidden rounded-2xl border border-stone-200 bg-white shadow-sm transition hover:-translate-y-0.5 hover:border-amber-300 hover:shadow-md sm:w-60">
    <div class="flex h-24 items-end justify-between p-3 text-white" style="background: linear-gradient(135deg, {{ $color }}, {{ $color }}b3);">
        <span class="text-4xl font-bold leading-none opacity-90" aria-hidden="true">{{ $initial }}</span>
        <span class="rounded-full bg-white/90 px-2.5 py-0.5 text-xs font-semibold text-stone-800">{{ $place->category->name ?? '' }}</span>
    </div>
    <div class="flex flex-1 flex-col gap-1.5 p-3">
        <h3 class="line-clamp-2 font-semibold leading-snug group-hover:text-amber-700">{{ $place->name }}</h3>
        <p class="truncate text-xs text-stone-500">{{ $place->district->name ?? '' }}</p>
        <x-place-meta :place="$place" class="mt-auto pt-1" />
    </div>
</a>
