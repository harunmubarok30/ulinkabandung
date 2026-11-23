@extends('layouts.admin')

@section('title', $district ? 'Ubah kecamatan' : 'Tambah kecamatan')

@section('admin')
    <div class="flex max-w-2xl flex-col gap-5">
        <h1 class="text-2xl font-bold">{{ $district ? 'Ubah kecamatan' : 'Tambah kecamatan' }}</h1>

        <form method="POST" action="{{ $district ? route('admin.districts.update', $district) : route('admin.districts.store') }}"
            class="flex flex-col gap-4 rounded-xl border border-stone-200 bg-white p-5 text-sm">
            @csrf
            @if ($district) @method('PUT') @endif

            <div class="grid gap-4 sm:grid-cols-2">
                <label class="flex flex-col gap-1"><span class="font-medium">Nama</span>
                    <input type="text" name="name" value="{{ old('name', $district?->name) }}" required maxlength="64" class="rounded-lg border border-stone-300 px-3 py-2"></label>
                <label class="flex flex-col gap-1"><span class="font-medium">Kode BPS</span>
                    <input type="text" name="bps_code" value="{{ old('bps_code', $district?->bps_code) }}" required maxlength="10" class="rounded-lg border border-stone-300 px-3 py-2 font-mono"></label>
                <label class="flex flex-col gap-1"><span class="font-medium">Titik pusat: lintang</span>
                    <input type="number" step="any" name="lat" value="{{ old('lat', $center?->lat) }}" required class="rounded-lg border border-stone-300 px-3 py-2"></label>
                <label class="flex flex-col gap-1"><span class="font-medium">Titik pusat: bujur</span>
                    <input type="number" step="any" name="lng" value="{{ old('lng', $center?->lng) }}" required class="rounded-lg border border-stone-300 px-3 py-2"></label>
            </div>

            <label class="flex flex-col gap-1"><span class="font-medium">Batas wilayah (GeoJSON Polygon/MultiPolygon, urutan koordinat [bujur, lintang])</span>
                <textarea name="boundary" rows="8" @required(! $district) class="rounded-lg border border-stone-300 px-3 py-2 font-mono text-xs"
                    placeholder='{"type":"Polygon","coordinates":[[[107.60,-6.90],[107.62,-6.90],[107.62,-6.92],[107.60,-6.90]]]}'>{{ old('boundary') }}</textarea>
                @if ($district)
                    <span class="text-xs text-stone-500">Kosongkan untuk mempertahankan batas wilayah yang ada.</span>
                @endif
            </label>

            <div class="flex gap-3">
                <button class="rounded-lg bg-stone-900 px-4 py-2 font-semibold text-white hover:bg-stone-700">Simpan</button>
                <a href="{{ route('admin.districts.index') }}" class="rounded-lg px-4 py-2 hover:bg-stone-100">Batal</a>
            </div>
        </form>
    </div>
@endsection
