@extends('layouts.app')

@section('title', $place->name.' (sudah tutup)')

@section('content')
    <div class="mx-auto flex max-w-xl flex-col items-center gap-4 rounded-xl border border-stone-200 bg-white p-8 text-center">
        <p class="rounded-full bg-stone-100 px-3 py-1 text-xs font-semibold uppercase tracking-wide text-stone-600">Tempat sudah tutup</p>
        <h1 class="text-2xl font-bold">{{ $place->name }}</h1>
        <p class="text-sm text-stone-500">{{ $place->category->name }} &middot; {{ $place->district->name }}</p>
        <p class="text-sm text-stone-600">Tempat ini sudah tidak beroperasi, jadi tidak lagi muncul di hasil pencarian. Tautan lama tetap dipertahankan agar informasinya jelas.</p>
        <a href="{{ route('search', ['category' => $place->category->code]) }}" class="rounded-lg bg-stone-900 px-4 py-2 text-sm font-semibold text-white hover:bg-stone-700">Cari tempat lain</a>
    </div>
@endsection
