@props(['place'])
@php
    $amenities = $place->amenities();
    $wifiLabel = $place->wifi_speed ? 'Wi-Fi '.mb_strtolower($place->wifi_speed->label()) : 'Wi-Fi';
    $items = [
        ['wifi', $wifiLabel, 'Wi-Fi'],
        ['colokan', 'Stopkontak', 'Stopkontak'],
        ['parkir', 'Parkir', 'Parkir'],
    ];
@endphp
{{-- Info singkat Wi-Fi, stopkontak, dan parkir di kartu hasil: hijau = ada, coret = tidak ada, abu-abu "?" = belum ada info. --}}
<ul {{ $attributes->class(['flex flex-wrap items-center gap-1.5']) }} aria-label="Fasilitas">
    @foreach ($items as [$key, $label, $name])
        @php($state = $amenities[$key])
        <li title="{{ match ($state) { true => $name.' tersedia', false => 'Tidak ada '.mb_strtolower($name), default => $name.': belum ada info. Bantu lengkapi lewat review.' } }}"
            class="inline-flex h-6 items-center gap-1 whitespace-nowrap rounded-md px-1.5 text-[11px] font-semibold {{ match ($state) { true => 'bg-open-soft text-open', false => 'bg-surface-low text-ink-muted line-through', default => 'border border-dashed border-line/80 text-ink-muted' } }}">
            @switch($key)
                @case('wifi')
                    <svg class="size-3.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M2 8.8a15 15 0 0 1 20 0M5 12.5a10 10 0 0 1 14 0M8.5 16.1a5 5 0 0 1 7 0"/><circle cx="12" cy="19.5" r="1" fill="currentColor"/></svg>
                    @break
                @case('colokan')
                    <svg class="size-3.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 2v5M15 2v5M6 7h12v4a6 6 0 0 1-12 0V7ZM12 17v5"/></svg>
                    @break
                @default
                    <svg class="size-3.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="4"/><path d="M10 17V7h3a3 3 0 0 1 0 6h-3"/></svg>
            @endswitch
            <span>{{ $label }}</span>
            <span class="sr-only">: {{ match ($state) { true => 'ada', false => 'tidak ada', default => 'belum ada info' } }}</span>
            @if ($state === null)<span aria-hidden="true">?</span>@endif
        </li>
    @endforeach
</ul>
