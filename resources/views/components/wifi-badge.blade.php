@props(['speed', 'votes' => null])
@php
    $speed = $speed instanceof \App\Enums\WifiSpeed ? $speed : \App\Enums\WifiSpeed::tryFrom((string) $speed);
@endphp
@if ($speed)
    <span {{ $attributes->class(['inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-semibold ring-1 ring-inset', $speed->tone()]) }}
        title="Koneksi Wi-Fi {{ mb_strtolower($speed->label()) }}: {{ mb_strtolower($speed->hint()) }}{{ $votes ? ' (menurut '.$votes.' pengunjung)' : '' }}">
        <x-wifi-icon :bars="$speed->bars()" class="size-3.5" />
        Wi-Fi {{ mb_strtolower($speed->label()) }}
        @if ($votes)
            <span class="font-normal opacity-75">({{ $votes }})</span>
        @endif
    </span>
@endif
