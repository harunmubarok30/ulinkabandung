@extends('layouts.app')

@section('title', 'Jelajah peta')

@section('fullbleed', '1')

@section('content')
    {{-- Jelajah peta (gaya Stitch): peta penuh dengan pencarian dan penyaring kategori di atas, kartu tempat di bawah.
         Di HP peta memenuhi layar di antara header dan navigasi bawah; di desktop kartu berada di kiri bawah peta. --}}
    <div
        x-data="{ place: null, loading: false, error: '',
            async select(d) {
                this.loading = true; this.error = '';
                try {
                    const r = await fetch(d.summaryUrl, { headers: { Accept: 'application/json' } });
                    if (!r.ok) { throw new Error('gagal'); }
                    this.place = await r.json();
                } catch { this.place = null; this.error = 'Detail ' + d.name + ' tidak dapat dimuat. Coba ketuk lagi.'; }
                this.loading = false;
            } }"
        @place-selected.window="select($event.detail)">
        <div class="relative isolate overflow-hidden bg-stone-100">
            <div id="home-map" role="region" aria-label="Peta jelajah tempat di Bandung" data-sheet="1"
                data-url="{{ route('map.points') }}" data-place-url="{{ route('places.show', ['place' => '__slug__']) }}"
                data-detail-url="{{ route('map.place', ['place' => '__slug__']) }}"
                class="z-0 h-[calc(100dvh-7.25rem)] min-h-[28rem] w-full lg:h-[calc(100dvh-3.8rem)]"></div>

            {{-- Tinggi area atas (kolom cari + chip yang bisa 1-3 baris) disimpan di --explore-top supaya kontrol zoom selalu tepat di bawahnya. --}}
            <div class="pointer-events-none absolute inset-x-0 top-0 z-[900] flex flex-col gap-2 p-3"
                x-init="const set = () => $el.parentElement.style.setProperty('--explore-top', $el.offsetHeight + 'px'); set(); new ResizeObserver(set).observe($el)">
                <form method="GET" action="{{ route('search') }}" class="pointer-events-auto flex w-full items-center gap-2 lg:max-w-xl" role="search">
                    <x-back-link compact :href="\App\Support\BackLink::for(request())" />
                    <label class="relative flex grow items-center">
                        <span class="sr-only">Cari kopi, wisata, atau area</span>
                        <svg class="pointer-events-none absolute left-3.5 size-5 text-ink-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                        <input type="search" name="q" maxlength="100" placeholder="Cari tempat atau kawasan…" class="h-12 w-full rounded-2xl border border-line/50 bg-white pl-11 pr-3 text-sm shadow-md focus:border-brand-container focus:outline-none focus:ring-2 focus:ring-brand-container/20">
                    </label>
                    <a href="{{ route('nearby') }}" class="flex size-12 shrink-0 items-center justify-center rounded-2xl border border-line/50 bg-white text-brand shadow-md hover:bg-brand-soft/60" aria-label="Tempat terdekat dari saya" title="Tempat terdekat dari saya">
                        <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="3"/><circle cx="12" cy="12" r="8"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3"/></svg>
                    </a>
                </form>
                <div id="home-map-legend" role="group" aria-label="Saring peta menurut kategori" class="pointer-events-auto flex flex-wrap gap-2 [&>button]:shadow-md"></div>
            </div>

            <section class="pointer-events-none absolute inset-x-0 bottom-0 z-[900] p-3 lg:max-w-md" aria-live="polite">
                <div class="pointer-events-auto rounded-3xl bg-white p-4 shadow-xl ring-1 ring-line/30">
                    <div class="mx-auto mb-3 h-1 w-10 rounded-full bg-line/60 lg:hidden" aria-hidden="true"></div>
                    <div class="flex items-center justify-between gap-2 text-xs">
                        <p id="home-map-count" role="status" class="font-semibold text-ink-soft">Memuat peta…</p>
                        <a href="{{ route('search') }}" class="shrink-0 rounded-lg bg-surface-container px-3 py-2.5 font-bold text-ink hover:bg-brand-soft">Lihat daftar</a>
                    </div>

                    <p x-show="!place && !loading && !error" class="mt-3 text-sm text-ink-soft">Ketuk sebuah titik pada peta untuk melihat tempatnya di sini.</p>
                    <p x-show="loading" x-cloak class="mt-3 text-sm text-ink-soft">Memuat tempat…</p>
                    <p x-show="error" x-cloak x-text="error" class="mt-3 text-sm text-red-700" role="alert"></p>

                    <div x-show="place" x-cloak class="mt-3">
                        <template x-if="place">
                            <div>
                                <div class="flex gap-3">
                                    <div class="size-20 shrink-0 overflow-hidden rounded-xl bg-brand-soft">
                                        <img x-show="place.photos.length" :src="place.photos[0]" alt="" class="size-full object-cover">
                                    </div>
                                    <div class="min-w-0 flex-1">
                                        <h2 class="truncate text-base font-extrabold" x-text="place.name"></h2>
                                        <p class="text-xs text-ink-muted" x-text="[place.category, place.district].filter(Boolean).join(' · ')"></p>
                                        <p x-show="place.status" class="mt-1 text-xs font-semibold" :class="place.status && place.status.open ? 'text-open' : 'text-ink-muted'" x-text="place.status ? (place.status.open ? '● ' : '○ ') + place.status.label : ''"></p>
                                        <p x-show="place.rating" class="mt-0.5 text-xs font-bold text-brand" x-text="place.rating ? '★ ' + String(place.rating.toFixed(1)).replace('.', ',') + ' (' + place.reviews + ')' : ''"></p>
                                    </div>
                                </div>
                                <div class="mt-3 grid grid-cols-2 gap-2">
                                    <a :href="place.directions" target="_blank" rel="noopener" class="rounded-xl bg-surface-container px-3 py-3 text-center text-sm font-bold hover:bg-brand-soft">Petunjuk arah</a>
                                    <a :href="place.url" class="rounded-xl bg-brand px-3 py-3 text-center text-sm font-bold text-white hover:bg-brand-strong">Lihat detail &rarr;</a>
                                </div>
                            </div>
                        </template>
                    </div>
                </div>
            </section>
        </div>
    </div>
@endsection
