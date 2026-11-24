@props(['place', 'showRating' => true, 'showWifi' => true])
@php
    $status = $place->openStatus();
    $avg = $place->averageRating();
    $startPrice = $place->startingPrice();
@endphp
{{-- Baris info ringkas kartu tempat: rating, status buka, Wi-Fi, dan harga mulai dari. Dipakai kartu geser dan kartu daftar di beranda. --}}
<div {{ $attributes->class(['flex flex-wrap items-center gap-x-3 gap-y-1 text-xs']) }}>
    @if ($avg !== null && $showRating)
        <span class="rounded-full bg-brand-soft/70 px-2 py-0.5 font-semibold text-amber-800" title="{{ $place->review_count }} review">
            ★ {{ number_format($avg, 1, ',', '.') }} <span class="font-normal text-brand-container">({{ $place->review_count }})</span>
        </span>
    @endif
    @if ($status)
        <span class="font-medium {{ $status['open'] ? 'text-open' : 'text-ink-muted' }}">
            {{ $status['open'] ? '● ' : '○ ' }}{{ $status['label'] }}
        </span>
    @endif
    @if ($showWifi)
        <x-wifi-badge :speed="$place->wifi_speed" />
    @endif
    @if ($startPrice)
        <x-price-badge :amount="$startPrice['amount']" :estimated="$startPrice['estimated']" :votes="$startPrice['votes']" />
    @endif
    @if (($avg === null || ! $showRating) && ! $status && ! $startPrice && ! ($showWifi && $place->wifi_speed))
        <span class="text-ink-muted">Belum ada review</span>
    @endif
</div>
