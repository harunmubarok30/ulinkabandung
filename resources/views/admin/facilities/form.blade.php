@extends('layouts.admin')

@section('title', $facility ? 'Ubah fasilitas' : 'Tambah fasilitas')

@section('admin')
    <div class="flex max-w-lg flex-col gap-5">
        <h1 class="text-2xl font-bold">{{ $facility ? 'Ubah fasilitas' : 'Tambah fasilitas' }}</h1>

        <form method="POST" action="{{ $facility ? route('admin.facilities.update', $facility) : route('admin.facilities.store') }}"
            class="flex flex-col gap-4 rounded-xl border border-stone-200 bg-white p-5 text-sm">
            @csrf
            @if ($facility) @method('PUT') @endif

            <label class="flex flex-col gap-1"><span class="font-medium">Kode</span>
                @if ($facility)
                    <input type="text" value="{{ $facility->code }}" disabled class="rounded-lg border border-stone-200 bg-stone-50 px-3 py-2 font-mono text-stone-500">
                    <span class="text-xs text-stone-500">Kode tidak dapat diubah.</span>
                @else
                    <input type="text" name="code" value="{{ old('code') }}" required maxlength="32" pattern="[a-z0-9_]+" class="rounded-lg border border-stone-300 px-3 py-2 font-mono">
                    <span class="text-xs text-stone-500">Huruf kecil, angka, dan garis bawah. Contoh: mushola</span>
                @endif
            </label>
            <label class="flex flex-col gap-1"><span class="font-medium">Nama</span>
                <input type="text" name="name" value="{{ old('name', $facility?->name) }}" required maxlength="64" class="rounded-lg border border-stone-300 px-3 py-2"></label>
            <label class="flex flex-col gap-1"><span class="font-medium">Kelompok</span>
                <select name="group" class="rounded-lg border border-stone-300 px-3 py-2">
                    @foreach ($groups as $g)
                        <option value="{{ $g->value }}" @selected(old('group', $facility?->group?->value) === $g->value)>{{ $g->value }}</option>
                    @endforeach
                </select></label>

            <div class="flex gap-3">
                <button class="rounded-lg bg-stone-900 px-4 py-2 font-semibold text-white hover:bg-stone-700">Simpan</button>
                <a href="{{ route('admin.facilities.index') }}" class="rounded-lg px-4 py-2 hover:bg-stone-100">Batal</a>
            </div>
        </form>
    </div>
@endsection
