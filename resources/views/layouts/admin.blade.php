@extends('layouts.app')

@section('content')
    @php
        $groups = [
            'Ringkasan' => [['admin.dashboard', 'Dashboard', 'admin.dashboard']],
            'Konten' => [
                ['admin.places.index', 'Tempat', 'admin.places.*'],
                ['admin.categories.index', 'Kategori', 'admin.categories.*'],
                ['admin.districts.index', 'Kecamatan', 'admin.districts.*'],
                ['admin.facilities.index', 'Fasilitas', 'admin.facilities.*'],
            ],
            'Pengguna' => [['admin.users.index', 'Pengguna & peran', 'admin.users.*']],
            'Moderasi' => [
                ['moderation.index', 'Laporan Penilaian Tempat', 'moderation.*'],
                ['queue.index', 'Antrean tempat', 'queue.*'],
                ['posts.moderation.index', 'Laporan Postingan Komunitas', 'posts.moderation.*'],
            ],
            'Sistem' => [['admin.audit.index', 'Audit log', 'admin.audit.*']],
        ];
    @endphp
    @php
        $currentLabel = collect($groups)->flatten(1)->first(fn ($item) => request()->routeIs($item[2]))[1] ?? 'Menu';
    @endphp
    <div class="flex flex-col gap-6 lg:flex-row">
        <aside class="lg:w-56 lg:shrink-0" x-data="{ open: false }">
            <button type="button" @click="open = !open" :aria-expanded="open" aria-controls="admin-menu"
                class="flex w-full items-center justify-between rounded-2xl border border-line/40 bg-white px-4 py-3 text-left text-sm font-semibold lg:hidden">
                <span>Menu admin <span class="font-normal text-ink-muted">&middot; {{ $currentLabel }}</span></span>
                <span aria-hidden="true" x-text="open ? '▴' : '▾'">▾</span>
            </button>
            <nav id="admin-menu" aria-label="Menu admin" :class="open ? 'flex' : 'hidden lg:flex'"
                class="mt-2 flex-col gap-4 rounded-2xl border border-line/40 bg-white p-3 text-sm lg:mt-0">
                @foreach ($groups as $label => $items)
                    <div>
                        <p class="px-3 pb-1 text-xs font-semibold uppercase tracking-wide text-ink-muted">{{ $label }}</p>
                        @foreach ($items as [$route, $text, $pattern])
                            <a href="{{ route($route) }}" @if (request()->routeIs($pattern)) aria-current="page" @endif
                                class="block rounded-xl px-3 py-2 {{ request()->routeIs($pattern) ? 'bg-amber-50 font-semibold text-brand' : 'hover:bg-surface-container' }}">{{ $text }}</a>
                        @endforeach
                    </div>
                @endforeach
            </nav>
        </aside>
        <div class="min-w-0 grow">
            @yield('admin')
        </div>
    </div>
@endsection
