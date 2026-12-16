@extends('layouts.app')

@section('title', $place->name.' (sudah tutup)')

@section('backWidth', 'max-w-xl')

@section('content')
    <div class="mx-auto flex max-w-xl flex-col items-center gap-4 rounded-2xl border border-line/40 bg-white p-8 text-center">
        <p class="rounded-full bg-surface-container px-3 py-1 text-xs font-semibold uppercase tracking-wide text-ink-soft">Tempat sudah tutup</p>
        <h1 class="text-2xl font-bold">{{ $place->name }}</h1>
        <p class="text-sm text-ink-muted">{{ $place->category->name }} &middot; {{ $place->district->name }}</p>
        <p class="text-sm text-ink-soft">Tempat ini sudah tidak beroperasi, jadi tidak lagi muncul di hasil pencarian. Tautan lama tetap dipertahankan agar informasinya jelas.</p>
        <a href="{{ route('search', ['category' => $place->category->code]) }}" class="rounded-full bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-strong">Cari tempat lain</a>
    </div>
@endsection
