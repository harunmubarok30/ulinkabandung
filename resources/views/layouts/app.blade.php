<!DOCTYPE html>
<html lang="id" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'UlinKaBandung') &middot; Cari tempat main di Bandung</title>
    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    @endif
    @stack('head')
</head>
@php($showBottomNav = ! request()->routeIs('admin.*'))
<body class="flex min-h-full flex-col bg-stone-50 text-stone-900 antialiased {{ $showBottomNav ? 'pb-[calc(3.5rem+env(safe-area-inset-bottom))] lg:pb-0' : '' }}">
    <header class="sticky top-0 z-30 border-b border-stone-200 bg-white/95 backdrop-blur">
        <div class="mx-auto flex max-w-6xl items-center justify-between gap-3 px-4 py-3">
            <a href="{{ route('home') }}" class="inline-flex min-h-11 items-center text-lg font-bold tracking-tight">
                Ulin<span class="text-amber-600">Ka</span>Bandung
            </a>

            <nav class="flex items-center gap-1 text-sm sm:gap-3">
                @foreach ([['home', 'Beranda', 'home'], ['search', 'Jelajah', 'search'], ['submissions.create', 'Usulkan tempat', 'submissions.create']] as [$navRoute, $navLabel, $navActive])
                    <a href="{{ route($navRoute) }}" @if (request()->routeIs($navActive)) aria-current="page" @endif
                        class="hidden rounded-lg px-3 py-2 sm:inline {{ request()->routeIs($navActive) ? 'bg-amber-50 font-semibold text-amber-800' : 'hover:bg-stone-100' }}">{{ $navLabel }}</a>
                @endforeach

                {{-- Khusus Pemilik Tempat. Di bawah 1024 px tautan ini ada di menu akun agar navbar tidak meluap. --}}
                @if (auth()->user()?->isPlaceOwner())
                    {{-- Bentuk @php(...) satu baris: file ini sudah memakainya, dan Blade tidak bisa mencampurnya dengan blok @php. --}}
                    @php($ownerOpenReports = \App\Models\ModerationCase::where('status', \App\Enums\CaseStatus::OPEN->value)->whereNull('owner_reporter_id')->whereHas('review.place.ownerships', fn ($q) => $q->where('user_id', auth()->id())->where('status', \App\Enums\OwnershipStatus::VERIFIED->value))->count())
                    <a href="{{ route('owner.dashboard') }}" @if (request()->routeIs('owner.dashboard')) aria-current="page" @endif
                        class="hidden rounded-lg px-3 py-2 lg:inline-flex {{ request()->routeIs('owner.dashboard') ? 'bg-amber-50 font-semibold text-amber-800' : 'hover:bg-stone-100' }}">Tempat saya</a>
                    <a href="{{ route('moderation.index') }}" @if (request()->routeIs('moderation.*')) aria-current="page" @endif
                        class="hidden items-center gap-1.5 rounded-lg px-3 py-2 lg:inline-flex {{ request()->routeIs('moderation.*') ? 'bg-amber-50 font-semibold text-amber-800' : 'hover:bg-stone-100' }}">
                        Laporan review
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
                            class="flex items-center gap-2 rounded-full border border-stone-300 bg-white py-1 pl-1 pr-2.5 shadow-sm hover:bg-stone-50"
                            :class="open ? 'border-amber-400 ring-2 ring-amber-200' : ''">
                            @if (auth()->user()->avatar_url)
                                <img src="{{ auth()->user()->avatar_url }}" alt="" referrerpolicy="no-referrer" class="size-8 rounded-full object-cover">
                            @else
                                <span class="flex size-8 items-center justify-center rounded-full bg-amber-100 text-sm font-semibold text-amber-700">
                                    {{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}
                                </span>
                            @endif
                            <span class="hidden max-w-32 truncate text-sm font-medium sm:inline">{{ auth()->user()->name }}</span>
                            <span class="text-sm font-semibold sm:hidden" aria-hidden="true">Menu</span>
                            <svg class="size-4 text-stone-500 transition-transform duration-200" :class="open ? 'rotate-180' : ''" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                        </button>
                        <div id="menu-akun" x-show="open" x-cloak x-transition
                            class="absolute right-0 mt-2 w-56 overflow-hidden rounded-xl border border-stone-200 bg-white py-1 shadow-lg">
                            <a href="{{ route('home') }}" class="block px-4 py-2 text-sm hover:bg-stone-50 sm:hidden">Beranda</a>
                            <a href="{{ route('search') }}" class="block px-4 py-2 text-sm hover:bg-stone-50 sm:hidden">Jelajah</a>
                            <a href="{{ route('submissions.create') }}" class="block px-4 py-2 text-sm hover:bg-stone-50 sm:hidden">Usulkan tempat</a>
                            <a href="{{ route('favorites.index') }}" class="block px-4 py-2 text-sm hover:bg-stone-50">Favorit saya</a>
                            <a href="{{ route('submissions.index') }}" class="block px-4 py-2 text-sm hover:bg-stone-50">Usulan saya</a>
                            <a href="{{ route('account.show') }}" class="block px-4 py-2 text-sm hover:bg-stone-50">Akun</a>
                            @if (auth()->user()->isPlaceOwner())
                                <div class="my-1 border-t border-stone-100 lg:hidden"></div>
                                <a href="{{ route('owner.dashboard') }}" class="block px-4 py-2 text-sm font-semibold hover:bg-stone-50 lg:hidden">Tempat saya</a>
                                <a href="{{ route('moderation.index') }}" class="block px-4 py-2 text-sm hover:bg-stone-50 lg:hidden">Laporan review</a>
                            @endif
                            @if (auth()->user()->isAdmin())
                                <div class="my-1 border-t border-stone-100"></div>
                                <a href="{{ route('moderation.index') }}" class="block px-4 py-2 text-sm hover:bg-stone-50">Moderasi review</a>
                                <a href="{{ route('queue.index') }}" class="block px-4 py-2 text-sm hover:bg-stone-50">Antrean tempat</a>
                            @endif
                            @if (auth()->user()->isAdmin())
                                <a href="{{ route('admin.dashboard') }}" class="block px-4 py-2 text-sm font-semibold hover:bg-stone-50">Panel admin</a>
                            @endif
                            <div class="my-1 border-t border-stone-100"></div>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit" class="block w-full px-4 py-2 text-left text-sm text-red-700 hover:bg-red-50">Keluar</button>
                            </form>
                        </div>
                    </div>
                @else
                    <a href="{{ route('register') }}" class="inline-flex min-h-10 items-center rounded-lg px-3 py-2 hover:bg-stone-100">Daftar</a>
                    <a href="{{ route('login', ['next' => '/'.ltrim(request()->path(), '/')]) }}"
                        class="inline-flex min-h-10 items-center gap-2 rounded-lg bg-stone-900 px-4 py-2 font-semibold text-white hover:bg-stone-700">
                        Masuk
                    </a>
                @endauth
            </nav>
        </div>
    </header>

    <main class="mx-auto w-full max-w-6xl flex-1 px-4 py-6">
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

    <footer class="border-t border-stone-200 bg-white">
        <div class="mx-auto flex max-w-6xl flex-col gap-1 px-4 py-5 text-xs text-stone-500 sm:flex-row sm:items-center sm:justify-between">
            <p>&copy; {{ date('Y') }} UlinKaBandung</p>
            <p>
                Peta &amp; data tempat awal &copy;
                <a href="https://www.openstreetmap.org/copyright" class="underline" target="_blank" rel="noopener">OpenStreetMap contributors</a> (ODbL).
            </p>
        </div>
    </footer>

    @include('layouts.partials.page-loader')

    @if ($showBottomNav)
        @include('layouts.partials.bottom-nav')
    @endif

    @stack('scripts')
</body>
</html>
