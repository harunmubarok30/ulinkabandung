@props(['user', 'size' => 'size-10', 'text' => 'text-sm', 'ring' => false])
@php
    $anonymized = $user === null || $user->isAnonymized();
    $displayName = $anonymized ? 'Pengguna terhapus' : $user->name;
    $words = preg_split('/\s+/u', trim($displayName)) ?: ['?'];
    $initials = mb_strtoupper(mb_substr($words[0] ?? '?', 0, 1).(count($words) > 1 ? mb_substr(end($words), 0, 1) : ''));
    // Warna latar inisial tetap per pengguna (bukan acak per muat halaman).
    $tones = ['#b45309', '#047857', '#7c3aed', '#be123c', '#0369a1', '#a16207', '#4d7c0f', '#9d174d'];
    $tone = $anonymized ? '#a8a29e' : $tones[$user->id % count($tones)];
@endphp
{{-- Foto profil Google bila ada; selain itu inisial nama berwarna. ring = bingkai gradien (penulis Warta Resmi). --}}
<span {{ $attributes->class(['inline-flex shrink-0 rounded-full', $size, 'bg-gradient-to-tr from-amber-500 to-brand p-0.5' => $ring]) }}>
    @if (! $anonymized && $user->avatar_url)
        <img src="{{ $user->avatar_url }}" alt="" referrerpolicy="no-referrer" loading="lazy" class="size-full rounded-full object-cover {{ $ring ? 'ring-2 ring-white' : '' }}">
    @else
        <span class="flex size-full items-center justify-center rounded-full font-bold text-white {{ $text }} {{ $ring ? 'ring-2 ring-white' : '' }}" style="background-color: {{ $tone }};" aria-hidden="true">{{ $initials }}</span>
    @endif
</span>
