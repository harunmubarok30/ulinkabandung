@extends('layouts.app')

@section('title', 'Tersimpan & koleksi')

@section('content')
    @php
        $tabs = ['semua' => ['Semua tempat', $places->total()], 'koleksi' => ['Koleksi saya', $collections->count()]];
    @endphp
    <div class="flex flex-col gap-5">
        <div>
            <h1 class="flex items-center gap-2 text-2xl font-extrabold md:text-3xl">
                <svg class="size-7 text-brand" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M6 3h12a1 1 0 0 1 1 1v17l-7-4-7 4V4a1 1 0 0 1 1-1Z"/></svg>
                Tersimpan &amp; koleksi
            </h1>
            <p class="mt-1 text-sm text-ink-soft">Koleksi tempat favorit dan rencana jalan-jalan di Bandung.</p>
        </div>

        <nav class="grid grid-cols-2 gap-1 rounded-2xl bg-surface-container p-1" aria-label="Tab tersimpan">
            @foreach ($tabs as $key => [$label, $count])
                <a href="{{ route('favorites.index', ['tab' => $key]) }}" @if ($tab === $key) aria-current="page" @endif
                    class="flex items-center justify-center gap-2 rounded-xl px-3 py-2.5 text-sm font-semibold transition-colors {{ $tab === $key ? 'bg-white text-brand shadow-sm' : 'text-ink-soft hover:text-ink' }}">
                    {{ $label }}
                    <span class="rounded-full bg-brand-soft px-2 py-0.5 text-[11px] font-bold text-brand-container">{{ $count }}</span>
                </a>
            @endforeach
        </nav>

        @if ($tab === 'koleksi')
            <form method="POST" action="{{ route('collections.store') }}" class="flex flex-col gap-2 rounded-2xl bg-white p-4 shadow-sm sm:flex-row sm:items-start">
                @csrf
                <div class="flex-1">
                    <label for="nama-koleksi" class="sr-only">Nama koleksi baru</label>
                    <input id="nama-koleksi" name="name" value="{{ old('name') }}" maxlength="60" required placeholder="Nama koleksi, mis. Kopi nugas"
                        class="w-full rounded-xl border border-line/70 px-3 py-2.5 text-sm">
                    @error('name')<p class="mt-1 text-xs text-red-700" role="alert">{{ $message }}</p>@enderror
                </div>
                <button class="rounded-xl bg-brand px-5 py-2.5 text-sm font-bold text-white hover:bg-brand-strong">+ Buat koleksi</button>
            </form>

            @if ($collections->isEmpty())
                @include('places.partials.saved-empty', ['judul' => 'Belum ada koleksi', 'isi' => 'Kelompokkan tempat favorit menjadi koleksi, misalnya "Kopi untuk nugas" atau "Liburan akhir pekan". Buat koleksi pertama Anda lewat kolom di atas.', 'ikon' => 'koleksi'])
            @else
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-4">
                    @foreach ($collections as $c)
                        <a href="{{ route('collections.show', $c) }}" class="group flex items-center gap-3 rounded-2xl border border-line/40 bg-white p-4 shadow-2xs transition-all hover:border-brand-container/50 hover:shadow-md">
                            <span class="flex size-12 shrink-0 items-center justify-center rounded-xl bg-brand-soft text-brand" aria-hidden="true">
                                <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7Z"/></svg>
                            </span>
                            <span class="min-w-0">
                                <span class="block truncate font-bold group-hover:text-brand">{{ $c->name }}</span>
                                <span class="text-xs text-ink-muted">{{ $c->places_count }} tempat</span>
                            </span>
                        </a>
                    @endforeach
                </div>
            @endif
        @elseif ($places->isEmpty())
            @include('places.partials.saved-empty', ['judul' => 'Belum ada tempat tersimpan', 'isi' => 'Belum ada tempat ngopi, kuliner, atau wisata Bandung yang Anda simpan. Tandai tempat favorit saat menjelajah supaya mudah dikunjungi nanti.', 'ikon' => 'simpan'])
        @else
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-4">
                @foreach ($places as $place)
                    <div class="flex flex-col gap-2">
                        <x-place-card :place="$place" />
                        @if ($collections->isNotEmpty())
                            <details class="rounded-xl border border-line/40 bg-white text-sm">
                                <summary class="cursor-pointer select-none px-3 py-2 font-semibold text-brand">Simpan ke koleksi</summary>
                                <div class="flex flex-col gap-1 border-t border-line/30 p-2">
                                    @foreach ($collections as $c)
                                        <form method="POST" action="{{ route('collections.places.add', [$c, $place]) }}">
                                            @csrf
                                            <button class="w-full rounded-lg px-3 py-2 text-left hover:bg-brand-soft/60">{{ $c->name }}</button>
                                        </form>
                                    @endforeach
                                </div>
                            </details>
                        @endif
                    </div>
                @endforeach
            </div>
            {{ $places->links() }}
            @if ($collections->isEmpty())
                <p class="text-center text-xs text-ink-muted">Ingin mengelompokkan tempat? <a class="text-brand underline" href="{{ route('favorites.index', ['tab' => 'koleksi']) }}">Buat koleksi</a>.</p>
            @endif
        @endif

        <aside class="flex items-start gap-3 rounded-2xl bg-open-soft/70 p-4 text-sm">
            <span aria-hidden="true">💡</span>
            <div>
                <p class="font-bold text-open">Tips menjelajah</p>
                <p class="mt-0.5 text-ink-soft">Ketuk tombol "Simpan favorit" di halaman tempat untuk menambahkannya ke sini, lalu kelompokkan ke dalam koleksi.</p>
            </div>
        </aside>
    </div>
@endsection
