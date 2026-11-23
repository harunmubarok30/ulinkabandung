@extends('layouts.admin')

@section('title', $category ? 'Ubah kategori' : 'Tambah kategori')

@section('admin')
    <div class="flex max-w-lg flex-col gap-5">
        <h1 class="text-2xl font-bold">{{ $category ? 'Ubah kategori' : 'Tambah kategori' }}</h1>

        <form method="POST" action="{{ $category ? route('admin.categories.update', $category) : route('admin.categories.store') }}"
            class="flex flex-col gap-4 rounded-2xl border border-line/40 bg-white p-5 text-sm">
            @csrf
            @if ($category) @method('PUT') @endif

            <label class="flex flex-col gap-1"><span class="font-medium">Kode</span>
                @if ($category)
                    <input type="text" value="{{ $category->code }}" disabled class="rounded-xl border border-line/40 bg-surface px-3 py-2 font-mono text-ink-muted">
                    <span class="text-xs text-ink-muted">Kode tidak dapat diubah.</span>
                @else
                    <input type="text" name="code" value="{{ old('code') }}" required maxlength="32" pattern="[a-z0-9_]+" class="rounded-xl border border-line/70 px-3 py-2 font-mono">
                    <span class="text-xs text-ink-muted">Huruf kecil, angka, dan garis bawah. Contoh: taman_bermain</span>
                @endif
            </label>
            <label class="flex flex-col gap-1"><span class="font-medium">Nama</span>
                <input type="text" name="name" value="{{ old('name', $category?->name) }}" required maxlength="64" class="rounded-xl border border-line/70 px-3 py-2"></label>

            <div class="flex gap-3">
                <button class="rounded-full bg-brand px-4 py-2 font-semibold text-white hover:bg-brand-strong">Simpan</button>
                <a href="{{ route('admin.categories.index') }}" class="rounded-xl px-4 py-2 hover:bg-surface-container">Batal</a>
            </div>
        </form>
    </div>
@endsection
