@extends('layouts.app')

@section('title', $place ? 'Postingan tentang '.$place->name : ($activeCategory ? 'Postingan '.$activeCategory->name : 'Postingan Komunitas'))

@section('backWidth', 'max-w-[84rem]')

@section('content')
    @php
        $viewer = auth()->user();
        $icons = ['cafe' => '☕', 'kuliner' => '🍜', 'wisata' => '⛰️', 'nongkrong' => '🛋️'];
        $baseFilter = array_filter(['tempat' => $place?->slug, 'saya' => $mine ? 1 : null]);
        $chip = 'inline-flex min-h-10 items-center gap-1.5 whitespace-nowrap rounded-full border px-3.5 text-sm font-semibold transition-colors';
        $chipOn = 'border-ink bg-ink text-white shadow-sm';
        $chipOff = 'border-line/60 bg-white text-ink-soft hover:border-brand-container/60 hover:text-brand';
        $navItem = 'flex min-h-11 items-center gap-3 rounded-xl px-3 text-sm font-semibold transition-colors';
    @endphp

    {{-- HP: satu kolom. lg: linimasa + kolom samping. xl: navigasi topik di kiri, linimasa di tengah, kolom samping di kanan. --}}
    <div class="mx-auto grid max-w-[84rem] gap-6 lg:grid-cols-[minmax(0,1fr)_20rem] xl:grid-cols-[15rem_minmax(0,42rem)_21rem] xl:justify-center">

        {{-- Navigasi topik (xl) --}}
        <nav class="hidden xl:sticky xl:top-20 xl:flex xl:flex-col xl:gap-1 xl:self-start" aria-label="Topik postingan">
            <p class="mb-1 px-3 text-[11px] font-bold uppercase tracking-wider text-ink-muted">Topik</p>
            <a href="{{ route('posts.index', $baseFilter) }}" @if (! $activeCategory) aria-current="page" @endif class="{{ $navItem }} {{ $activeCategory ? 'text-ink-soft hover:bg-white' : 'bg-white text-brand shadow-2xs ring-1 ring-line/40' }}">
                <span class="flex size-8 items-center justify-center rounded-lg bg-brand-soft" aria-hidden="true">✦</span>
                <span class="flex-1">Semua postingan</span>
                <span class="text-xs font-medium text-ink-muted">{{ number_format($totalPosts, 0, ',', '.') }}</span>
            </a>
            @foreach ($categories as $category)
                @php($on = $activeCategory?->id === $category->id)
                <a href="{{ route('posts.index', $baseFilter + ['kategori' => $category->code]) }}" @if ($on) aria-current="page" @endif class="{{ $navItem }} {{ $on ? 'bg-white text-brand shadow-2xs ring-1 ring-line/40' : 'text-ink-soft hover:bg-white' }}">
                    <span class="flex size-8 items-center justify-center rounded-lg" style="background-color: {{ $categoryColors[$category->id] ?? '#57534e' }}22;" aria-hidden="true">{{ $icons[$category->code] ?? '📍' }}</span>
                    <span class="flex-1">{{ $category->name }}</span>
                    <span class="text-xs font-medium text-ink-muted">{{ number_format($categoryCounts[$category->id] ?? 0, 0, ',', '.') }}</span>
                </a>
            @endforeach
            @auth
                <div class="my-2 border-t border-line/40"></div>
                <a href="{{ route('posts.index', ['saya' => 1]) }}" @if ($mine) aria-current="page" @endif class="{{ $navItem }} {{ $mine ? 'bg-white text-brand shadow-2xs ring-1 ring-line/40' : 'text-ink-soft hover:bg-white' }}">
                    <x-user-avatar :user="$viewer" size="size-8" text="text-xs" />
                    <span class="flex-1">Postingan saya</span>
                </a>
                <a href="{{ route('posts.create') }}" class="mt-2 inline-flex min-h-11 items-center justify-center gap-2 rounded-xl bg-brand px-4 text-sm font-bold text-white shadow-sm transition-colors hover:bg-brand-strong">
                    <span aria-hidden="true" class="text-lg leading-none">+</span> Tulis postingan
                </a>
            @endauth
        </nav>

        {{-- Linimasa --}}
        <div class="flex min-w-0 flex-col gap-4" x-data="kabarFeed({ next: @js($posts->nextPageUrl()) })">
            <header class="flex items-start justify-between gap-3">
                <div class="flex min-w-0 items-start gap-3">
                    <span class="hidden size-11 shrink-0 items-center justify-center rounded-xl bg-brand-soft text-brand sm:flex" aria-hidden="true">
                        <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M7 8h10M7 12h10M7 16h6"/></svg>
                    </span>
                    <div class="min-w-0">
                        <h1 class="flex flex-wrap items-center gap-2 text-2xl font-extrabold md:text-3xl">
                            Postingan Komunitas
                            @guest<span class="rounded-full bg-surface-container px-2.5 py-0.5 text-xs font-semibold text-ink-soft">Mode tamu</span>@endguest
                        </h1>
                        <p class="mt-0.5 text-sm text-ink-soft">
                            @if ($place)
                                Postingan tentang <a href="{{ route('places.show', $place) }}" class="font-semibold text-brand hover:underline">{{ $place->name }}</a>.
                            @elseif ($mine)
                                Postingan yang Anda bagikan.
                            @else
                                Cerita, foto, dan pengalaman wargi seputar tempat main di Bandung.
                            @endif
                        </p>
                    </div>
                </div>
                @auth
                    <a href="{{ route('posts.create', array_filter(['tempat' => $place?->slug])) }}" class="hidden min-h-11 shrink-0 items-center gap-2 rounded-xl bg-brand px-4 text-sm font-bold text-white shadow-sm transition-colors hover:bg-brand-strong lg:inline-flex xl:hidden">
                        <span aria-hidden="true" class="text-lg leading-none">+</span> Tulis postingan
                    </a>
                @endauth
            </header>

            @guest
                {{-- Mode tamu: bisa membaca semuanya, aksi terkunci. "Nanti saja" menyembunyikan sapaan selama sesi ini. --}}
                <section x-data="{ shown: true,
                        init() { try { this.shown = sessionStorage.getItem('ulin.kabar.guest') !== 'tutup'; } catch (e) { /* penyimpanan diblokir */ } },
                        later() { this.shown = false; try { sessionStorage.setItem('ulin.kabar.guest', 'tutup'); } catch (e) { /* abaikan */ } } }"
                    x-show="shown" x-transition
                    class="relative overflow-hidden rounded-2xl border border-amber-200/70 bg-gradient-to-br from-brand-soft via-white to-white p-4 shadow-2xs sm:p-5">
                    <span class="inline-flex items-center gap-1.5 rounded-md bg-amber-100 px-2 py-1 text-[11px] font-bold uppercase tracking-wide text-brand-container">👋 Selamat datang</span>
                    <h2 class="mt-2 text-lg font-bold">Anda membaca sebagai tamu</h2>
                    <p class="mt-1 text-sm leading-relaxed text-ink-soft">Buat akun gratis untuk menyukai, berkomentar, menyimpan tempat, dan membagikan cerita sudut Bandung favorit Anda.</p>
                    <div class="mt-3 flex flex-wrap items-center gap-2">
                        <a href="{{ route('register') }}" class="inline-flex min-h-11 items-center gap-1.5 rounded-xl bg-brand px-5 text-sm font-bold text-white shadow-sm transition-colors hover:bg-brand-strong">Daftar gratis</a>
                        <a href="{{ route('login', ['next' => '/kabar']) }}" class="inline-flex min-h-11 items-center rounded-xl border border-line/70 bg-white px-5 text-sm font-semibold text-ink transition-colors hover:bg-surface-low">Masuk</a>
                        <button type="button" @click="later()" class="min-h-11 px-2 text-sm font-semibold text-ink-muted hover:text-ink">Nanti saja</button>
                    </div>
                </section>
            @endguest

            {{-- Topik (di bawah xl): chip turun baris agar semua kategori terlihat tanpa digeser --}}
            <nav class="flex flex-wrap gap-2 xl:hidden" aria-label="Topik postingan">
                <a href="{{ route('posts.index', $baseFilter) }}" @if (! $activeCategory) aria-current="page" @endif class="{{ $chip }} {{ $activeCategory ? $chipOff : $chipOn }}">Semua</a>
                @foreach ($categories as $category)
                    @php($on = $activeCategory?->id === $category->id)
                    <a href="{{ route('posts.index', $baseFilter + ['kategori' => $category->code]) }}" @if ($on) aria-current="page" @endif class="{{ $chip }} {{ $on ? $chipOn : $chipOff }}">
                        <span aria-hidden="true">{{ $icons[$category->code] ?? '📍' }}</span>{{ $category->name }}
                    </a>
                @endforeach
                @auth
                    <a href="{{ route('posts.index', $mine ? [] : ['saya' => 1]) }}" @if ($mine) aria-current="page" @endif class="{{ $chip }} {{ $mine ? $chipOn : $chipOff }}">Postingan saya</a>
                @endauth
            </nav>

            @if ($place || $mine)
                <div class="flex flex-wrap items-center gap-2 text-xs">
                    <span class="font-semibold text-ink-muted">Filter:</span>
                    @if ($place)
                        <a href="{{ route('posts.index', array_filter(['kategori' => $activeCategory?->code, 'saya' => $mine ? 1 : null])) }}" class="inline-flex min-h-9 items-center gap-1.5 rounded-full bg-ink px-3 font-semibold text-white hover:bg-brand-strong" aria-label="Hapus filter tempat {{ $place->name }}">📍 {{ $place->name }} <span aria-hidden="true">&times;</span></a>
                    @endif
                    @if ($mine)
                        <a href="{{ route('posts.index', array_filter(['kategori' => $activeCategory?->code, 'tempat' => $place?->slug])) }}" class="inline-flex min-h-9 items-center gap-1.5 rounded-full bg-ink px-3 font-semibold text-white hover:bg-brand-strong" aria-label="Hapus filter postingan saya">Postingan saya <span aria-hidden="true">&times;</span></a>
                    @endif
                </div>
            @endif

            @auth
                {{-- Ajakan menulis --}}
                <a href="{{ route('posts.create', array_filter(['tempat' => $place?->slug])) }}" class="flex items-center gap-3 rounded-2xl border border-line/40 bg-white p-3 shadow-2xs transition-shadow hover:shadow-md sm:p-4">
                    <x-user-avatar :user="$viewer" size="size-10" />
                    <span class="flex h-11 min-w-0 flex-1 items-center truncate rounded-full bg-surface-low px-4 text-sm text-ink-muted">Bagikan cerita sudut Bandung hari ini…</span>
                    <span class="flex size-11 shrink-0 items-center justify-center rounded-full bg-brand-soft text-brand" aria-hidden="true">
                        <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="9" cy="11" r="2"/><path d="m21 16-5-5-8 8"/></svg>
                    </span>
                    <span class="sr-only">Tulis postingan</span>
                </a>
            @endauth

            @if ($posts->isEmpty())
                <section class="flex flex-col items-center gap-3 rounded-2xl border border-line/40 bg-white px-5 py-12 text-center shadow-2xs">
                    <span class="flex size-16 items-center justify-center rounded-full bg-brand-soft text-3xl" aria-hidden="true">📰</span>
                    <h2 class="text-lg font-bold">{{ $mine ? 'Anda belum membagikan postingan' : 'Belum ada postingan di sini' }}</h2>
                    <p class="max-w-sm text-sm text-ink-soft">Jadilah yang pertama berbagi cerita dan foto tentang {{ $place?->name ?? ($activeCategory ? mb_strtolower($activeCategory->name) : 'tempat main') }} di Bandung.</p>
                    @auth
                        <a href="{{ route('posts.create', array_filter(['tempat' => $place?->slug])) }}" class="mt-1 inline-flex min-h-11 items-center rounded-xl bg-brand px-5 text-sm font-bold text-white hover:bg-brand-strong">Tulis postingan pertama</a>
                    @else
                        <a href="{{ route('login', ['next' => '/kabar/tulis']) }}" class="mt-1 inline-flex min-h-11 items-center rounded-xl bg-brand px-5 text-sm font-bold text-white hover:bg-brand-strong">Masuk untuk menulis</a>
                    @endauth
                    @if ($activeCategory || $place || $mine)
                        <a href="{{ route('posts.index') }}" class="text-sm font-semibold text-brand hover:underline">Lihat semua postingan</a>
                    @endif
                </section>
            @else
                <div id="feed-items" x-ref="items" class="flex flex-col gap-4">
                    @foreach ($posts as $post)
                        @include('kabar.partials.post-card', ['post' => $post])
                    @endforeach
                </div>

                <div x-ref="sentinel" data-feed-next="{{ $posts->nextPageUrl() }}" class="flex flex-col items-center gap-2 py-4 text-center">
                    <p x-show="loading" x-cloak class="flex items-center gap-2 text-sm text-ink-muted" role="status">
                        <span class="size-4 animate-spin rounded-full border-2 border-brand border-t-transparent" aria-hidden="true"></span> Memuat postingan…
                    </p>
                    <p x-show="failed" x-cloak class="text-sm text-red-700">Postingan berikutnya gagal dimuat.</p>
                    @if ($posts->nextPageUrl())
                        <a href="{{ $posts->nextPageUrl() }}" x-show="next && !loading" @click.prevent="more()"
                            class="inline-flex min-h-11 items-center rounded-xl border border-line/70 bg-white px-5 text-sm font-semibold text-ink shadow-2xs transition-colors hover:bg-surface-low">Muat postingan lainnya</a>
                    @endif
                    <p x-show="!next" @if ($posts->nextPageUrl()) x-cloak @endif class="flex flex-col items-center gap-1 text-sm text-ink-muted">
                        <span class="flex size-10 items-center justify-center rounded-full bg-surface-container text-open" aria-hidden="true">✓</span>
                        Anda sudah membaca semua postingan terbaru.
                    </p>
                </div>
            @endif
        </div>

        {{-- Kolom samping --}}
        <aside class="hidden flex-col gap-4 lg:sticky lg:top-20 lg:flex lg:self-start">
            @include('kabar.partials.sidebar')
        </aside>
    </div>

    @auth
        {{-- Tombol tulis mengambang di HP/tablet, di atas navigasi bawah --}}
        <a href="{{ route('posts.create', array_filter(['tempat' => $place?->slug])) }}"
            class="fixed bottom-[calc(4.25rem+env(safe-area-inset-bottom))] right-4 z-30 inline-flex h-12 items-center gap-2 rounded-full bg-brand pl-4 pr-5 text-sm font-bold text-white shadow-xl shadow-brand/30 transition-transform active:scale-95 lg:hidden">
            <span class="text-xl leading-none" aria-hidden="true">+</span> Tulis postingan
        </a>
        @include('kabar.partials.report-modal')
    @endauth
@endsection
