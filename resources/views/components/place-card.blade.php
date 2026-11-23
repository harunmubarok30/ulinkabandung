@props(['place'])
@php
    $status = $place->openStatus();
    $avg = $place->averageRating();
    $startPrice = $place->startingPrice();
@endphp
<a href="{{ route('places.show', $place) }}"
    class="group flex flex-col gap-2 rounded-xl border border-stone-200 bg-white p-4 transition hover:border-amber-400 hover:shadow-sm">
    <div class="flex items-start justify-between gap-3">
        <h3 class="font-semibold leading-snug group-hover:text-amber-700">{{ $place->name }}</h3>
        @if ($avg !== null)
            <span class="shrink-0 rounded-full bg-amber-50 px-2 py-0.5 text-xs font-semibold text-amber-700" title="{{ $place->review_count }} review">
                ★ {{ number_format($avg, 1, ',', '.') }} <span class="font-normal text-amber-600">({{ $place->review_count }})</span>
            </span>
        @endif
    </div>

    <p class="text-xs text-stone-500">
        {{ $place->category->name ?? '' }} &middot; {{ $place->district->name ?? '' }}
        @if (isset($place->distance_m))
            &middot; {{ $place->distance_m < 1000 ? round($place->distance_m).' m' : number_format($place->distance_m / 1000, 1, ',', '.').' km' }}
        @endif
    </p>

    @if ($place->wifi_speed || $startPrice)
        <div class="flex flex-wrap items-center gap-1.5">
            <x-wifi-badge :speed="$place->wifi_speed" />
            @if ($startPrice)
                <x-price-badge :amount="$startPrice['amount']" :estimated="$startPrice['estimated']" :votes="$startPrice['votes']" />
            @endif
        </div>
    @endif

    <div class="mt-auto flex flex-wrap items-center gap-x-3 gap-y-1 pt-1 text-xs">
        @if ($status)
            <span class="font-medium {{ $status['open'] ? 'text-emerald-700' : 'text-stone-500' }}">
                {{ $status['open'] ? '● ' : '○ ' }}{{ $status['label'] }}
            </span>
        @endif
        @if ($avg === null)
            <span class="text-stone-400">Belum ada review</span>
        @endif
    </div>
</a>
