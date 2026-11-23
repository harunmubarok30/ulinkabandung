@extends('layouts.app')

@section('title', 'Beranda')

@section('content')
    <div class="flex flex-col gap-8">
        {{-- Hero: judul + pencarian --}}
        <section class="relative overflow-hidden rounded-3xl bg-gradient-to-br from-amber-100 via-amber-50 to-white px-5 py-7 ring-1 ring-amber-200/60 sm:px-8 sm:py-9">
            <div class="pointer-events-none absolute -right-12 -top-16 size-56 rounded-full bg-amber-300/30 blur-3xl" aria-hidden="true"></div>
            <div class="relative">
                <h1 class="max-w-2xl text-3xl font-bold leading-tight tracking-tight sm:text-4xl">
                    Mau ulin ke mana di Bandung hari ini?
                </h1>
                <p class="mt-2 max-w-2xl text-stone-600">
                    Cari kafe, kuliner, dan tempat wisata. Lihat harga, jam buka, dan review dari pengunjung sebelum berangkat.
                </p>
                <div class="mt-5 max-w-3xl">
                    @include('places.partials.home-search')
                    <a href="{{ route('nearby') }}" class="mt-4 inline-flex min-h-11 items-center gap-2 rounded-full bg-white/80 px-4 text-sm font-semibold text-amber-800 ring-1 ring-amber-300 hover:bg-white">
                        <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="3"/><circle cx="12" cy="12" r="8"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3"/></svg>
                        Tempat terdekat dari saya
                    </a>
                </div>
            </div>
        </section>

        {{-- Satu kolom di semua ukuran layar; peta berada di tengah halaman selebar kontainer, bukan di sisi. --}}
        <div class="flex flex-col gap-8 lg:gap-10">
            {{-- Populer: baris geser --}}
            <section class="min-w-0" x-data aria-labelledby="judul-populer">
                <div class="mb-3 flex items-end justify-between gap-3">
                    <div>
                        <h2 id="judul-populer" class="text-lg font-semibold">Populer di Bandung</h2>
                        <p class="text-sm text-stone-500">Review terbanyak dan data paling lengkap lebih dulu; geser untuk melihat yang lain.</p>
                    </div>
                    <div class="hidden gap-2 sm:flex">
                        <button type="button" @click="$refs.row.scrollBy({ left: -$refs.row.clientWidth * 0.8, behavior: 'smooth' })" aria-label="Geser ke kiri"
                            class="inline-flex size-10 items-center justify-center rounded-full border border-stone-300 bg-white hover:bg-stone-50">&larr;</button>
                        <button type="button" @click="$refs.row.scrollBy({ left: $refs.row.clientWidth * 0.8, behavior: 'smooth' })" aria-label="Geser ke kanan"
                            class="inline-flex size-10 items-center justify-center rounded-full border border-stone-300 bg-white hover:bg-stone-50">&rarr;</button>
                    </div>
                </div>
                @if ($popular->isEmpty())
                    <p class="rounded-xl border border-dashed border-stone-300 bg-white p-8 text-center text-sm text-stone-500">
                        Belum ada tempat. <a href="{{ route('submissions.create') }}" class="text-amber-700 underline">Usulkan tempat pertama</a>.
                    </p>
                @else
                    <div x-ref="row" class="-mx-4 flex scroll-pl-4 snap-x snap-mandatory gap-3 overflow-x-auto no-scrollbar px-4 pb-3 sm:mx-0 sm:scroll-pl-0 sm:px-0">
                        @foreach ($popular as $place)
                            <x-place-tile :place="$place" :color="$categoryColors[$place->category_id] ?? '#57534e'" />
                        @endforeach
                    </div>
                @endif
            </section>

            {{-- Jelajah cepat: kategori dan kecamatan --}}
            <section class="min-w-0" aria-labelledby="judul-jelajah">
                <h2 id="judul-jelajah" class="mb-3 text-lg font-semibold">Jelajah cepat</h2>
                <div class="flex flex-wrap gap-2">
                    @foreach ($categories as $category)
                        <a href="{{ route('search', ['category' => $category->code]) }}"
                            class="inline-flex min-h-11 shrink-0 items-center gap-2 rounded-full border border-stone-200 bg-white px-4 text-sm font-semibold hover:border-amber-400 hover:text-amber-700">
                            <span class="size-2.5 rounded-full" style="background-color: {{ $categoryColors[$category->id] ?? '#57534e' }};" aria-hidden="true"></span>{{ $category->name }}
                        </a>
                    @endforeach
                </div>
                @if ($areas->isNotEmpty())
                    <p class="mb-2 mt-4 text-sm font-medium text-stone-500">Per kecamatan</p>
                    {{-- HP: hanya 6 kecamatan teramai agar ringkas; sisanya lewat pilihan di bawah. Layar lebar: semua chip. --}}
                    <div class="flex flex-wrap gap-2">
                        @foreach ($areas as $area)
                            <a href="{{ route('search', ['district' => $area->id]) }}"
                                class="{{ $loop->index >= 6 ? 'hidden sm:inline-flex' : 'inline-flex' }} min-h-11 shrink-0 items-center gap-2 rounded-full border border-stone-200 bg-stone-100/70 px-4 text-sm hover:border-amber-400 hover:bg-white hover:text-amber-700">
                                {{ $area->name }} <span class="text-xs text-stone-400">{{ number_format($area->places_count, 0, ',', '.') }}</span>
                            </a>
                        @endforeach
                    </div>

                    {{-- Semua kecamatan dalam satu pilihan (khusus HP). Memilih langsung membuka hasil; tanpa JavaScript, tekan "Lihat". --}}
                    <form method="GET" action="{{ route('search') }}" x-data class="mt-3 flex gap-2 sm:hidden">
                        <label class="relative min-w-0 grow">
                            <span class="sr-only">Pilih kecamatan</span>
                            <svg class="pointer-events-none absolute left-3.5 top-1/2 size-5 -translate-y-1/2 text-stone-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 21s-7-6.2-7-11a7 7 0 1 1 14 0c0 4.8-7 11-7 11Z"/><circle cx="12" cy="10" r="2.5"/></svg>
                            <select name="district" required @change="if ($el.value) { $el.form.requestSubmit() }"
                                class="min-h-12 w-full appearance-none rounded-xl border border-stone-300 bg-white py-3 pl-11 pr-10 text-base">
                                <option value="">Semua kecamatan ({{ $districts->count() }})…</option>
                                @foreach ($districts as $district)
                                    <option value="{{ $district->id }}">{{ $district->name }}</option>
                                @endforeach
                            </select>
                            <svg class="pointer-events-none absolute right-3.5 top-1/2 size-5 -translate-y-1/2 text-stone-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                        </label>
                        <noscript><button type="submit" class="min-h-12 rounded-xl bg-stone-900 px-4 text-sm font-semibold text-white">Lihat</button></noscript>
                    </form>
                @endif
            </section>

            {{-- Peta sebaran: di tengah halaman, judul dan penyaring kategori sejajar tengah di atas peta --}}
            <section id="peta" aria-labelledby="peta-sebaran" class="min-w-0 scroll-mt-20">
                <div class="mx-auto mb-4 max-w-2xl text-center">
                    <h2 id="peta-sebaran" class="text-xl font-semibold sm:text-2xl">Peta sebaran tempat</h2>
                    <p class="mt-1 text-sm text-stone-500">Pilih kategori untuk menyaring. Ketuk angka untuk memperbesar peta, atau ketuk pin untuk melihat detail tempat.</p>
                </div>
                <div id="home-map-legend" role="group" aria-label="Saring peta menurut kategori" class="mx-auto mb-4 flex min-h-11 flex-wrap justify-center gap-2"></div>
                {{-- isolate: lapisan di dalam peta (z-index 500) tidak boleh menimpa header atau navigasi bawah --}}
                <div class="relative isolate">
                    <div id="home-map" role="region" aria-label="Peta sebaran tempat di Bandung"
                        data-url="{{ route('map.points') }}" data-place-url="{{ route('places.show', ['place' => '__slug__']) }}"
                        data-detail-url="{{ route('map.place', ['place' => '__slug__']) }}"
                        class="z-0 h-[26rem] w-full overflow-hidden rounded-2xl border border-stone-200 bg-stone-100 shadow-sm sm:h-[30rem] lg:h-[34rem]"></div>
                    <div id="home-map-count" role="status"
                        class="pointer-events-none absolute right-3 top-3 z-[500] rounded-lg bg-white/95 px-3 py-1.5 text-xs font-medium text-stone-700 shadow">
                        Memuat peta…
                    </div>
                </div>
                <p class="mt-3 text-center"><a href="{{ route('search', ['view' => 'map']) }}" class="inline-block py-2 text-sm text-amber-700 hover:underline">Lihat peta hasil pencarian &rarr;</a></p>
            </section>

            {{-- Rekomendasi: kartu horizontal --}}
            <section class="min-w-0" aria-labelledby="judul-rekomendasi">
                <div class="mb-3 flex items-end justify-between gap-3">
                    <h2 id="judul-rekomendasi" class="text-lg font-semibold">Rekomendasi untukmu</h2>
                    <a href="{{ route('search') }}" class="inline-block py-2 text-sm text-amber-700 hover:underline">Lihat semua</a>
                </div>
                @if ($recommended->isEmpty())
                    <p class="rounded-xl border border-dashed border-stone-300 bg-white p-6 text-center text-sm text-stone-500">Rekomendasi akan muncul setelah ada lebih banyak tempat.</p>
                @else
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        @foreach ($recommended as $place)
                            <x-place-row :place="$place" :color="$categoryColors[$place->category_id] ?? '#57534e'" />
                        @endforeach
                    </div>
                    <a href="{{ route('search') }}" class="mt-4 flex min-h-12 items-center justify-center rounded-xl border border-stone-300 bg-white text-sm font-semibold hover:bg-stone-50">
                        Lihat semua tempat
                    </a>
                @endif
            </section>
        </div>

        <section class="flex flex-col items-start justify-between gap-3 rounded-2xl border border-stone-200 bg-white p-5 sm:flex-row sm:items-center">
            <div>
                <h2 class="font-semibold">Tempat favoritmu belum ada di sini?</h2>
                <p class="text-sm text-stone-500">Usulkan lengkap dengan titik lokasinya; setelah ditinjau Admin, tempat itu bisa dicari dan di-review semua orang.</p>
            </div>
            <a href="{{ route('submissions.create') }}" class="shrink-0 rounded-lg bg-stone-900 px-4 py-2.5 text-sm font-semibold text-white hover:bg-stone-700">Usulkan tempat</a>
        </section>
    </div>
@endsection
