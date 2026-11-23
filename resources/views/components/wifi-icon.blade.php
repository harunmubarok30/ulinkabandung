@props(['bars' => 3])
{{-- Ikon Wi-Fi bergaris: garis yang menyala = kekuatan koneksi (3 ngebut, 2 cukup, 1 lemot). --}}
<svg {{ $attributes->merge(['class' => 'size-4 shrink-0']) }} viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    <path d="M2 8.82a15 15 0 0 1 20 0" @if ($bars < 3) opacity="0.25" @endif />
    <path d="M5 12.86a10 10 0 0 1 14 0" @if ($bars < 2) opacity="0.25" @endif />
    <path d="M8.5 16.43a5 5 0 0 1 7 0" />
    <path d="M12 20h.01" stroke-width="3" />
</svg>
