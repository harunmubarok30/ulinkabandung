@php($thumb = $place->coverPhoto?->thumbUrl() ?? $place->category?->coverUrl())
@if ($thumb)
    <img src="{{ $thumb }}" alt="" loading="lazy" class="{{ $size }} shrink-0 rounded-lg object-cover">
@else
    <span class="flex {{ $size }} shrink-0 items-center justify-center rounded-lg bg-brand-soft text-lg" aria-hidden="true">📍</span>
@endif
