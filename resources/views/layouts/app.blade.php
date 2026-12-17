<!DOCTYPE html>
<html lang="id" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'UlinKaBandung') &middot; Cari tempat main di Bandung</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="48x48">
    <link rel="icon" href="{{ asset('images/logo.svg') }}" type="image/svg+xml">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    @endif
    @stack('head')
</head>
@php($showBottomNav = ! request()->routeIs('admin.*'))
@php($unseenDecisions = auth()->user()?->unseenSubmissionDecisions() ?? 0)
<body class="flex min-h-full flex-col bg-surface text-ink antialiased selection:bg-amber-100 selection:text-amber-900 {{ $showBottomNav ? 'pb-[calc(3.5rem+env(safe-area-inset-bottom))] lg:pb-0' : '' }}">
    <header class="sticky top-0 z-30 border-b border-line/40 bg-surface/90 backdrop-blur-md">
        <div class="mx-auto flex max-w-[100rem] items-center justify-between gap-3 px-4 py-2 sm:px-6 lg:px-10">
            <a href="{{ route('home') }}" class="group inline-flex min-h-11 items-center gap-2">
                <img src="{{ asset('images/logo.svg') }}" alt="" width="40" height="40" class="size-10 shrink-0">
                <span class="font-heading text-lg font-bold tracking-tight min-[380px]:text-xl text-ink transition-colors group-hover:text-brand">Ulin<span class="text-brand-container">KaBandung</span></span>
            </a>

            <nav class="flex items-center gap-1 text-sm font-medium sm:gap-2">
                {{-- Di bawah 1024 px menu ini digantikan navigasi bawah (Beranda, Jelajah, Komunitas, Tersimpan, Akun); Usulkan ada di menu akun. --}}
                @foreach ([['home', 'Beranda', 'home'], ['explore', 'Jelajah', 'explore'], ['posts.index', '<span class="hidden xl:inline">Postingan </span>Komunitas', ['posts.index', 'posts.show', 'posts.create']], ['submissions.create', 'Usulkan<span class="hidden xl:inline"> tempat</span>', 'submissions.create']] as [$navRoute, $navLabel, $navActive])
                    <a href="{{ route($navRoute) }}" @if (request()->routeIs($navActive)) aria-current="page" @endif
                        class="hidden whitespace-nowrap rounded-full px-3.5 py-1.5 transition-colors lg:inline {{ request()->routeIs($navActive) ? 'border border-amber-200/60 bg-amber-100/70 font-semibold text-brand' : 'text-ink-soft hover:bg-white/60 hover:text-ink' }}">{!! $navLabel !!}</a>
                @endforeach

                {{-- Khusus ADMIN: pintasan ke panel admin (dashboard, data master, pengguna, moderasi, audit log). --}}
                @if (auth()->user()?->isAdmin())
                    @php($adminActive = request()->routeIs('admin.*', 'moderation.*', 'queue.*', 'posts.moderation.*'))
                    <a href="{{ route('admin.dashboard') }}" @if ($adminActive) aria-current="page" @endif
                        class="hidden items-center gap-1.5 whitespace-nowrap rounded-full px-3.5 py-1.5 transition-colors lg:inline-flex {{ $adminActive ? 'border border-amber-200/60 bg-amber-100/70 font-semibold text-brand' : 'text-ink-soft hover:bg-white/60 hover:text-ink' }}">
                        <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3 4 6v6c0 4.5 3.4 8.3 8 9 4.6-.7 8-4.5 8-9V6l-8-3Z"/></svg>
                        Panel admin
                    </a>
                @endif

                {{-- Khusus Pemilik Tempat. Di bawah 1280 px tautan ini ada di menu akun agar navbar tidak meluap. --}}
                @if (auth()->user()?->isPlaceOwner())
                    {{-- Bentuk @php(...) satu baris: file ini sudah memakainya, dan Blade tidak bisa mencampurnya dengan blok @php. --}}
                    @php($ownerOpenReports = \App\Models\ModerationCase::where('status', \App\Enums\CaseStatus::OPEN->value)->whereNull('owner_reporter_id')->whereHas('review.place.ownerships', fn ($q) => $q->where('user_id', auth()->id())->where('status', \App\Enums\OwnershipStatus::VERIFIED->value))->count())
                    <a href="{{ route('owner.dashboard') }}" @if (request()->routeIs('owner.dashboard')) aria-current="page" @endif
                        class="hidden whitespace-nowrap rounded-full px-3.5 py-1.5 transition-colors xl:inline-flex {{ request()->routeIs('owner.dashboard') ? 'border border-amber-200/60 bg-amber-100/70 font-semibold text-brand' : 'text-ink-soft hover:bg-white/60 hover:text-ink' }}">Tempat saya</a>
                    <a href="{{ route('moderation.index') }}" @if (request()->routeIs('moderation.*')) aria-current="page" @endif
                        class="hidden items-center gap-1.5 whitespace-nowrap rounded-full px-3.5 py-1.5 transition-colors xl:inline-flex {{ request()->routeIs('moderation.*') ? 'border border-amber-200/60 bg-amber-100/70 font-semibold text-brand' : 'text-ink-soft hover:bg-white/60 hover:text-ink' }}">
                        Laporan penilaian
                        @if ($ownerOpenReports > 0)
                            <span class="rounded-full bg-amber-500 px-1.5 text-xs font-semibold text-white" aria-label="{{ $ownerOpenReports }} laporan terbuka">{{ $ownerOpenReports }}</span>
                        @endif
                    </a>
                @endif

                @auth
                    <div class="relative" x-data="{ open: false }" @keydown.escape.window="open = false" @click.outside="open = false">
                        {{-- Label "Menu" (HP) dan panah bawah memberi tanda bahwa tombol ini membuka menu akun. --}}
                        <button type="button" @click="open = !open" :aria-expanded="open" aria-haspopup="menu" aria-controls="menu-akun"
                            aria-label="Menu akun {{ auth()->user()->name }}"
                            class="flex items-center gap-2 rounded-full border border-line/70 bg-white py-1 pl-1 pr-2.5 shadow-sm transition-all hover:border-brand-container/50"
                            :class="open ? 'border-brand-container ring-2 ring-brand-container/20' : ''">
                            @if (auth()->user()->avatar_url)
                                <img src="{{ auth()->user()->avatar_url }}" alt="" referrerpolicy="no-referrer" class="size-8 rounded-full object-cover">
                            @else
                                <span class="flex size-8 items-center justify-center rounded-full bg-brand-container text-sm font-bold text-white">
                                    {{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}
                                </span>
                            @endif
                            <span class="hidden max-w-32 truncate text-sm font-medium sm:inline">{{ auth()->user()->name }}</span>
                            @if ($unseenDecisions > 0)
                                <span class="size-2.5 rounded-full bg-brand ring-2 ring-white" title="{{ $unseenDecisions }} keputusan usulan baru"></span>
                                <span class="sr-only">{{ $unseenDecisions }} keputusan usulan baru</span>
                            @endif
                            <span class="text-sm font-semibold sm:hidden" aria-hidden="true">Menu</span>
                            <svg class="size-4 text-stone-500 transition-transform duration-200" :class="open ? 'rotate-180' : ''" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                        </button>
                        <div id="menu-akun" x-show="open" x-cloak x-transition
                            class="absolute right-0 mt-2 w-56 overflow-hidden rounded-2xl border border-line/60 bg-white py-1 shadow-lg">
                            <a href="{{ route('submissions.create') }}" class="flex items-center gap-2 px-4 py-2 text-sm font-semibold text-brand hover:bg-surface-low lg:hidden"><span aria-hidden="true">+</span> Usulkan tempat</a>
                            <a href="{{ route('posts.index', ['saya' => 1]) }}" class="block px-4 py-2 text-sm hover:bg-surface-low">Postingan saya</a>
                            <a href="{{ route('favorites.index') }}" class="block px-4 py-2 text-sm hover:bg-surface-low">Tersimpan &amp; koleksi</a>
                            <a href="{{ route('submissions.index') }}" class="flex items-center justify-between px-4 py-2 text-sm hover:bg-surface-low">Usulan saya
                                @if ($unseenDecisions > 0)<span class="rounded-full bg-brand px-1.5 text-xs font-semibold text-white" aria-label="{{ $unseenDecisions }} keputusan usulan baru">{{ $unseenDecisions }}</span>@endif
                            </a>
                            <a href="{{ route('account.show') }}" class="block px-4 py-2 text-sm hover:bg-surface-low">Akun</a>
                            <a href="{{ route('help') }}" class="block px-4 py-2 text-sm hover:bg-surface-low">Bantuan &amp; FAQ</a>
                            @if (auth()->user()->isPlaceOwner())
                                <div class="my-1 border-t border-stone-100 xl:hidden"></div>
                                <a href="{{ route('owner.dashboard') }}" class="block px-4 py-2 text-sm font-semibold hover:bg-surface-low xl:hidden">Tempat saya</a>
                                <a href="{{ route('moderation.index') }}" class="block px-4 py-2 text-sm hover:bg-surface-low xl:hidden">Laporan Penilaian Tempat</a>
                            @endif
                            @if (auth()->user()->isAdmin())
                                <div class="my-1 border-t border-stone-100"></div>
                                <a href="{{ route('moderation.index') }}" class="block px-4 py-2 text-sm hover:bg-surface-low">Laporan Penilaian Tempat</a>
                                <a href="{{ route('queue.index') }}" class="block px-4 py-2 text-sm hover:bg-surface-low">Antrean tempat</a>
                                @php($openPostReports = \App\Models\PostReport::open()->count())
                                <a href="{{ route('posts.moderation.index') }}" class="flex items-center justify-between px-4 py-2 text-sm hover:bg-surface-low">Laporan Postingan Komunitas
                                    @if ($openPostReports > 0)<span class="rounded-full bg-amber-500 px-1.5 text-xs font-semibold text-white" aria-label="{{ $openPostReports }} laporan postingan terbuka">{{ $openPostReports }}</span>@endif
                                </a>
                            @endif
                            @if (auth()->user()->isAdmin())
                                <a href="{{ route('admin.dashboard') }}" class="block px-4 py-2 text-sm font-semibold hover:bg-surface-low">Panel admin</a>
                            @endif
                            <div class="my-1 border-t border-stone-100"></div>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit" class="block w-full px-4 py-2 text-left text-sm text-red-700 hover:bg-red-50">Keluar</button>
                            </form>
                        </div>
                    </div>
                @else
                    <a href="{{ route('help') }}" @if (request()->routeIs('help')) aria-current="page" @endif class="hidden size-10 items-center justify-center rounded-full text-ink-soft transition-colors hover:bg-white/60 hover:text-brand sm:inline-flex" aria-label="Bantuan & FAQ" title="Bantuan & FAQ">
                        <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M9.5 9.5a2.5 2.5 0 1 1 3.5 2.3c-.6.3-1 .9-1 1.6v.6M12 17h.01"/></svg>
                    </a>
                    <a href="{{ route('register') }}" class="inline-flex min-h-10 items-center rounded-full px-2.5 py-1.5 text-ink-soft sm:px-3.5 transition-colors hover:bg-white/60 hover:text-ink">Daftar</a>
                    <a href="{{ route('login', ['next' => '/'.ltrim(request()->path(), '/')]) }}"
                        class="inline-flex min-h-10 items-center gap-2 rounded-full bg-brand px-4 py-1.5 sm:px-5 font-bold text-white shadow-sm transition-colors hover:bg-brand-strong">
                        Masuk
                    </a>
                @endauth
            </nav>
        </div>
    </header>

    {{-- Halaman ber-@section('fullbleed') (peta Jelajah) memakai seluruh lebar layar; halaman lain dibatasi 1600px agar nyaman dibaca. --}}
    <main class="{{ View::hasSection('fullbleed') ? 'w-full flex-1' : 'mx-auto w-full max-w-[100rem] flex-1 px-4 py-7 sm:px-6 lg:px-10' }}">
        {{-- Tombol Kembali di setiap halaman kecuali Beranda; halaman dengan kolom tengah menyelaraskannya lewat @section('backWidth'). Jelajah memasangnya sendiri di atas peta. --}}
        @php($backHref = View::hasSection('fullbleed') ? null : \App\Support\BackLink::for(request()))
        @if ($backHref)
            <div class="mx-auto -mt-3 mb-3 flex w-full {{ View::yieldContent('backWidth') }}">
                <x-back-link :href="$backHref" />
            </div>
        @endif
        @if (session('status'))
            <div role="status" class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('status') }}</div>
        @endif
        @if (session('error'))
            <div role="alert" class="mb-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ session('error') }}</div>
        @endif
        @if ($errors->any())
            <div role="alert" class="mb-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                <p class="font-semibold">Periksa kembali isian Anda:</p>
                <ul class="mt-1 list-inside list-disc">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @yield('content')
    </main>

    <footer class="mt-8 border-t border-line/40 bg-surface">
        <div class="mx-auto flex max-w-[100rem] flex-col items-center justify-between gap-3 px-4 py-8 sm:px-6 lg:px-10 text-xs text-ink-muted sm:flex-row lg:px-8">
            <p class="flex flex-wrap items-center justify-center gap-x-2 font-medium">
                <span class="font-bold text-ink">UlinKaBandung</span>
                <span>&mdash; Teman cari tempat ngopi, makan, dan jalan-jalan di Bandung &copy; {{ date('Y') }}</span>
                <a href="{{ route('help') }}" class="inline-flex min-h-9 items-center font-semibold text-brand hover:underline">Bantuan &amp; FAQ</a>
                <a href="{{ route('privacy') }}" class="inline-flex min-h-9 items-center hover:text-brand hover:underline">Privasi</a>
                <a href="{{ route('terms') }}" class="inline-flex min-h-9 items-center hover:text-brand hover:underline">Syarat</a>
            </p>
            <p class="text-center sm:text-right">
                Peta: &copy;
                <a href="https://www.openstreetmap.org/copyright" class="underline hover:text-brand" target="_blank" rel="noopener">OpenStreetMap contributors</a> (ODbL).
            </p>
        </div>
    </footer>

    @include('layouts.partials.page-loader')

    {{-- Notifikasi singkat (toast) untuk aksi tanpa pindah halaman, mis. suka, simpan, laporan (resources/js/kabar.js). --}}
    <div x-data="toaster()" @toast.window="push($event.detail)" aria-live="polite"
        class="pointer-events-none fixed inset-x-0 bottom-[calc(4.5rem+env(safe-area-inset-bottom))] z-[1200] flex flex-col items-center gap-2 px-4 lg:bottom-6">
        <template x-for="item in items" :key="item.id">
            <p x-transition:enter="transition duration-200 ease-out" x-transition:enter-start="translate-y-2 opacity-0" x-transition:leave="transition duration-150" x-transition:leave-end="opacity-0"
                class="pointer-events-auto max-w-sm rounded-xl px-4 py-2.5 text-sm font-semibold shadow-lg"
                :class="item.tone === 'error' ? 'bg-red-700 text-white' : (item.tone === 'info' ? 'bg-ink text-white' : 'bg-open text-white')" x-text="item.message"></p>
        </template>
    </div>

    @if ($showBottomNav)
        @include('layouts.partials.bottom-nav')
    @endif

    @stack('scripts')
</body>
</html>
