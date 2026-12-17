@extends('layouts.app')

@section('title', 'Beranda')

@section('content')
    @include('layouts.partials.splash')

    <div class="flex flex-col gap-4 sm:gap-6">
        {{-- Banner singkat: menjelaskan aplikasi ini kepada pengunjung baru. --}}
        <aside class="flex items-center gap-3 rounded-2xl border border-amber-200/70 bg-amber-50 px-4 py-3" aria-label="Tentang UlinKaBandung">
            <img src="{{ asset('images/logo.svg') }}" alt="" width="40" height="40" class="size-10 shrink-0 max-sm:hidden">
            <div class="flex min-w-0 flex-1 flex-col gap-1.5 lg:flex-row lg:items-center lg:justify-between lg:gap-4">
                <div class="min-w-0">
                    <p class="font-heading text-base font-bold leading-snug">Cari dan ulas tempat di Bandung</p>
                    <p class="text-xs leading-relaxed text-ink-soft sm:text-sm">Baca pengalaman pengunjung, lalu bagikan ulasanmu.</p>
                </div>
                <ul class="no-scrollbar flex gap-1.5 overflow-x-auto" aria-label="Kategori yang bisa diulas">
                    @foreach ($categories as $bannerCategory)
                        <li class="shrink-0">
                            <a href="{{ route('search', ['category' => $bannerCategory->code]) }}" class="inline-flex min-h-9 items-center rounded-full border border-amber-200 bg-white px-3 text-xs font-semibold text-brand hover:border-brand-container">{{ $bannerCategory->name }}</a>
                        </li>
                    @endforeach
                </ul>
            </div>
        </aside>

        {{-- Hero: judul + pencarian --}}
        <section class="relative overflow-hidden rounded-3xl border border-line/40 bg-gradient-to-br from-amber-50/90 via-surface to-orange-50/60 p-4 shadow-sm sm:p-6 md:p-10">
            <div class="pointer-events-none absolute -right-12 -top-16 size-56 rounded-full bg-amber-300/20 blur-3xl" aria-hidden="true"></div>
            <div class="relative grid gap-8 lg:grid-cols-[minmax(0,1fr)_minmax(0,26rem)] lg:items-center xl:grid-cols-[minmax(0,1fr)_minmax(0,32rem)]">
                <div class="min-w-0">
                <h1 class="max-w-2xl text-2xl font-extrabold leading-tight tracking-tight md:text-4xl">
                    Mau jalan-jalan ke mana di Bandung hari ini?
                </h1>
                <p class="mt-2.5 max-w-2xl text-sm leading-relaxed text-ink-soft md:text-base">
                    Cari kafe, kuliner, dan tempat wisata. Lihat harga, jam buka, dan review dari pengunjung sebelum berangkat.
                </p>
                <div class="mt-5 max-w-3xl">
                    @include('places.partials.home-search')
                    <div class="mt-4 flex flex-wrap gap-2">
                        <a href="{{ route('nearby') }}" class="inline-flex min-h-11 items-center gap-2 rounded-xl border border-amber-200 bg-white px-3.5 text-xs font-semibold text-brand shadow-xs transition-colors hover:border-amber-300 hover:bg-amber-50/40">
                        <svg class="size-4 text-brand-container" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="3"/><circle cx="12" cy="12" r="8"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3"/></svg>
                        Tempat terdekat dari saya
                    </a>
                    <button type="button" x-data @click="$dispatch('open-preferences')" class="inline-flex min-h-11 items-center gap-2 rounded-xl bg-brand px-3.5 text-xs font-bold text-white shadow-xs transition-colors hover:bg-brand-strong">
                        <span aria-hidden="true">✦</span> Bantu pilihkan tempat
                    </button>
                    </div>
                    <p class="mt-3 text-xs text-ink-soft">Baru di UlinKaBandung? <a href="{{ route('help') }}" class="inline-flex min-h-9 items-center font-semibold text-brand underline-offset-2 hover:underline">Lihat panduan &amp; FAQ</a></p>
                </div>
                </div>

                {{-- Layar lebar: kolase kategori mengisi sisi kanan hero sekaligus jadi jalan pintas ke hasil per kategori. --}}
                <nav class="hidden grid-cols-2 gap-3 lg:grid" aria-label="Jelajah per kategori">
                    @foreach ($categories->take(4) as $heroCategory)
                        <a href="{{ route('search', ['category' => $heroCategory->code]) }}" class="group relative block aspect-[4/3] overflow-hidden rounded-2xl bg-surface-container shadow-sm ring-1 ring-line/30">
                            @if ($heroCategory->coverUrl())
                                <img src="{{ $heroCategory->coverUrl() }}" alt="" loading="lazy" class="absolute inset-0 size-full object-cover transition-transform duration-500 group-hover:scale-105">
                            @endif
                            <span class="absolute inset-0 bg-gradient-to-t from-black/70 via-black/10 to-transparent" aria-hidden="true"></span>
                            <span class="absolute inset-x-3 bottom-3 flex items-end justify-between gap-2 text-white">
                                <span class="font-heading text-base font-bold leading-tight">{{ $heroCategory->name }}</span>
                                <span class="shrink-0 rounded-full bg-white/90 px-2 py-0.5 text-[11px] font-bold text-ink">{{ number_format($categoryCounts[$heroCategory->id] ?? 0, 0, ',', '.') }}</span>
                            </span>
                        </a>
                    @endforeach
                </nav>
            </div>
        </section>

        {{-- Satu kolom di semua ukuran layar; peta berada di tengah halaman selebar kontainer, bukan di sisi. --}}
        <div class="flex flex-col gap-8 lg:gap-10">
            {{-- Populer: baris geser --}}
            <section class="min-w-0" aria-labelledby="judul-populer"
                x-data="{ atStart: true, atEnd: false,
                    sync() { const r = this.$refs.row; if (!r) { return; } this.atStart = r.scrollLeft <= 4; this.atEnd = r.scrollLeft + r.clientWidth >= r.scrollWidth - 4; },
                    geser(arah) { this.$refs.row.scrollBy({ left: arah * this.$refs.row.clientWidth * 0.8, behavior: 'smooth' }); } }"
                x-init="$nextTick(() => sync())" @resize.window.debounce.150ms="sync()">
                <div class="mb-3 flex items-end justify-between gap-3">
                    <div>
                        <h2 id="judul-populer" class="text-xl font-bold">Populer di Bandung</h2>
                        <p class="text-xs text-ink-soft md:text-sm">Review terbanyak dan data paling lengkap lebih dulu; geser ke samping untuk melihat yang lain.</p>
                    </div>
                    <div class="hidden shrink-0 gap-2 sm:flex">
                        <button type="button" @click="geser(-1)" :disabled="atStart" aria-label="Geser ke kiri"
                            class="inline-flex size-11 items-center justify-center rounded-full border border-line/70 bg-white text-ink-soft shadow-2xs transition-colors hover:bg-amber-50 hover:text-brand disabled:cursor-default disabled:opacity-40 disabled:hover:bg-white disabled:hover:text-ink-soft sm:size-9">&larr;</button>
                        <button type="button" @click="geser(1)" :disabled="atEnd" aria-label="Geser ke kanan"
                            class="inline-flex size-11 items-center justify-center rounded-full border border-line/70 bg-white text-ink-soft shadow-2xs transition-colors hover:bg-amber-50 hover:text-brand disabled:cursor-default disabled:opacity-40 disabled:hover:bg-white disabled:hover:text-ink-soft sm:size-9">&rarr;</button>
                    </div>
                </div>
                @if ($popular->isEmpty())
                    <p class="rounded-2xl border border-dashed border-line bg-white p-8 text-center text-sm text-ink-muted">
                        Belum ada tempat. <a href="{{ route('submissions.create') }}" class="text-brand underline">Usulkan tempat pertama</a>.
                    </p>
                @else
                    <div x-ref="row" @scroll.passive.debounce.80ms="sync()" data-drag-scroll class="-mx-4 flex scroll-pl-4 snap-x snap-mandatory gap-3 overflow-x-auto no-scrollbar px-4 pb-3 sm:mx-0 sm:scroll-pl-0 sm:px-0">
                        @foreach ($popular as $place)
                            <x-place-tile :place="$place" :color="$categoryColors[$place->category_id] ?? '#57534e'" />
                        @endforeach
                    </div>
                @endif
            </section>

            {{-- Kategori pilihan (gaya Stitch: ubin berwarna kategori) --}}
            @php
                $categoryIcons = [
                    'cafe' => '<path d="M4 8h12v6a5 5 0 0 1-5 5H9a5 5 0 0 1-5-5V8Z"/><path d="M16 10h2a2 2 0 0 1 0 4h-2M7 3v2M11 3v2"/>',
                    'kuliner' => '<path d="M7 3v8a2 2 0 0 0 2 2v8M5 3v5M9 3v5M17 21V3c-2.2 1.2-3 3.6-3 6.5S15 13 17 13"/>',
                    'wisata' => '<path d="m3 20 6-10 4 6 2-3 6 7H3Z"/><circle cx="17" cy="6" r="2"/>',
                    'nongkrong' => '<path d="M12 21v-7M12 14c-3.5 0-6-2.5-6-6 3.5 0 6 2.5 6 6ZM12 14c3.5 0 6-2.5 6-6-3.5 0-6 2.5-6 6Z"/>',
                ];
            @endphp
            <section class="min-w-0" aria-labelledby="judul-kategori">
                <h2 id="judul-kategori" class="text-xl font-bold">Kategori pilihan</h2>
                <p class="mb-3.5 text-xs text-ink-soft md:text-sm">Telusuri tempat berdasarkan suasana dan kebutuhan Anda.</p>
                <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                    @foreach ($categories as $category)
                        <a href="{{ route('search', ['category' => $category->code]) }}"
                            class="group flex min-h-11 flex-col items-center gap-2.5 rounded-2xl border border-line/40 bg-white p-4 text-center shadow-2xs transition-all hover:-translate-y-0.5 hover:border-brand-container/50 hover:shadow-sm">
                            <span class="flex size-12 items-center justify-center rounded-2xl text-white" style="background-color: {{ $categoryColors[$category->id] ?? '#57534e' }};">
                                <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $categoryIcons[$category->code] ?? '<circle cx="12" cy="12" r="8"/>' !!}</svg>
                            </span>
                            <span class="text-xs font-bold transition-colors group-hover:text-brand md:text-sm">{{ $category->name }}</span>
                        </a>
                    @endforeach
                </div>
            </section>

            {{-- Jelajah per kecamatan --}}
            @if ($areas->isNotEmpty())
                <section class="min-w-0 rounded-3xl border border-line/40 bg-white p-6 shadow-xs" aria-labelledby="judul-kecamatan">
                    <h2 id="judul-kecamatan" class="text-lg font-bold">Jelajah per kecamatan</h2>
                    <p class="text-xs text-ink-muted">Temukan tempat terdekat di tiap sudut Kota Bandung.</p>
                    {{-- HP: hanya 6 kecamatan teramai agar ringkas; sisanya lewat pilihan di bawah. Layar lebar: semua chip. --}}
                    <div class="mt-3 flex flex-wrap gap-2">
                        @foreach ($areas as $area)
                            <a href="{{ route('search', ['district' => $area->id]) }}"
                                class="{{ $loop->index >= 6 ? 'hidden sm:inline-flex' : 'inline-flex' }} min-h-11 shrink-0 items-center gap-1.5 rounded-full border border-line/60 bg-surface px-3 text-xs font-semibold transition-colors hover:border-brand-container hover:bg-amber-50/50">
                                {{ $area->name }} <span class="rounded-full bg-amber-100 px-1.5 py-0.5 text-[10px] font-bold text-brand">{{ number_format($area->places_count, 0, ',', '.') }}</span>
                            </a>
                        @endforeach
                    </div>

                    {{-- Semua kecamatan dalam satu pilihan (khusus HP). Memilih langsung membuka hasil; tanpa JavaScript, tekan "Lihat". --}}
                    <form method="GET" action="{{ route('search') }}" x-data class="mt-3 flex gap-2 sm:hidden">
                        <label class="relative min-w-0 grow">
                            <span class="sr-only">Pilih kecamatan</span>
                            <svg class="pointer-events-none absolute left-3.5 top-1/2 size-5 -translate-y-1/2 text-ink-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 21s-7-6.2-7-11a7 7 0 1 1 14 0c0 4.8-7 11-7 11Z"/><circle cx="12" cy="10" r="2.5"/></svg>
                            <select name="district" required @change="if ($el.value) { $el.form.requestSubmit() }"
                                class="min-h-12 w-full appearance-none rounded-xl border border-line/70 bg-white py-3 pl-11 pr-10 text-base">
                                <option value="">Semua kecamatan ({{ $districts->count() }})…</option>
                                @foreach ($districts as $district)
                                    <option value="{{ $district->id }}">{{ $district->name }}</option>
                                @endforeach
                            </select>
                            <svg class="pointer-events-none absolute right-3.5 top-1/2 size-5 -translate-y-1/2 text-ink-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                        </label>
                        <noscript><button type="submit" class="min-h-12 rounded-full bg-brand px-4 text-sm font-semibold text-white">Lihat</button></noscript>
                    </form>
                </section>
            @endif

            {{-- Peta sebaran: di tengah halaman, judul dan penyaring kategori sejajar tengah di atas peta --}}
            <section id="peta" aria-labelledby="peta-sebaran" class="min-w-0 scroll-mt-20">
                <div class="mx-auto mb-4 max-w-2xl text-center">
                    <h2 id="peta-sebaran" class="text-xl font-bold md:text-2xl">Peta sebaran tempat</h2>
                    <p class="mt-1 text-xs leading-relaxed text-ink-soft md:text-sm">Pilih kategori untuk menyaring. Ketuk angka untuk memperbesar peta, atau ketuk pin untuk melihat detail tempat.</p>
                </div>
                <div id="home-map-legend" role="group" aria-label="Saring peta menurut kategori" class="mx-auto mb-4 flex min-h-11 flex-wrap justify-center gap-2"></div>
                {{-- isolate: lapisan di dalam peta (z-index 500) tidak boleh menimpa header atau navigasi bawah --}}
                <div class="relative isolate">
                    <div id="home-map" role="region" aria-label="Peta sebaran tempat di Bandung"
                        data-url="{{ route('map.points') }}" data-place-url="{{ route('places.show', ['place' => '__slug__']) }}"
                        data-detail-url="{{ route('map.place', ['place' => '__slug__']) }}"
                        class="z-0 h-[26rem] w-full overflow-hidden rounded-3xl border border-line/50 bg-stone-100 shadow-xs sm:h-[30rem] lg:h-[34rem]"></div>
                    <div id="home-map-count" role="status"
                        class="pointer-events-none absolute right-3 top-3 z-[500] rounded-xl border border-line/60 bg-white/90 px-3 py-1.5 text-xs font-semibold text-ink shadow-xs backdrop-blur-md">
                        Memuat peta…
                    </div>
                </div>
                <p class="mt-3 text-center"><a href="{{ route('search', ['view' => 'map']) }}" class="inline-block py-2 text-xs font-bold text-brand hover:underline">Lihat peta hasil pencarian &rarr;</a></p>
            </section>

            {{-- Rekomendasi: kartu horizontal --}}
            <section class="min-w-0" aria-labelledby="judul-rekomendasi">
                <div class="mb-3 flex items-end justify-between gap-3">
                    <h2 id="judul-rekomendasi" class="text-xl font-bold">Rekomendasi untukmu</h2>
                    <a href="{{ route('search') }}" class="inline-block py-2 text-xs font-bold text-brand hover:underline">Lihat semua &rarr;</a>
                </div>
                @if ($recommended->isEmpty())
                    <p class="rounded-2xl border border-dashed border-line bg-white p-6 text-center text-sm text-ink-muted">Rekomendasi akan muncul setelah ada lebih banyak tempat.</p>
                @else
                    <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-4">
                        @foreach ($recommended as $place)
                            <x-place-row :place="$place" :color="$categoryColors[$place->category_id] ?? '#57534e'" />
                        @endforeach
                    </div>
                    <a href="{{ route('search') }}" class="mx-auto mt-4 flex min-h-12 w-full items-center justify-center rounded-2xl border border-line/70 bg-white text-xs font-bold shadow-2xs transition-all hover:border-brand-container hover:bg-amber-50/50 hover:text-brand sm:w-auto sm:max-w-xs">
                        Lihat semua tempat
                    </a>
                @endif
            </section>
        </div>

        <section class="flex flex-col items-start justify-between gap-5 rounded-3xl border border-amber-200/80 bg-gradient-to-r from-amber-50 via-orange-50/50 to-white p-6 shadow-xs md:flex-row md:items-center md:p-8">
            <div class="flex max-w-2xl items-start gap-4">
                <span class="flex size-12 shrink-0 items-center justify-center rounded-2xl bg-gradient-to-br from-brand to-brand-container text-white shadow-sm" aria-hidden="true">
                    <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M12 21s-7-6.2-7-11a7 7 0 1 1 14 0c0 4.8-7 11-7 11Z"/><path d="M12 7.5v5M9.5 10h5"/></svg>
                </span>
                <div>
                    <h2 class="text-base font-bold md:text-lg">Tempat favoritmu belum ada di sini?</h2>
                    <p class="mt-1 text-xs leading-relaxed text-ink-soft md:text-sm">Usulkan lengkap dengan titik lokasinya; setelah ditinjau Admin, tempat itu bisa dicari dan di-review semua orang.</p>
                </div>
            </div>
            <a href="{{ route('submissions.create') }}" class="shrink-0 rounded-full bg-brand px-6 py-3 text-xs font-bold text-white shadow-sm transition-all hover:bg-brand-strong hover:shadow">Usulkan tempat</a>
        </section>

    </div>

    @include('places.partials.preference-popup', ['autoOpen' => true])
@endsection
