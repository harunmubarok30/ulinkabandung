@extends('layouts.app')

@section('title', $place->name)

@section('content')
    @php
        $avg = $place->averageRating();
        $tags = ['KELUARGA' => 'Keluarga', 'NUGAS' => 'Nugas', 'ROMBONGAN' => 'Rombongan', 'PASANGAN' => 'Pasangan'];
        $facilityLabel = ['AVAILABLE' => 'Tersedia', 'UNAVAILABLE' => 'Tidak tersedia', 'UNKNOWN' => 'Belum diketahui'];
        $accessLabel = ['AVAILABLE' => 'Ya', 'UNAVAILABLE' => 'Tidak', 'UNKNOWN' => 'Belum diketahui'];
        $general = $place->facilities->filter(fn ($f) => $f->group->value === 'UMUM');
        $access = $place->facilities->filter(fn ($f) => $f->group->value === 'AKSES');
        [$lat, $lng] = $place->coordinates();
        $marker = [['lat' => $lat, 'lng' => $lng, 'name' => $place->name, 'url' => route('places.show', $place)]];
        $todayIso = now('Asia/Jakarta')->isoWeekday();
        $hoursByDay = $place->openingHours->groupBy('weekday');
        $backUrl = url()->previous() !== url()->current() ? url()->previous() : route('search');
        $gallery = $place->officialPhotos;
    @endphp

    <div class="flex flex-col gap-6"
        x-data="placePage({ favorited: {{ $isFavorite ? 'true' : 'false' }}, favoriteUrl: '{{ route('favorites.toggle', $place) }}', loginUrl: '{{ route('login', ['next' => '/tempat/'.$place->slug]) }}', authed: {{ auth()->check() ? 'true' : 'false' }} })">

        <a href="{{ $backUrl }}" class="inline-block text-sm text-ink-muted hover:underline py-2.5">&larr; Kembali</a>

        {{-- Galeri foto resmi tempat (diunggah pemilik/Admin): geser untuk melihat foto lain --}}
        @if ($gallery->isNotEmpty())
            <section aria-label="Foto {{ $place->name }}" class="relative overflow-hidden rounded-2xl bg-surface-container shadow-sm"
                x-data="{ i: 0, n: {{ $gallery->count() }},
                    sync() { const r = this.$refs.slider; this.i = Math.round(r.scrollLeft / r.clientWidth); },
                    ke(k) { const r = this.$refs.slider; r.scrollTo({ left: k * r.clientWidth, behavior: 'smooth' }); } }">
                <div x-ref="slider" data-drag-scroll @scroll.passive.debounce.60ms="sync()" tabindex="0" aria-label="Galeri foto"
                    class="no-scrollbar flex h-72 snap-x snap-mandatory overflow-x-auto scroll-smooth sm:h-96">
                    @foreach ($gallery as $photo)
                        <a href="{{ $photo->url() }}" target="_blank" rel="noopener" class="relative block h-full w-full shrink-0 snap-start">
                            <img src="{{ $photo->url() }}" alt="Foto {{ $place->name }} ({{ $loop->iteration }} dari {{ $gallery->count() }})" loading="{{ $loop->first ? 'eager' : 'lazy' }}" class="size-full object-cover">
                            <span class="absolute inset-0 bg-gradient-to-t from-black/40 via-transparent to-black/10" aria-hidden="true"></span>
                        </a>
                    @endforeach
                </div>
                <div class="pointer-events-none absolute right-3 top-3 rounded-full bg-black/60 px-2.5 py-1 text-[11px] font-semibold text-white backdrop-blur-md">
                    <span x-text="i + 1">1</span>/{{ $gallery->count() }} Foto
                </div>
                @if ($gallery->count() > 1)
                    <div class="absolute bottom-3 right-3 flex items-center gap-1.5 rounded-lg bg-black/40 p-1 backdrop-blur-md">
                        @foreach ($gallery as $photo)
                            <button type="button" @click="ke({{ $loop->index }})" aria-label="Lihat foto {{ $loop->iteration }}"
                                :class="i === {{ $loop->index }} ? 'ring-1 ring-white/80' : 'opacity-70 hover:opacity-100'" class="size-8 shrink-0 overflow-hidden rounded">
                                <img src="{{ $photo->thumbUrl() }}" alt="" loading="lazy" class="size-full object-cover">
                            </button>
                        @endforeach
                    </div>
                @endif
            </section>
        @endif

        {{-- FC-3A · kepala: nama, rating, status buka, harga, aksi --}}
        <section class="rounded-2xl border border-line/40 bg-white p-5 sm:p-6">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div class="min-w-0">
                    <h1 class="text-2xl font-bold leading-tight sm:text-3xl">{{ $place->name }}</h1>
                    <p class="mt-1 text-sm text-ink-muted">{{ $place->category->name }} &middot; {{ $place->district->name }}</p>
                    @if ($place->address)
                        <p class="mt-2 text-sm text-ink-soft">{{ $place->address }}</p>
                    @endif
                </div>
                <div class="rounded-xl bg-brand-soft px-4 py-2 text-center">
                    @if ($avg !== null)
                        <p class="text-2xl font-bold text-brand">★ {{ number_format($avg, 1, ',', '.') }}</p>
                        <p class="text-xs text-brand" id="review-summary">{{ $place->review_count }} review</p>
                    @else
                        <p class="text-sm font-semibold text-brand" id="review-summary">Belum ada review</p>
                    @endif
                </div>
            </div>

            <dl class="mt-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wide text-ink-muted">Jam buka</dt>
                    <dd class="mt-1 text-sm">
                        @if ($status)
                            <span class="inline-flex items-center rounded-full px-2.5 py-1 text-xs font-semibold {{ $status['open'] ? 'bg-open-soft text-open' : 'bg-surface-container text-ink-soft' }}">{{ $status['open'] ? '● ' : '○ ' }}{{ $status['label'] }}</span>
                        @else
                            <span class="text-ink-muted">Jam buka belum tersedia.</span>
                            <button type="button" @click="openReport()" class="text-brand underline">Bantu laporkan info</button>
                        @endif
                    </dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wide text-ink-muted">Kisaran harga</dt>
                    <dd class="mt-1 text-sm">
                        @if ($place->price)
                            <span class="font-semibold">{{ $place->price->formatted() }}</span>
                            <span class="text-ink-muted">· diperbarui {{ $place->price->updated_at->translatedFormat('d M Y') }}</span>
                            @if ($place->price->needsRefresh())
                                <span class="ml-1 rounded-full bg-surface-container px-2 py-0.5 text-xs font-semibold text-ink-soft">Perlu diperbarui</span>
                            @endif
                        @elseif ($place->price_from)
                            <x-price-badge :amount="$place->price_from" :estimated="true" :votes="$place->price_votes" class="text-sm" />
                            <span class="mt-1 block text-xs text-ink-muted">Perkiraan dari {{ $place->price_votes }} pengunjung. Harga resmi belum diisi pemilik.</span>
                        @else
                            <span class="text-ink-muted">Harga belum tersedia.</span>
                        @endif
                    </dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wide text-ink-muted">Koneksi Wi-Fi</dt>
                    <dd class="mt-1 text-sm">
                        @if ($place->wifi_speed)
                            <x-wifi-badge :speed="$place->wifi_speed" class="text-sm" />
                            <span class="mt-1 block text-xs text-ink-muted">{{ $place->wifi_speed->hint() }} &middot; menurut {{ $place->wifi_votes }} pengunjung</span>
                        @else
                            <span class="text-ink-muted">Belum ada penilaian. Nilai Wi-Fi-nya saat menulis review.</span>
                        @endif
                    </dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wide text-ink-muted">Colokan</dt>
                    <dd class="mt-1 text-sm">
                        @if ($place->socket_votes > 0)
                            <span class="inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-sm font-semibold {{ $place->socket_available ? 'bg-emerald-50 text-emerald-800' : 'bg-rose-50 text-rose-800' }}">{{ $place->socket_available ? '🔌 Ada colokan' : '🚫 Tidak ada colokan' }}</span>
                            <span class="mt-1 block text-xs text-ink-muted">Menurut {{ $place->socket_votes }} pengunjung</span>
                        @else
                            <span class="text-ink-muted">Belum ada jawaban. Beri tahu saat menulis review.</span>
                        @endif
                    </dd>
                </div>
            </dl>

            {{-- FC-3D · aksi tempat --}}
            <div class="mt-5 flex flex-wrap gap-2">
                <a href="{{ $place->directionsUrl() }}" target="_blank" rel="noopener"
                    class="rounded-full bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-strong">Petunjuk arah</a>
                <button type="button" @click="toggleFavorite()" :disabled="busy"
                    class="rounded-full border border-line/70 px-4 py-2 text-sm font-semibold hover:bg-surface-low">
                    <span x-text="favorited ? '♥ Tersimpan di favorit' : '♡ Simpan favorit'"></span>
                </button>
                <button type="button" @click="openReport()" class="rounded-full border border-line/70 px-4 py-2 text-sm font-semibold hover:bg-surface-low">Laporkan info</button>
                @if ($isOwner)
                    <a href="{{ route('owner.places.edit', $place) }}" class="rounded-full border border-amber-400 bg-amber-50 px-4 py-2 text-sm font-semibold text-brand hover:bg-amber-100">Kelola tempat ini</a>
                @elseif ($claim?->status->value === 'PENDING')
                    <span class="rounded-xl bg-surface-container px-4 py-2 text-sm text-ink-soft">Klaim pemilik menunggu verifikasi</span>
                @else
                    <button type="button" @click="openClaim()" class="rounded-full border border-line/70 px-4 py-2 text-sm hover:bg-surface-low">Saya pemilik tempat ini</button>
                @endif
            </div>
            <p x-show="favoriteError" x-cloak x-text="favoriteError" role="alert" class="mt-2 text-sm text-red-700"></p>
        </section>

        <div class="grid gap-6 lg:grid-cols-3">
            <div class="flex flex-col gap-6 lg:col-span-2">
                {{-- FC-3B · foto pengunjung --}}
                <section class="rounded-2xl border border-line/40 bg-white p-5">
                    <h2 class="mb-3 text-lg font-bold">Foto pengunjung</h2>
                    @if ($place->photos->isNotEmpty())
                        <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                            @foreach ($place->photos as $photo)
                                <a href="{{ $photo->url() }}" target="_blank" rel="noopener" class="block aspect-square overflow-hidden rounded-xl bg-surface-container">
                                    <img src="{{ $photo->thumbUrl() }}" alt="Foto {{ $place->name }} dari pengunjung" loading="lazy" class="size-full object-cover">
                                </a>
                            @endforeach
                        </div>
                    @else
                        <p class="rounded-xl border border-dashed border-line/70 p-6 text-center text-sm text-ink-muted">
                            Belum ada foto. Sudah pernah ke sini? Lampirkan foto saat menulis review.
                        </p>
                    @endif
                </section>

                {{-- Kabar Wargi yang menautkan tempat ini --}}
                <section class="rounded-2xl border border-line/40 bg-white p-5" id="kabar">
                    <div class="mb-3 flex flex-wrap items-end justify-between gap-2">
                        <div>
                            <h2 class="text-lg font-bold">Postingan komunitas</h2>
                            <p class="text-xs text-ink-muted">Cerita dan foto pengunjung tentang {{ $place->name }}.</p>
                        </div>
                        @if ($kabarTotal > 0)
                            <a href="{{ route('posts.index', ['tempat' => $place->slug]) }}" class="inline-flex min-h-9 items-center text-sm font-semibold text-brand hover:underline">Lihat {{ $kabarTotal }} postingan</a>
                        @endif
                    </div>
                    @if ($kabar->isNotEmpty())
                        <div class="grid gap-3 sm:grid-cols-3">
                            @foreach ($kabar as $item)
                                <a href="{{ route('posts.show', $item) }}" class="group flex flex-col overflow-hidden rounded-xl border border-line/40 bg-surface-low transition-shadow hover:shadow-md">
                                    @if ($item->photos->first())
                                        <img src="{{ $item->photos->first()->thumbUrl() }}" alt="" loading="lazy" class="aspect-[4/3] w-full object-cover transition-transform duration-300 group-hover:scale-[1.03]">
                                    @endif
                                    <span class="flex flex-1 flex-col gap-1 p-3">
                                        <span class="line-clamp-3 text-sm leading-snug text-ink">{{ $item->body }}</span>
                                        <span class="mt-auto text-xs text-ink-muted">{{ $item->user?->isAnonymized() ? 'Pengguna terhapus' : $item->user?->name }} &middot; {{ $item->created_at->locale('id')->diffForHumans() }}</span>
                                    </span>
                                </a>
                            @endforeach
                        </div>
                    @else
                        <p class="rounded-xl border border-dashed border-line/70 p-5 text-center text-sm text-ink-muted">Belum ada postingan tentang tempat ini.</p>
                    @endif
                    <a href="{{ route('posts.create', ['tempat' => $place->slug]) }}" class="mt-3 inline-flex min-h-10 items-center gap-2 rounded-xl border border-brand/30 px-4 text-sm font-bold text-brand transition-colors hover:bg-brand-soft/60">
                        <span aria-hidden="true">+</span> Buat postingan tentang tempat ini
                    </a>
                </section>

                {{-- menu --}}
                @if ($place->menuItems->isNotEmpty())
                    <section class="rounded-2xl border border-line/40 bg-white p-5">
                        <h2 class="mb-3 text-lg font-bold">Menu</h2>
                        <ul class="divide-y divide-line/30 text-sm">
                            @foreach ($place->menuItems as $item)
                                <li class="flex items-center justify-between gap-3 py-2">
                                    <span>{{ $item->name }} @if ($item->is_signature)<span class="ml-1 rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-brand">Andalan</span>@endif</span>
                                    <span class="font-medium">Rp{{ number_format($item->price, 0, ',', '.') }}</span>
                                </li>
                            @endforeach
                        </ul>
                        <p class="mt-2 text-xs text-ink-muted">Menu diperbarui {{ $place->menuItems->max('updated_at')?->translatedFormat('d M Y') }}.</p>
                    </section>
                @endif

                {{-- FC-3C · review --}}
                <section class="rounded-2xl border border-line/40 bg-white p-5" id="review">
                    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                        <h2 class="text-lg font-bold">Review</h2>
                        <div class="inline-flex overflow-hidden rounded-xl border border-line/70 text-sm" role="group" aria-label="Urutan review">
                            <a href="{{ route('places.show', $place) }}#review" class="px-3 py-1.5 py-2.5 {{ $order === 'helpful' ? 'bg-brand text-white' : 'hover:bg-surface-low' }}">Paling membantu</a>
                            <a href="{{ route('places.show', [$place, 'urut' => 'terbaru']) }}#review" class="px-3 py-1.5 py-2.5 {{ $order === 'terbaru' ? 'bg-brand text-white' : 'hover:bg-surface-low' }}">Terbaru</a>
                        </div>
                    </div>

                    @include('places.partials.review-form')

                    <div id="review-list" class="mt-5 flex flex-col gap-3"
                        x-data="{ next: @js($reviews->nextCursor()?->encode()), loading: false,
                            async more() { this.loading = true;
                                const r = await fetch('{{ route('places.reviews', $place) }}?urut={{ $order }}&cursor=' + encodeURIComponent(this.next), { headers: { Accept: 'application/json' } });
                                const j = await r.json(); this.$refs.items.insertAdjacentHTML('beforeend', j.html); this.next = j.next; this.loading = false; } }">
                        <div x-ref="items" class="flex flex-col gap-3">
                            @include('places.partials.reviews', ['reviews' => $reviews])
                        </div>
                        @if ($reviews->isEmpty())
                            <p class="rounded-xl border border-dashed border-line/70 p-6 text-center text-sm text-ink-muted" x-ref="empty">
                                Belum ada review. Jadilah yang pertama.
                            </p>
                        @endif
                        <button type="button" x-show="next" x-cloak @click="more()" :disabled="loading"
                            class="self-center rounded-xl border border-line/70 px-5 py-2 text-sm font-semibold hover:bg-surface-low">
                            <span x-text="loading ? 'Memuat…' : 'Muat lagi'"></span>
                        </button>
                    </div>
                </section>
            </div>

            <aside class="flex flex-col gap-6">
                {{-- peta --}}
                <section class="rounded-2xl border border-line/40 bg-white p-3">
                    <div id="map" data-markers="{{ json_encode($marker) }}" class="z-0 h-56 w-full overflow-hidden rounded-xl"></div>
                </section>

                {{-- jam buka per hari --}}
                <section class="rounded-2xl border border-line/40 bg-white p-5">
                    <h2 class="mb-3 text-lg font-bold">Jam buka</h2>
                    @if ($place->openingHours->isEmpty())
                        <p class="text-sm text-ink-muted">Jam buka belum tersedia.</p>
                    @else
                        <ul class="text-sm">
                            @foreach (\App\Models\Place::dayNames() as $iso => $dayName)
                                <li class="flex justify-between gap-3 py-1 {{ $iso === $todayIso ? 'font-semibold' : '' }}">
                                    <span>{{ $dayName }}</span>
                                    <span class="text-right">
                                        @forelse ($hoursByDay->get($iso, collect()) as $h)
                                            {{ \App\Models\Place::formatTime($h->opens_at) }}–{{ \App\Models\Place::formatTime($h->closes_at) }}@if (! $loop->last), @endif
                                        @empty
                                            <span class="text-ink-muted">Tutup</span>
                                        @endforelse
                                    </span>
                                </li>
                            @endforeach
                        </ul>
                        <p class="mt-2 text-xs text-ink-muted">Waktu WIB.</p>
                    @endif
                </section>

                {{-- fasilitas & info akses --}}
                <section class="rounded-2xl border border-line/40 bg-white p-5">
                    <h2 class="mb-3 text-lg font-bold">Fasilitas</h2>
                    <ul class="grid gap-1.5 text-sm">
                        @foreach ($general as $f)
                            @php($s = $f->pivot->status)
                            <li class="flex justify-between gap-3">
                                <span>{{ $f->name }}</span>
                                <span class="{{ $s === 'AVAILABLE' ? 'font-medium text-emerald-700' : ($s === 'UNAVAILABLE' ? 'text-red-600' : 'text-ink-muted') }}">{{ $facilityLabel[$s] }}</span>
                            </li>
                        @endforeach
                    </ul>
                    <h3 class="mb-2 mt-5 text-sm font-semibold">Info akses Bandung</h3>
                    <ul class="grid gap-1.5 text-sm">
                        @foreach ($access as $f)
                            @php($s = $f->pivot->status)
                            <li class="flex justify-between gap-3">
                                <span>{{ $f->name }}</span>
                                <span class="{{ $s === 'AVAILABLE' ? 'font-medium text-emerald-700' : ($s === 'UNAVAILABLE' ? 'text-ink-muted' : 'text-ink-muted') }}">{{ $accessLabel[$s] }}</span>
                            </li>
                        @endforeach
                    </ul>
                </section>

                @if ($place->suitabilities->isNotEmpty())
                    <section class="rounded-2xl border border-line/40 bg-white p-5">
                        <h2 class="mb-3 text-lg font-bold">Cocok untuk</h2>
                        <div class="flex flex-wrap gap-2">
                            @foreach ($place->suitabilities as $s)
                                <span class="rounded-full bg-amber-50 px-3 py-1 text-sm font-medium text-brand">{{ $tags[$s->tag->value] ?? $s->tag->value }} <span class="text-xs text-amber-600">({{ $s->vote_count }})</span></span>
                            @endforeach
                        </div>
                    </section>
                @endif

                {{-- sumber data (atribusi ODbL) --}}
                <p class="px-1 text-xs text-ink-muted">
                    @if ($place->isFromOsm())
                        Data &copy; <a href="https://www.openstreetmap.org/copyright" class="underline" target="_blank" rel="noopener">OpenStreetMap contributors</a> (ODbL).
                    @else
                        Ditambahkan oleh komunitas UlinKaBandung.
                    @endif
                </p>
            </aside>
        </div>

        @include('places.partials.place-modals')
    </div>
@endsection
