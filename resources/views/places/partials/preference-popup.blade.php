@php
    $prefIcons = ['cafe' => '☕', 'kuliner' => '🍜', 'wisata' => '⛰️', 'nongkrong' => '🛋️'];
    $prefTags = \App\Enums\SuitabilityTag::options();
    $prefNeeds = \App\Data\SearchCriteria::NEEDS;
    $prefNeedCounts = app(\App\Services\PlaceQueryService::class)->needCounts();
    $prefTile = 'flex min-h-14 items-center gap-2.5 rounded-xl border px-3 py-2.5 text-left text-sm font-semibold transition-colors';
    $prefChip = 'inline-flex min-h-10 items-center gap-1.5 rounded-full border px-3.5 py-2 text-xs font-semibold transition-colors';
@endphp
{{-- Pop-up preferensi (gaya Stitch "Pilih Preferensi Hari Ini"). Dibuka otomatis di beranda pada awal setiap sesi browser (lihat preferences.js), atau lewat
     tombol mana pun yang mengirim event "open-preferences". HP: lembar dari bawah; desktop: dialog dengan pratinjau. --}}
<div @if ($autoOpen ?? false) data-pref-auto @endif x-data="preferencePopup({ autoOpen: {{ ($autoOpen ?? false) ? 'true' : 'false' }}, previewUrl: @js(route('search.preview')), searchUrl: @js(route('search')) })"
    @open-preferences.window="show()" @keydown.escape.window="open && close()">
    <div x-show="open" x-cloak class="fixed inset-0 z-[1100] flex items-end justify-center bg-ink/50 backdrop-blur-sm md:items-center md:p-6"
        x-transition:enter="transition-opacity duration-200" x-transition:enter-start="opacity-0" x-transition:leave="transition-opacity duration-150" x-transition:leave-end="opacity-0"
        @click.self="close()">
        <div x-ref="dialog" tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="pref-judul"
            x-show="open" x-transition:enter="transition duration-200 ease-out" x-transition:enter-start="translate-y-6 opacity-0 md:translate-y-2" x-transition:enter-end="translate-y-0 opacity-100"
            class="flex max-h-[90dvh] w-full flex-col overflow-hidden rounded-t-3xl bg-white shadow-2xl outline-none md:max-w-4xl md:rounded-3xl">
            <div class="mx-auto mt-2.5 h-1 w-10 shrink-0 rounded-full bg-line/70 md:hidden" aria-hidden="true"></div>
            <div class="h-1 shrink-0 bg-gradient-to-r from-brand-container via-amber-500 to-open max-md:hidden" aria-hidden="true"></div>

            <header class="flex shrink-0 items-start justify-between gap-3 border-b border-line/30 px-5 pb-4 pt-3 md:px-6 md:pt-5">
                <div>
                    <span class="inline-flex items-center gap-1 rounded-full bg-amber-100 px-2.5 py-1 text-[10px] font-bold uppercase tracking-wider text-brand-container">✦ Kurasi cepat UlinKaBandung</span>
                    <h2 id="pref-judul" class="mt-2 font-heading text-xl font-extrabold md:text-2xl">Cari tempat yang cocok buatmu</h2>
                    <p class="mt-1 text-sm text-ink-soft">Tiga ketukan cepat untuk menyaring tempat di Bandung sesuai suasana yang Anda inginkan.</p>
                </div>
                <button type="button" @click="close()" class="flex size-10 shrink-0 items-center justify-center rounded-full bg-surface-container text-ink-soft hover:bg-brand-soft hover:text-brand" aria-label="Tutup">
                    <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>
                </button>
            </header>

            <div class="grid min-h-0 flex-1 grid-cols-1 overflow-y-auto overflow-x-hidden md:grid-cols-[minmax(0,1fr)_19rem]">
                <div class="flex min-w-0 flex-col gap-3.5 px-5 py-4 md:px-6">
                    {{-- Satu judul untuk ketiga kelompok pilihan; nama tiap kelompok tetap dibacakan pembaca layar (legend sr-only). --}}
                    <h3 class="text-sm font-bold">Pilih Berdasarkan Kategori</h3>
                    <fieldset>
                        <legend class="sr-only">Kategori tempat</legend>
                        <div class="grid grid-cols-2 gap-2 sm:grid-cols-4 md:grid-cols-2 lg:grid-cols-4">
                            @foreach ($categories as $prefCategory)
                                <button type="button" @click="pick('category', @js($prefCategory->code))" :aria-pressed="category === @js($prefCategory->code)"
                                    class="{{ $prefTile }}" :class="category === @js($prefCategory->code) ? 'border-brand bg-amber-50 text-brand' : 'border-line/50 bg-surface-low hover:border-brand-container/60'">
                                    <span class="text-lg" aria-hidden="true">{{ $prefIcons[$prefCategory->code] ?? '📍' }}</span>
                                    <span class="min-w-0 leading-tight">{{ $prefCategory->name }}</span>
                                </button>
                            @endforeach
                        </div>
                    </fieldset>

                    <fieldset>
                        <legend class="sr-only">Cocok untuk</legend>
                        <div class="flex flex-wrap gap-2">
                            @foreach ($prefTags as $prefValue => $prefLabel)
                                <button type="button" @click="pick('suitability', @js($prefValue))" :aria-pressed="suitability === @js($prefValue)"
                                    class="{{ $prefChip }}" :class="suitability === @js($prefValue) ? 'border-ink bg-ink text-white' : 'border-line/60 bg-white text-ink-soft hover:border-brand-container'">{{ $prefLabel }}</button>
                            @endforeach
                        </div>
                    </fieldset>

                    <fieldset>
                        <legend class="sr-only">Kebutuhan penting</legend>
                        <div class="flex flex-wrap gap-2">
                            @foreach ($prefNeeds as $prefValue => $prefLabel)
                                @if (($prefNeedCounts[$prefValue] ?? 0) === 0)
                                    {{-- Belum ada satu pun tempat dengan data ini: ditampilkan, tetapi tidak bisa dipilih agar tidak berujung hasil kosong. --}}
                                    <span class="{{ $prefChip }} cursor-not-allowed border-dashed border-line/60 bg-surface-low text-ink-muted" title="Belum ada tempat yang mencatat {{ mb_strtolower($prefLabel) }}">
                                        {{ $prefLabel }} <span class="font-normal">&middot; belum ada data</span></span>
                                @else
                                    <button type="button" @click="toggleNeed(@js($prefValue))" :aria-pressed="needs.includes(@js($prefValue))"
                                        class="{{ $prefChip }}" :class="needs.includes(@js($prefValue)) ? 'border-open bg-open-soft text-open' : 'border-line/60 bg-white text-ink-soft hover:border-open/50'">
                                        <span x-show="needs.includes(@js($prefValue))" aria-hidden="true">✓</span> {{ $prefLabel }}
                                        <span class="font-normal text-ink-muted">{{ number_format($prefNeedCounts[$prefValue], 0, ',', '.') }}</span></button>
                                @endif
                            @endforeach
                            <button type="button" @click="openNow = !openNow" :aria-pressed="openNow"
                                class="{{ $prefChip }}" :class="openNow ? 'border-open bg-open-soft text-open' : 'border-line/60 bg-white text-ink-soft hover:border-open/50'">
                                <span aria-hidden="true">●</span> Buka sekarang</button>
                        </div>
                        <p class="mt-2 text-[11px] text-ink-muted">Data fasilitas masih dilengkapi pengunjung; makin banyak pilihan, makin sedikit tempat yang cocok.</p>
                    </fieldset>
                </div>

                {{-- Pratinjau: jumlah dan dua tempat teratas, sama dengan urutan di halaman hasil. --}}
                <aside class="min-w-0 border-t border-line/30 bg-surface-low px-5 py-4 md:border-l md:border-t-0 md:px-5" aria-live="polite">
                    <div class="flex items-center justify-between gap-2">
                        <p class="flex items-center gap-1.5 text-[11px] font-bold uppercase tracking-wider" :class="total === 0 ? 'text-red-700' : 'text-open'">
                            <span aria-hidden="true">●</span> <span x-text="countLabel"></span>
                        </p>
                        <button type="button" x-show="category || suitability || needs.length || openNow" @click="reset()" class="min-h-9 px-1 text-xs font-semibold text-brand hover:underline">Atur ulang</button>
                    </div>
                    <p x-show="total === 0" x-cloak class="mt-3 rounded-xl bg-red-50 p-3 text-xs text-red-800">Belum ada tempat dengan kombinasi ini. Lepas satu pilihan untuk melihat lebih banyak tempat.</p>
                    <ul class="mt-3 flex flex-col gap-2 max-md:hidden" :class="loading ? 'opacity-60' : ''">
                        <template x-for="p in places" :key="p.url">
                            <li>
                                <a :href="p.url" class="flex items-center gap-3 rounded-xl bg-white p-2.5 shadow-2xs ring-1 ring-line/30 hover:ring-brand-container/50">
                                    <img x-show="p.cover" :src="p.cover" alt="" class="size-14 shrink-0 rounded-lg object-cover">
                                    <span class="min-w-0">
                                        <span class="block truncate text-sm font-bold" x-text="p.name"></span>
                                        <span class="block truncate text-[11px] text-ink-muted" x-text="p.meta"></span>
                                        <span class="block text-[11px] font-semibold text-brand" x-text="(p.rating ? '★ ' + p.rating.toFixed(1).replace('.', ',') + ' (' + p.reviews + ')' : 'Belum ada review') + (p.wifi ? ' · Wi-Fi ' + p.wifi.toLowerCase() : '')"></span>
                                    </span>
                                </a>
                            </li>
                        </template>
                    </ul>
                    <p class="mt-3 text-[11px] text-ink-muted max-md:hidden">Urutan sama dengan halaman hasil: rating tertinggi dan review terbanyak lebih dulu.</p>
                </aside>
            </div>

            <footer class="flex shrink-0 flex-wrap items-center justify-between gap-3 border-t border-line/30 bg-amber-50/60 px-5 py-3 pb-[calc(0.75rem+env(safe-area-inset-bottom))] md:px-6">
                <label class="flex min-h-10 cursor-pointer items-center gap-2 text-xs font-medium">
                    <input type="checkbox" x-model="remember" class="size-4 rounded accent-amber-700"> Ingat preferensi saya di perangkat ini
                </label>
                <div class="flex w-full items-center gap-2 sm:w-auto">
                    <button type="button" @click="skip()" class="min-h-11 rounded-xl px-4 text-sm font-semibold text-ink-soft hover:bg-surface-container">Lewati</button>
                    <button type="button" @click="apply()" :disabled="total === 0"
                        class="min-h-11 flex-1 rounded-xl bg-brand px-5 text-sm font-bold text-white shadow-sm hover:bg-brand-strong disabled:cursor-not-allowed disabled:opacity-50 sm:flex-none"
                        x-text="total ? 'Tampilkan ' + new Intl.NumberFormat('id-ID').format(total) + ' tempat' : 'Tampilkan rekomendasi'">Tampilkan rekomendasi</button>
                </div>
            </footer>
        </div>
    </div>
</div>
