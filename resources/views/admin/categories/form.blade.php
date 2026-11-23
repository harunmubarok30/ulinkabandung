@extends('layouts.admin')

@section('title', $category ? 'Ubah kategori' : 'Tambah kategori')

@section('admin')
    <div class="flex max-w-lg flex-col gap-5">
        <h1 class="text-2xl font-bold">{{ $category ? 'Ubah kategori' : 'Tambah kategori' }}</h1>

        <form method="POST" action="{{ $category ? route('admin.categories.update', $category) : route('admin.categories.store') }}"
            class="flex flex-col gap-4 rounded-xl border border-stone-200 bg-white p-5 text-sm">
            @csrf
            @if ($category) @method('PUT') @endif

            <label class="flex flex-col gap-1"><span class="font-medium">Kode</span>
                @if ($category)
                    <input type="text" value="{{ $category->code }}" disabled class="rounded-lg border border-stone-200 bg-stone-50 px-3 py-2 font-mono text-stone-500">
                    <span class="text-xs text-stone-500">Kode tidak dapat diubah.</span>
                @else
                    <input type="text" name="code" value="{{ old('code') }}" required maxlength="32" pattern="[a-z0-9_]+" class="rounded-lg border border-stone-300 px-3 py-2 font-mono">
                    <span class="text-xs text-stone-500">Huruf kecil, angka, dan garis bawah. Contoh: taman_bermain</span>
                @endif
            </label>
            <label class="flex flex-col gap-1"><span class="font-medium">Nama</span>
                <input type="text" name="name" value="{{ old('name', $category?->name) }}" required maxlength="64" class="rounded-lg border border-stone-300 px-3 py-2"></label>

            <div class="flex gap-3">
                <button class="rounded-lg bg-stone-900 px-4 py-2 font-semibold text-white hover:bg-stone-700">Simpan</button>
                <a href="{{ route('admin.categories.index') }}" class="rounded-lg px-4 py-2 hover:bg-stone-100">Batal</a>
            </div>
        </form>
    </div>
@endsection
