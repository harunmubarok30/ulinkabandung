@props(['place'])
@php
    $status = $place->openStatus();
    $avg = $place->averageRating();
    $startPrice = $place->startingPrice();
    $official = $place->relationLoaded('coverPhoto') ? $place->coverPhoto : null;
@endphp
<a href="{{ route('places.show', $place) }}"
    class="group flex flex-col gap-2 rounded-2xl border border-line/40 bg-white p-4 shadow-2xs transition-all hover:border-brand-container/50 hover:shadow-md">
    @if ($official)
        <img src="{{ $official->thumbUrl() }}" alt="" loading="lazy" class="-mx-4 -mt-4 mb-1 h-32 w-[calc(100%+2rem)] max-w-none rounded-t-2xl object-cover">
    @endif
    <div class="flex items-start justify-between gap-3">
        <h3 class="text-sm font-bold leading-snug transition-colors group-hover:text-brand">{{ $place->name }}</h3>
        @if ($avg !== null)
            <span class="shrink-0 rounded-full bg-brand-soft/70 px-2 py-0.5 text-xs font-semibold text-amber-800" title="{{ $place->review_count }} review">
                ★ {{ number_format($avg, 1, ',', '.') }} <span class="font-normal text-brand-container">({{ $place->review_count }})</span>
            </span>
        @endif
    </div>

    <p class="text-xs text-ink-muted">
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

    <div class="mt-auto flex flex-wrap items-center gap-x-3 gap-y-1 border-t border-line/30 pt-2 text-xs">
        @if ($status)
            <span class="font-medium {{ $status['open'] ? 'text-open' : 'text-ink-muted' }}">
                {{ $status['open'] ? '● ' : '○ ' }}{{ $status['label'] }}
            </span>
        @endif
        @if ($avg === null)
            <span class="text-ink-muted">Belum ada review</span>
        @endif
    </div>
</a>
