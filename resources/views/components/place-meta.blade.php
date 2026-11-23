@props(['place'])
@php
    $status = $place->openStatus();
    $avg = $place->averageRating();
    $startPrice = $place->startingPrice();
@endphp
{{-- Baris info ringkas kartu tempat: rating, status buka, Wi-Fi, dan harga mulai dari. Dipakai kartu geser dan kartu daftar di beranda. --}}
<div {{ $attributes->class(['flex flex-wrap items-center gap-x-3 gap-y-1 text-xs']) }}>
    @if ($avg !== null)
        <span class="rounded-full bg-amber-50 px-2 py-0.5 font-semibold text-amber-700" title="{{ $place->review_count }} review">
            ★ {{ number_format($avg, 1, ',', '.') }} <span class="font-normal text-amber-600">({{ $place->review_count }})</span>
        </span>
    @endif
    @if ($status)
        <span class="font-medium {{ $status['open'] ? 'text-emerald-700' : 'text-stone-500' }}">
            {{ $status['open'] ? '● ' : '○ ' }}{{ $status['label'] }}
        </span>
    @endif
    <x-wifi-badge :speed="$place->wifi_speed" />
    @if ($startPrice)
        <x-price-badge :amount="$startPrice['amount']" :estimated="$startPrice['estimated']" :votes="$startPrice['votes']" />
    @endif
    @if ($avg === null && ! $status && ! $startPrice && ! $place->wifi_speed)
        <span class="text-stone-400">Belum ada review</span>
    @endif
</div>
