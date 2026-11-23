@extends('layouts.app')

@section('title', $collection->name)

@section('content')
    <div class="mx-auto flex max-w-5xl flex-col gap-5">
        <div>
            <a href="{{ route('favorites.index', ['tab' => 'koleksi']) }}" class="text-sm font-semibold text-brand hover:underline">&larr; Semua koleksi</a>
            <h1 class="mt-2 text-2xl font-extrabold md:text-3xl">{{ $collection->name }}</h1>
            <p class="mt-1 text-sm text-ink-soft">{{ $places->total() }} tempat</p>
        </div>

        <div class="grid gap-3 rounded-2xl bg-white p-4 shadow-sm md:grid-cols-[1fr_auto] md:items-start">
            <form method="POST" action="{{ route('collections.update', $collection) }}" class="flex flex-col gap-2 sm:flex-row sm:items-start">
                @csrf @method('PUT')
                <div class="flex-1">
                    <label for="ganti-nama" class="sr-only">Nama koleksi</label>
                    <input id="ganti-nama" name="name" value="{{ old('name', $collection->name) }}" maxlength="60" required class="w-full rounded-xl border border-line/70 px-3 py-2 text-sm">
                    @error('name')<p class="mt-1 text-xs text-red-700" role="alert">{{ $message }}</p>@enderror
                </div>
                <button class="rounded-xl border border-line/70 px-4 py-2 text-sm font-semibold hover:bg-surface-low">Ganti nama</button>
            </form>
            <form method="POST" action="{{ route('collections.destroy', $collection) }}" onsubmit="return confirm('Hapus koleksi ini? Tempat di dalamnya tetap ada.')">
                @csrf @method('DELETE')
                <button class="rounded-xl border border-red-200 px-4 py-2 text-sm font-semibold text-red-700 hover:bg-red-50">Hapus koleksi</button>
            </form>
        </div>

        @if ($places->isEmpty())
            <p class="rounded-2xl border border-dashed border-line/70 bg-white p-8 text-center text-sm text-ink-muted">
                Koleksi ini masih kosong. Buka <a href="{{ route('favorites.index') }}" class="text-brand underline">tempat tersimpan</a> lalu pilih &ldquo;Simpan ke koleksi&rdquo;.
            </p>
        @else
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($places as $place)
                    <div class="flex flex-col gap-2">
                        <x-place-card :place="$place" />
                        <form method="POST" action="{{ route('collections.places.remove', [$collection, $place]) }}">
                            @csrf @method('DELETE')
                            <button class="w-full rounded-xl border border-line/40 bg-white px-3 py-2 text-sm font-semibold text-ink-soft hover:bg-surface-low">Keluarkan dari koleksi</button>
                        </form>
                    </div>
                @endforeach
            </div>
            {{ $places->links() }}
        @endif
    </div>
@endsection
