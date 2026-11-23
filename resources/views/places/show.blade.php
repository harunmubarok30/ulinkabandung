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
    @endphp

    <div class="flex flex-col gap-6"
        x-data="placePage({ favorited: {{ $isFavorite ? 'true' : 'false' }}, favoriteUrl: '{{ route('favorites.toggle', $place) }}', loginUrl: '{{ route('login', ['next' => '/tempat/'.$place->slug]) }}', authed: {{ auth()->check() ? 'true' : 'false' }} })">

        <a href="{{ $backUrl }}" class="inline-block text-sm text-stone-500 hover:underline pointer-coarse:py-3">&larr; Kembali</a>

        {{-- FC-3A · kepala: nama, rating, status buka, harga, aksi --}}
        <section class="rounded-xl border border-stone-200 bg-white p-5 sm:p-6">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div class="min-w-0">
                    <h1 class="text-2xl font-bold leading-tight sm:text-3xl">{{ $place->name }}</h1>
                    <p class="mt-1 text-sm text-stone-500">{{ $place->category->name }} &middot; {{ $place->district->name }}</p>
                    @if ($place->address)
                        <p class="mt-2 text-sm text-stone-700">{{ $place->address }}</p>
                    @endif
                </div>
                <div class="rounded-xl bg-amber-50 px-4 py-2 text-center">
                    @if ($avg !== null)
                        <p class="text-2xl font-bold text-amber-700">★ {{ number_format($avg, 1, ',', '.') }}</p>
                        <p class="text-xs text-amber-700" id="review-summary">{{ $place->review_count }} review</p>
                    @else
                        <p class="text-sm font-semibold text-amber-700" id="review-summary">Belum ada review</p>
                    @endif
                </div>
            </div>

            <dl class="mt-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wide text-stone-500">Jam buka</dt>
                    <dd class="mt-1 text-sm">
                        @if ($status)
                            <span class="font-semibold {{ $status['open'] ? 'text-emerald-700' : 'text-stone-600' }}">{{ $status['open'] ? '● ' : '○ ' }}{{ $status['label'] }}</span>
                        @else
                            <span class="text-stone-500">Jam buka belum tersedia.</span>
                            <button type="button" @click="openReport()" class="text-amber-700 underline">Bantu laporkan info</button>
                        @endif
                    </dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wide text-stone-500">Kisaran harga</dt>
                    <dd class="mt-1 text-sm">
                        @if ($place->price)
                            <span class="font-semibold">{{ $place->price->formatted() }}</span>
                            <span class="text-stone-500">· diperbarui {{ $place->price->updated_at->translatedFormat('d M Y') }}</span>
                            @if ($place->price->needsRefresh())
                                <span class="ml-1 rounded-full bg-stone-100 px-2 py-0.5 text-xs font-semibold text-stone-600">Perlu diperbarui</span>
                            @endif
                        @elseif ($place->price_from)
                            <x-price-badge :amount="$place->price_from" :estimated="true" :votes="$place->price_votes" class="text-sm" />
                            <span class="mt-1 block text-xs text-stone-500">Perkiraan dari {{ $place->price_votes }} pengunjung. Harga resmi belum diisi pemilik.</span>
                        @else
                            <span class="text-stone-500">Harga belum tersedia.</span>
                        @endif
                    </dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wide text-stone-500">Koneksi Wi-Fi</dt>
                    <dd class="mt-1 text-sm">
                        @if ($place->wifi_speed)
                            <x-wifi-badge :speed="$place->wifi_speed" class="text-sm" />
                            <span class="mt-1 block text-xs text-stone-500">{{ $place->wifi_speed->hint() }} &middot; menurut {{ $place->wifi_votes }} pengunjung</span>
                        @else
                            <span class="text-stone-500">Belum ada penilaian. Nilai Wi-Fi-nya saat menulis review.</span>
                        @endif
                    </dd>
                </div>
            </dl>

            {{-- FC-3D · aksi tempat --}}
            <div class="mt-5 flex flex-wrap gap-2">
                <a href="{{ $place->directionsUrl() }}" target="_blank" rel="noopener"
                    class="rounded-lg bg-stone-900 px-4 py-2 text-sm font-semibold text-white hover:bg-stone-700">Petunjuk arah</a>
                <button type="button" @click="toggleFavorite()" :disabled="busy"
                    class="rounded-lg border border-stone-300 px-4 py-2 text-sm font-semibold hover:bg-stone-50">
                    <span x-text="favorited ? '♥ Tersimpan di favorit' : '♡ Simpan favorit'"></span>
                </button>
                <button type="button" @click="openReport()" class="rounded-lg border border-stone-300 px-4 py-2 text-sm font-semibold hover:bg-stone-50">Laporkan info</button>
                @if ($isOwner)
                    <a href="{{ route('owner.places.edit', $place) }}" class="rounded-lg border border-amber-400 bg-amber-50 px-4 py-2 text-sm font-semibold text-amber-800 hover:bg-amber-100">Kelola tempat ini</a>
                @elseif ($claim?->status->value === 'PENDING')
                    <span class="rounded-lg bg-stone-100 px-4 py-2 text-sm text-stone-600">Klaim pemilik menunggu verifikasi</span>
                @else
                    <button type="button" @click="openClaim()" class="rounded-lg border border-stone-300 px-4 py-2 text-sm hover:bg-stone-50">Saya pemilik tempat ini</button>
                @endif
            </div>
            <p x-show="favoriteError" x-cloak x-text="favoriteError" role="alert" class="mt-2 text-sm text-red-700"></p>
        </section>

        <div class="grid gap-6 lg:grid-cols-3">
            <div class="flex flex-col gap-6 lg:col-span-2">
                {{-- FC-3B · foto pengunjung --}}
                <section class="rounded-xl border border-stone-200 bg-white p-5">
                    <h2 class="mb-3 text-lg font-semibold">Foto pengunjung</h2>
                    @if ($place->photos->isNotEmpty())
                        <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                            @foreach ($place->photos as $photo)
                                <a href="{{ $photo->url() }}" target="_blank" rel="noopener" class="block aspect-square overflow-hidden rounded-lg bg-stone-100">
                                    <img src="{{ $photo->thumbUrl() }}" alt="Foto {{ $place->name }} dari pengunjung" loading="lazy" class="size-full object-cover">
                                </a>
                            @endforeach
                        </div>
                    @else
                        <p class="rounded-lg border border-dashed border-stone-300 p-6 text-center text-sm text-stone-500">
                            Belum ada foto. Sudah pernah ke sini? Lampirkan foto saat menulis review.
                        </p>
                    @endif
                </section>

                {{-- menu --}}
                @if ($place->menuItems->isNotEmpty())
                    <section class="rounded-xl border border-stone-200 bg-white p-5">
                        <h2 class="mb-3 text-lg font-semibold">Menu</h2>
                        <ul class="divide-y divide-stone-100 text-sm">
                            @foreach ($place->menuItems as $item)
                                <li class="flex items-center justify-between gap-3 py-2">
                                    <span>{{ $item->name }} @if ($item->is_signature)<span class="ml-1 rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-700">Andalan</span>@endif</span>
                                    <span class="font-medium">Rp{{ number_format($item->price, 0, ',', '.') }}</span>
                                </li>
                            @endforeach
                        </ul>
                        <p class="mt-2 text-xs text-stone-500">Menu diperbarui {{ $place->menuItems->max('updated_at')?->translatedFormat('d M Y') }}.</p>
                    </section>
                @endif

                {{-- FC-3C · review --}}
                <section class="rounded-xl border border-stone-200 bg-white p-5" id="review">
                    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                        <h2 class="text-lg font-semibold">Review</h2>
                        <div class="inline-flex overflow-hidden rounded-lg border border-stone-300 text-sm" role="group" aria-label="Urutan review">
                            <a href="{{ route('places.show', $place) }}#review" class="px-3 py-1.5 pointer-coarse:py-3 {{ $order === 'helpful' ? 'bg-stone-900 text-white' : 'hover:bg-stone-50' }}">Paling membantu</a>
                            <a href="{{ route('places.show', [$place, 'urut' => 'terbaru']) }}#review" class="px-3 py-1.5 pointer-coarse:py-3 {{ $order === 'terbaru' ? 'bg-stone-900 text-white' : 'hover:bg-stone-50' }}">Terbaru</a>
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
                            <p class="rounded-lg border border-dashed border-stone-300 p-6 text-center text-sm text-stone-500" x-ref="empty">
                                Belum ada review. Jadilah yang pertama.
                            </p>
                        @endif
                        <button type="button" x-show="next" x-cloak @click="more()" :disabled="loading"
                            class="self-center rounded-lg border border-stone-300 px-5 py-2 text-sm font-semibold hover:bg-stone-50">
                            <span x-text="loading ? 'Memuat…' : 'Muat lagi'"></span>
                        </button>
                    </div>
                </section>
            </div>

            <aside class="flex flex-col gap-6">
                {{-- peta --}}
                <section class="rounded-xl border border-stone-200 bg-white p-3">
                    <div id="map" data-markers="{{ json_encode($marker) }}" class="z-0 h-56 w-full overflow-hidden rounded-lg"></div>
                </section>

                {{-- jam buka per hari --}}
                <section class="rounded-xl border border-stone-200 bg-white p-5">
                    <h2 class="mb-3 text-lg font-semibold">Jam buka</h2>
                    @if ($place->openingHours->isEmpty())
                        <p class="text-sm text-stone-500">Jam buka belum tersedia.</p>
                    @else
                        <ul class="text-sm">
                            @foreach (\App\Models\Place::dayNames() as $iso => $dayName)
                                <li class="flex justify-between gap-3 py-1 {{ $iso === $todayIso ? 'font-semibold' : '' }}">
                                    <span>{{ $dayName }}</span>
                                    <span class="text-right">
                                        @forelse ($hoursByDay->get($iso, collect()) as $h)
                                            {{ \App\Models\Place::formatTime($h->opens_at) }}–{{ \App\Models\Place::formatTime($h->closes_at) }}@if (! $loop->last), @endif
                                        @empty
                                            <span class="text-stone-400">Tutup</span>
                                        @endforelse
                                    </span>
                                </li>
                            @endforeach
                        </ul>
                        <p class="mt-2 text-xs text-stone-500">Waktu WIB.</p>
                    @endif
                </section>

                {{-- fasilitas & info akses --}}
                <section class="rounded-xl border border-stone-200 bg-white p-5">
                    <h2 class="mb-3 text-lg font-semibold">Fasilitas</h2>
                    <ul class="grid gap-1.5 text-sm">
                        @foreach ($general as $f)
                            @php($s = $f->pivot->status)
                            <li class="flex justify-between gap-3">
                                <span>{{ $f->name }}</span>
                                <span class="{{ $s === 'AVAILABLE' ? 'font-medium text-emerald-700' : ($s === 'UNAVAILABLE' ? 'text-red-600' : 'text-stone-400') }}">{{ $facilityLabel[$s] }}</span>
                            </li>
                        @endforeach
                    </ul>
                    <h3 class="mb-2 mt-5 text-sm font-semibold">Info akses Bandung</h3>
                    <ul class="grid gap-1.5 text-sm">
                        @foreach ($access as $f)
                            @php($s = $f->pivot->status)
                            <li class="flex justify-between gap-3">
                                <span>{{ $f->name }}</span>
                                <span class="{{ $s === 'AVAILABLE' ? 'font-medium text-emerald-700' : ($s === 'UNAVAILABLE' ? 'text-stone-500' : 'text-stone-400') }}">{{ $accessLabel[$s] }}</span>
                            </li>
                        @endforeach
                    </ul>
                </section>

                @if ($place->suitabilities->isNotEmpty())
                    <section class="rounded-xl border border-stone-200 bg-white p-5">
                        <h2 class="mb-3 text-lg font-semibold">Cocok untuk</h2>
                        <div class="flex flex-wrap gap-2">
                            @foreach ($place->suitabilities as $s)
                                <span class="rounded-full bg-amber-50 px-3 py-1 text-sm font-medium text-amber-800">{{ $tags[$s->tag->value] ?? $s->tag->value }} <span class="text-xs text-amber-600">({{ $s->vote_count }})</span></span>
                            @endforeach
                        </div>
                    </section>
                @endif

                {{-- sumber data (atribusi ODbL) --}}
                <p class="px-1 text-xs text-stone-500">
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
