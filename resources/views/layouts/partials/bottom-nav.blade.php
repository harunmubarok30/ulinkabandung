@php
    $items = [
        [
            'label' => 'Beranda',
            'href' => route('home'),
            'active' => request()->routeIs('home', 'search', 'places.*'),
            'icon' => '<path d="M3 11.5 12 4l9 7.5"/><path d="M5.5 10v10h13V10"/>',
        ],
        [
            'label' => 'Jelajah',
            'href' => route('explore'),
            'active' => request()->routeIs('explore'),
            'icon' => '<circle cx="12" cy="12" r="9"/><path d="m15.5 8.5-2 5-5 2 2-5 5-2Z"/>',
        ],
        [
            // Postingan Komunitas di tengah (desain Stitch); label pendek "Komunitas" agar muat di HP 360 px, nama lengkap lewat aria-label. Usulkan tempat pindah ke menu akun, Beranda, dan kolom samping Kabar.
            'label' => 'Komunitas',
            'aria' => 'Postingan Komunitas',
            'href' => route('posts.index'),
            'active' => request()->routeIs('posts.index', 'posts.show', 'posts.create'),
            'icon' => '<rect x="3.5" y="4" width="17" height="16" rx="2.5"/><path d="M7.5 8.5h9M7.5 12h9M7.5 15.5h5"/>',
        ],
        [
            'label' => 'Tersimpan',
            'href' => route('favorites.index'),
            'active' => request()->routeIs('favorites.*', 'collections.*'),
            'icon' => '<path d="M12 20.5s-8-5-8-10.5A4.5 4.5 0 0 1 12 7.2 4.5 4.5 0 0 1 20 10c0 5.5-8 10.5-8 10.5Z"/>',
        ],
        auth()->check()
            ? ['label' => 'Akun', 'href' => route('account.show'), 'active' => request()->routeIs('account.*', 'submissions.*'), 'badge' => $unseenDecisions ?? 0,
                'icon' => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>']
            : ['label' => 'Masuk', 'href' => route('login'), 'active' => request()->routeIs('login', 'register'),
                'icon' => '<path d="M15 4h4a1 1 0 0 1 1 1v14a1 1 0 0 1-1 1h-4"/><path d="m10 16 4-4-4-4M14 12H4"/>'],
    ];
@endphp
{{-- Navigasi bawah untuk layar sempit (HP/tablet kecil); di layar lebar dipakai navigasi header. --}}
<nav aria-label="Navigasi utama" class="fixed inset-x-0 bottom-0 z-40 border-t border-line/40 bg-surface/95 pb-[env(safe-area-inset-bottom)] backdrop-blur lg:hidden">
    <ul class="mx-auto grid max-w-lg grid-cols-5">
        @foreach ($items as $item)
            <li>
                <a href="{{ $item['href'] }}" @if ($item['active']) aria-current="page" @endif @isset($item['aria']) aria-label="{{ $item['aria'] }}" @endisset
                    class="flex min-h-14 flex-col items-center justify-center gap-0.5 text-xs font-medium {{ $item['active'] ? 'font-semibold text-brand' : 'text-ink-muted hover:text-ink' }}">
                    <span class="relative">
                        <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="{{ $item['active'] ? 2.25 : 1.75 }}" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $item['icon'] !!}</svg>
                        @if (($item['badge'] ?? 0) > 0)
                            <span class="absolute -right-1 -top-0.5 size-2.5 rounded-full bg-brand ring-2 ring-surface" aria-hidden="true"></span>
                            <span class="sr-only">({{ $item['badge'] }} keputusan usulan baru)</span>
                        @endif
                    </span>
                    {{ $item['label'] }}
                </a>
            </li>
        @endforeach
    </ul>
</nav>
