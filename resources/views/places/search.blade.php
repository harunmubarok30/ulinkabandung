@extends('layouts.app')

@section('title', $criteria->q ? 'Cari: '.$criteria->q : 'Jelajah tempat')

@section('content')
    @php
        $isMap = $criteria->view === 'map';
        $query = $criteria->toQuery();
        $categoryName = $criteria->category ? $categories->firstWhere('code', $criteria->category)?->name : null;
        $districtName = $criteria->district ? $districts->firstWhere('id', $criteria->district)?->name : null;
        $icons = ['cafe' => '☕', 'kuliner' => '🍜', 'wisata' => '⛰️', 'nongkrong' => '🛋️'];
        $markers = $results->getCollection()
            ->map(fn ($p) => [
                'lat' => (float) $p->lat, 'lng' => (float) $p->lng, 'name' => $p->name, 'slug' => $p->slug, 'url' => route('places.show', $p),
                'category' => $p->category->name ?? null, 'district' => $p->district->name ?? null,
                'rating' => $p->averageRating(), 'reviews' => (int) $p->review_count,
                'wifi' => $p->wifi_speed?->value, 'price' => $p->startingPrice()['amount'] ?? null, 'priceEstimated' => $p->startingPrice()['estimated'] ?? false,
            ])
            ->values();
    @endphp
    <div class="flex flex-col gap-5">
        @include('places.partials.search-form')

        {{-- Ubin kategori: jumlah tempat aktif; ketuk lagi untuk melepas filter kategori. --}}
        <nav class="grid grid-cols-4 gap-2 md:gap-3" aria-label="Kategori">
            @foreach ($categories as $category)
                @php($selected = $criteria->category === $category->code)
                <a href="{{ route('search', $selected ? array_diff_key($query, ['category' => 1]) : $query + ['category' => $category->code]) }}" @if ($selected) aria-current="true" @endif
                    class="relative flex min-w-0 flex-col items-center gap-1 lg:flex-row lg:justify-center lg:gap-3 lg:py-4 rounded-2xl border px-1 py-2.5 text-center transition-all md:gap-1.5 md:p-3 {{ $selected ? 'border-brand bg-brand-soft shadow-sm' : 'border-line/40 bg-white hover:border-brand-container/60 hover:shadow-sm' }}">
                    @if ($selected)<span class="absolute right-1.5 top-1.5 flex size-4 items-center justify-center rounded-full bg-brand text-[9px] text-white md:size-5 md:text-[10px]" aria-hidden="true">✓</span>@endif
                    <span class="flex size-9 items-center justify-center rounded-xl text-lg md:size-11 md:text-xl" style="background-color: {{ $categoryColors[$category->id] ?? '#57534e' }}22;" aria-hidden="true">{{ $icons[$category->code] ?? '📍' }}</span>
                    <span class="flex w-full min-w-0 flex-col items-center gap-0.5 lg:w-auto lg:items-start lg:text-left">
                        <span class="line-clamp-2 w-full break-words text-xs font-bold leading-tight md:text-sm {{ $selected ? 'text-brand' : '' }}">{{ $category->name }}</span>
                        <span class="text-[10px] text-ink-muted md:text-[11px]">{{ number_format($categoryCounts[$category->id] ?? 0, 0, ',', '.') }} tempat</span>
                    </span>
                </a>
            @endforeach
        </nav>

        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                <p class="text-sm font-semibold text-ink" aria-live="polite">{{ number_format($results->total(), 0, ',', '.') }} tempat ditemukan</p>
                <button type="button" x-data @click="$dispatch('open-preferences')" class="inline-flex min-h-9 items-center gap-1 rounded-full bg-amber-100 px-3 text-xs font-bold text-brand-container hover:bg-amber-200">
                        <span aria-hidden="true">✦</span> Atur preferensi
                    </button>
            </div>
            <div class="inline-flex overflow-hidden rounded-full border border-line/70 bg-white text-xs font-semibold shadow-2xs lg:hidden" role="group" aria-label="Tampilan hasil">
                <a href="{{ route('search', array_diff_key($query, ['view' => 1])) }}"
                    class="px-5 py-2 py-2.5 transition-colors {{ $isMap ? 'text-ink-soft hover:bg-amber-50' : 'bg-brand text-white' }}">Daftar</a>
                <a href="{{ route('search', $query + ['view' => 'map']) }}"
                    class="px-5 py-2 py-2.5 transition-colors {{ $isMap ? 'bg-brand text-white' : 'text-ink-soft hover:bg-amber-50' }}">Peta</a>
            </div>
        </div>

        @if ($results->isEmpty())
            <section class="flex flex-col items-center gap-4 rounded-3xl border border-line/30 bg-white px-5 py-10 text-center shadow-sm">
                <span class="flex size-20 items-center justify-center rounded-full bg-brand-soft/80 text-brand" aria-hidden="true">
                    <svg class="size-10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5M8.5 11h5"/></svg>
                </span>
                <span class="rounded-full bg-brand-soft px-3 py-1 text-xs font-semibold text-brand-container">{{ $criteria->suitability || $criteria->openNow || $criteria->needs || ($criteria->category && $criteria->district) ? 'Pencarian terlalu spesifik' : 'Tempat belum terdaftar' }}</span>
                <h2 class="font-heading text-xl font-extrabold md:text-2xl">Tidak ada tempat yang cocok.</h2>
                <p class="max-w-xl text-sm leading-relaxed text-ink-soft">
                    @if ($criteria->q)Kami belum menemukan tempat dengan kata kunci <strong>&ldquo;{{ $criteria->q }}&rdquo;</strong>@else Tidak ada tempat yang sesuai dengan kombinasi filter ini
                    @endif
                    @if ($districtName) di kawasan <strong>{{ $districtName }}</strong>@endif.
                    Coba kurangi beberapa filter, luaskan pencarian, atau usulkan tempat yang belum terdaftar.
                </p>
                <div class="flex w-full max-w-sm flex-col gap-2">
                    <a href="{{ route('search') }}" class="rounded-xl bg-brand px-6 py-3 text-sm font-bold text-white shadow-sm transition-colors hover:bg-brand-strong">Reset semua filter</a>
                    @if ($criteria->district)
                        <a href="{{ route('search', array_diff_key($query, ['district' => 1])) }}" class="rounded-xl bg-surface-container px-6 py-3 text-sm font-bold text-ink transition-colors hover:bg-brand-soft">Cari di seluruh Kota Bandung</a>
                    @endif
                    <a href="{{ route('submissions.create') }}" class="rounded-xl border border-brand/30 px-6 py-3 text-sm font-bold text-brand transition-colors hover:bg-brand-soft/60">+ Usulkan tempat ini</a>
                </div>
                <p class="text-xs text-ink-muted">Bantu sesama pengguna menemukan tempat baru.</p>
            </section>

            @if ($nearby->isNotEmpty())
                <section>
                    <h2 class="mb-3 text-xl font-bold">Tempat terdekat (dalam 5 km)</h2>
                    <div class="grid gap-4 sm:grid-cols-3 2xl:grid-cols-4">
                        @foreach ($nearby as $place)
                            <x-place-card :place="$place" />
                        @endforeach
                    </div>
                </section>
            @elseif ($popularFallback->isNotEmpty())
                <section>
                    <div class="mb-3 flex items-end justify-between gap-3">
                        <div>
                            <h2 class="text-xl font-bold">Mungkin Anda tertarik</h2>
                            <p class="text-xs text-ink-soft">Pilihan favorit warga Bandung.</p>
                        </div>
                        <a href="{{ route('home') }}" class="shrink-0 text-sm font-semibold text-brand hover:underline">Lihat semua</a>
                    </div>
                    <div class="grid gap-4 sm:grid-cols-3 2xl:grid-cols-4">
                        @foreach ($popularFallback as $place)
                            <x-place-card :place="$place" />
                        @endforeach
                    </div>
                </section>
            @endif
        @else
            <div class="grid gap-5 lg:grid-cols-[minmax(0,1fr)_22rem] lg:items-start 2xl:grid-cols-[minmax(0,1fr)_26rem]">
                <div class="grid content-start gap-3 2xl:grid-cols-2 {{ $isMap ? 'hidden lg:grid' : '' }}">
                    @foreach ($results as $place)
                        <x-place-result :place="$place" :color="$categoryColors[$place->category_id] ?? '#57534e'" />
                    @endforeach
                    <div class="2xl:col-span-2">{{ $results->links() }}</div>
                </div>

                <aside class="flex flex-col gap-4 lg:sticky lg:top-20 {{ $isMap ? '' : 'max-lg:hidden' }}">
                    <section class="overflow-hidden rounded-2xl border border-line/40 bg-white p-3 shadow-2xs">
                        <h2 class="mb-2 text-sm font-bold">Peta sebaran {{ $categoryName ?? 'tempat' }}</h2>
                        <div id="map" data-markers="{{ json_encode($markers) }}" data-detail-url="{{ route('map.place', ['place' => '__slug__']) }}"
                            class="z-0 h-80 w-full overflow-hidden rounded-xl border border-line/50 lg:h-72"></div>
                        <p class="mt-2 text-[11px] text-ink-muted">Menampilkan {{ $markers->count() }} titik pada halaman ini.</p>
                    </section>

                    @if ($topDistricts->isNotEmpty())
                        <section class="rounded-2xl border border-line/40 bg-white p-4 shadow-2xs">
                            <h2 class="mb-3 text-[11px] font-bold uppercase tracking-wider text-ink-muted">Sebaran titik terbanyak</h2>
                            <ul class="flex flex-col gap-2">
                                @foreach ($topDistricts as $d)
                                    <li>
                                        <a href="{{ route('search', array_diff_key($query, ['district' => 1]) + ['district' => $d->id]) }}" class="flex items-center justify-between gap-2 rounded-xl bg-surface-low px-3 py-2.5 text-sm transition-colors hover:bg-brand-soft/60">
                                            <span class="font-semibold">{{ $d->name }}</span>
                                            <span class="rounded-full bg-white px-2 py-0.5 text-xs font-bold text-brand">{{ number_format($d->total, 0, ',', '.') }} {{ $categoryName ? 'tempat' : 'tempat' }}</span>
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        </section>
                    @endif

                    <section class="rounded-2xl bg-brand-soft/60 p-4 text-xs leading-relaxed text-ink-soft">
                        <p class="mb-1 font-bold text-ink">Catatan tim UlinKaBandung</p>
                        Data tempat berasal dari OpenStreetMap dan usulan kontributor lokal. Belum menemukan tempat yang Anda cari?
                        <a href="{{ route('submissions.create') }}" class="font-semibold text-brand underline">Usulkan tempat</a>.
                    </section>
                </aside>
            </div>
        @endif
    </div>

    @include('places.partials.preference-popup', ['autoOpen' => false])
@endsection
