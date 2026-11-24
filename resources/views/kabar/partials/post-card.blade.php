@php
    /** @var \App\Models\Post $post */
    $viewer = auth()->user();
    $detail = $detail ?? false;
    $author = $post->user;
    $authorName = ($author === null || $author->isAnonymized()) ? 'Pengguna terhapus' : $author->name;
    $official = $post->isOfficial();
    $photos = $post->photos;
    $place = $post->place;
    $placeStatus = $place?->openStatus();
    $url = route('posts.show', $post);
    $loginUrl = route('login', ['next' => parse_url($url, PHP_URL_PATH)]);
    $catIcons = ['cafe' => '☕', 'kuliner' => '🍜', 'wisata' => '⛰️', 'nongkrong' => '🛋️'];
    $color = $categoryColors[$post->category_id] ?? '#b45309';
    $isLong = mb_strlen($post->body) > 260 || substr_count($post->body, "\n") > 4;
    // Tagar (#KopiBandung) diwarnai; teks di-escape lebih dulu sehingga aman ditampilkan sebagai HTML.
    $bodyHtml = preg_replace('/(^|\s)#([\p{L}\p{N}_]{2,40})/u', '$1<span class="font-semibold text-brand">#$2</span>', e($post->body));
    $canDelete = $viewer?->can('delete', $post) ?? false;
    $mine = $post->isOwnedBy($viewer);
    $saved = $place !== null && in_array($place->id, $favoritePlaceIds ?? [], true);
    // Pemilik Tempat terverifikasi atas tempat yang ditautkan (dihitung sekali per halaman di PostController::ownerContext).
    $managesPlace = $place !== null && in_array($place->id, $owner['places'] ?? [], true);
    $ownerReport = $owner['reports'][$post->id] ?? null;
@endphp
<article id="kabar-{{ $post->public_id }}" class="overflow-hidden rounded-2xl border border-line/40 bg-white shadow-2xs"
    x-data="kabarPost(@js([
        'liked' => (bool) ($post->liked ?? false),
        'likes' => (int) $post->likes_count,
        'comments' => (int) $post->comments_count,
        'saved' => $saved,
        'slides' => $photos->count(),
        'authed' => $viewer !== null,
        'loginUrl' => $loginUrl,
        'likeUrl' => route('posts.like', $post),
        'commentUrl' => route('posts.comments.store', $post),
        'saveUrl' => $place ? route('favorites.toggle', $place) : null,
        'shareUrl' => $url,
        'title' => 'Postingan dari '.$authorName.' di UlinKaBandung',
    ]))">

    {{-- Kepala kartu: penulis, waktu, kategori, dan menu --}}
    <header class="flex items-start gap-3 px-4 pt-4 sm:px-5">
        <x-user-avatar :user="$author" size="size-11" :ring="$official" />
        <div class="min-w-0 flex-1">
            <p class="flex flex-wrap items-center gap-x-1.5 gap-y-0.5">
                <span class="truncate text-[15px] font-bold leading-tight text-ink">{{ $authorName }}</span>
                @if ($official)
                    <span class="inline-flex items-center gap-0.5 rounded-full bg-open-soft px-2 py-0.5 text-[10px] font-bold text-open ring-1 ring-inset ring-open/20">
                        <svg class="size-3" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2 9.5 4.5 6 4l-.5 3.5L2.5 10 4 13l-1.5 3 3 2 .5 3.5 3.5-.5L12 22l2.5-2 3.5.5.5-3.5 3-2-1.5-3 1.5-3-3-2.5L18 4l-3.5.5L12 2Zm-1.2 13.6-3.4-3.4 1.4-1.4 2 2 4.6-4.6 1.4 1.4-6 6Z"/></svg>
                        Warta Resmi
                    </span>
                @elseif ($author?->isPlaceOwner())
                    <span class="rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-bold text-brand-container">Pemilik Tempat</span>
                @endif
                @if ($mine)
                    <span class="text-xs font-medium text-brand">(Anda)</span>
                @endif
            </p>
            <p class="mt-0.5 flex flex-wrap items-center gap-x-1.5 text-xs text-ink-muted">
                <a href="{{ $url }}" class="hover:underline"><time datetime="{{ $post->created_at->toIso8601String() }}" title="{{ $post->created_at->timezone('Asia/Jakarta')->translatedFormat('d F Y, H.i') }} WIB">{{ $post->created_at->locale('id')->diffForHumans() }}</time></a>
                <span aria-hidden="true">&middot;</span>
                <a href="{{ route('posts.index', ['kategori' => $post->category?->code]) }}" class="inline-flex items-center gap-1 font-semibold hover:underline" style="color: {{ $color }};">
                    <span aria-hidden="true">{{ $catIcons[$post->category?->code] ?? '📍' }}</span>{{ $post->category?->name }}
                </a>
                @if ($place?->district)
                    <span aria-hidden="true">&middot;</span><span class="truncate">{{ $place->district->name }}</span>
                @endif
            </p>
        </div>

        <div class="relative -mr-2 -mt-1" x-data="{ menu: false }" @keydown.escape.window="menu = false" @click.outside="menu = false">
            <button type="button" @click="menu = !menu" :aria-expanded="menu" aria-haspopup="menu" aria-label="Pilihan untuk postingan ini"
                class="flex size-10 items-center justify-center rounded-full text-ink-muted transition-colors hover:bg-surface-low hover:text-ink">
                <svg class="size-5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="5" cy="12" r="1.8"/><circle cx="12" cy="12" r="1.8"/><circle cx="19" cy="12" r="1.8"/></svg>
            </button>
            <div x-show="menu" x-cloak x-transition.origin.top.right role="menu"
                class="absolute right-0 z-20 mt-1 w-60 overflow-hidden rounded-xl border border-line/60 bg-white py-1 text-sm shadow-lg">
                @unless ($detail)
                    <a href="{{ $url }}" role="menuitem" class="block px-4 py-2.5 hover:bg-surface-low">Buka postingan</a>
                @endunless
                <button type="button" role="menuitem" @click="menu = false; share()" class="block w-full px-4 py-2.5 text-left hover:bg-surface-low">Bagikan / salin tautan</button>
                @if ($place)
                    <a href="{{ route('places.show', $place) }}" role="menuitem" class="block px-4 py-2.5 hover:bg-surface-low">Lihat {{ \Illuminate\Support\Str::limit($place->name, 22) }}</a>
                @endif
                @if ($viewer && ! $mine && $post->isPublished() && $managesPlace)
                    {{-- Pemilik Tempat: laporan khusus ke Admin, postingan tetap tayang sampai Admin menyetujui take down. --}}
                    @if ($ownerReport === 'OPEN')
                        <p role="menuitem" aria-disabled="true" class="px-4 py-2.5 text-xs leading-snug text-ink-muted">
                            <span class="block font-semibold text-brand-container">Sudah dilaporkan ke Admin</span>Menunggu keputusan take down.
                        </p>
                    @else
                        <button type="button" role="menuitem" @click="menu = false; $dispatch('open-report', { url: @js(route('owner.posts.report', $post)), label: 'postingan ini ke Admin', owner: true })"
                            class="block w-full px-4 py-2.5 text-left text-red-700 hover:bg-red-50">Laporkan ke Admin <span class="block text-[11px] font-normal text-ink-muted">Sebagai pemilik {{ \Illuminate\Support\Str::limit($place->name, 24) }}</span></button>
                    @endif
                @elseif ($viewer && ! $mine && $post->isPublished())
                    <button type="button" role="menuitem" @click="menu = false; $dispatch('open-report', { url: @js(route('posts.report', $post)), label: 'postingan ini' })"
                        class="block w-full px-4 py-2.5 text-left text-red-700 hover:bg-red-50">Laporkan postingan</button>
                @elseif (! $viewer)
                    <a href="{{ $loginUrl }}" role="menuitem" class="block px-4 py-2.5 text-ink-soft hover:bg-surface-low">Masuk untuk melaporkan</a>
                @endif
                @if ($viewer?->isAdmin())
                    <div class="my-1 border-t border-line/30"></div>
                    <form method="POST" action="{{ route($post->isPublished() ? 'posts.moderation.hide' : 'posts.moderation.restore', $post) }}">
                        @csrf
                        <button type="submit" role="menuitem" class="block w-full px-4 py-2.5 text-left hover:bg-surface-low">{{ $post->isPublished() ? 'Sembunyikan (Admin)' : 'Tayangkan kembali (Admin)' }}</button>
                    </form>
                @endif
                @if ($canDelete)
                    <form method="POST" action="{{ route('posts.destroy', $post) }}" onsubmit="return confirm('Hapus postingan ini beserta foto, suka, dan komentarnya? Tindakan ini tidak dapat dibatalkan.')">
                        @csrf @method('DELETE')
                        <button type="submit" role="menuitem" class="block w-full px-4 py-2.5 text-left text-red-700 hover:bg-red-50">Hapus postingan</button>
                    </form>
                @endif
            </div>
        </div>
    </header>

    @unless ($post->isPublished())
        <p class="mx-4 mt-3 rounded-xl bg-red-50 px-3 py-2 text-xs font-semibold text-red-800 sm:mx-5" role="status">
            Disembunyikan Admin {{ $post->hidden_at?->locale('id')->diffForHumans() }} karena laporan pengguna. Hanya Anda dan Admin yang dapat melihatnya.
        </p>
    @endunless

    {{-- Cerita --}}
    <div class="px-4 pt-3 sm:px-5">
        <p class="whitespace-pre-line break-words text-[15px] leading-relaxed text-ink" @if ($isLong && ! $detail) :class="expanded ? '' : 'line-clamp-4'" @endif>{!! $bodyHtml !!}</p>
        @if ($isLong && ! $detail)
            <button type="button" x-show="!expanded" @click="expanded = true" class="mt-1 min-h-9 text-sm font-semibold text-ink-muted hover:text-ink">Selengkapnya</button>
        @endif
    </div>

    {{-- Foto: geser di HP, panah di desktop, ketuk dua kali untuk suka --}}
    @if ($photos->isNotEmpty())
        <div class="relative mt-3 select-none bg-surface-container">
            <div x-ref="track" @scroll.passive="onScroll($el)" @click="tapPhoto()"
                class="flex snap-x snap-mandatory overflow-x-auto overscroll-x-contain no-scrollbar" aria-roledescription="carousel" aria-label="Foto postingan ({{ $photos->count() }})">
                @foreach ($photos as $photo)
                    <figure class="relative aspect-square w-full shrink-0 snap-center sm:aspect-[16/10]" aria-roledescription="slide" aria-label="Foto {{ $loop->iteration }} dari {{ $photos->count() }}">
                        <img src="{{ $photo->url() }}" alt="Foto {{ $loop->iteration }} dari postingan {{ $authorName }}{{ $place ? ' di '.$place->name : '' }}" loading="{{ $loop->first ? 'eager' : 'lazy' }}" draggable="false" class="size-full object-cover">
                    </figure>
                @endforeach
            </div>

            <div x-show="burst" x-cloak class="pointer-events-none absolute inset-0 flex items-center justify-center" aria-hidden="true">
                <svg class="heart-burst size-24 text-white drop-shadow-[0_6px_18px_rgba(0,0,0,0.35)]" @animationend="burst = false" viewBox="0 0 24 24" fill="currentColor"><path d="M12 21s-7.5-4.6-9.6-9.3C.9 8.3 3 4.5 6.7 4.5c2.1 0 3.6 1.1 4.3 2.4.7-1.3 2.2-2.4 4.3-2.4 3.7 0 5.8 3.8 4.3 7.2C19.5 16.4 12 21 12 21Z"/></svg>
            </div>

            @if ($photos->count() > 1)
                <span class="pointer-events-none absolute right-3 top-3 rounded-full bg-ink/70 px-2.5 py-1 text-[11px] font-semibold text-white backdrop-blur" x-text="(slide + 1) + '/' + slides">1/{{ $photos->count() }}</span>
                <button type="button" x-show="slide > 0" x-cloak @click.stop="go(slide - 1)" aria-label="Foto sebelumnya"
                    class="absolute left-3 top-1/2 hidden size-10 -translate-y-1/2 items-center justify-center rounded-full bg-white/90 text-ink shadow-md transition hover:scale-105 hover:bg-white sm:flex">
                    <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
                </button>
                <button type="button" x-show="slide < slides - 1" @click.stop="go(slide + 1)" aria-label="Foto berikutnya"
                    class="absolute right-3 top-1/2 hidden size-10 -translate-y-1/2 items-center justify-center rounded-full bg-white/90 text-ink shadow-md transition hover:scale-105 hover:bg-white sm:flex">
                    <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
                </button>
            @endif

            @if ($place)
                <a href="{{ route('places.show', $place) }}" @click.stop
                    class="absolute inset-x-3 bottom-3 flex items-center gap-2.5 rounded-xl bg-white/95 p-2 pr-3 shadow-lg ring-1 ring-black/5 backdrop-blur transition hover:bg-white">
                    @include('kabar.partials.place-thumb', ['place' => $place, 'size' => 'size-10'])
                    <span class="min-w-0 flex-1">
                        <span class="flex items-center gap-1.5">
                            <span class="truncate text-sm font-bold text-ink">{{ $place->name }}</span>
                            @if ($placeStatus)
                                <span class="shrink-0 rounded-full px-1.5 py-0.5 text-[10px] font-bold {{ $placeStatus['open'] ? 'bg-open-soft text-open' : 'bg-surface-container text-ink-muted' }}">{{ $placeStatus['open'] ? 'Buka' : 'Tutup' }}</span>
                            @endif
                        </span>
                        <span class="block truncate text-xs text-ink-muted">{{ $place->category?->name }} &middot; {{ $place->district?->name }}</span>
                    </span>
                    <span class="shrink-0 rounded-full bg-brand px-3 py-1.5 text-[11px] font-bold text-white">Detail</span>
                </a>
            @endif
        </div>
    @elseif ($place)
        <a href="{{ route('places.show', $place) }}" class="mx-4 mt-3 flex items-center gap-3 rounded-xl bg-surface-low p-3 transition-colors hover:bg-brand-soft/50 sm:mx-5">
            @include('kabar.partials.place-thumb', ['place' => $place, 'size' => 'size-14'])
            <span class="min-w-0 flex-1">
                <span class="block truncate text-sm font-bold text-ink">{{ $place->name }}</span>
                <span class="block truncate text-xs text-ink-muted">{{ $place->category?->name }} &middot; {{ $place->district?->name }}</span>
                @if ($placeStatus)
                    <span class="text-xs font-semibold {{ $placeStatus['open'] ? 'text-open' : 'text-ink-muted' }}">{{ $placeStatus['label'] }}</span>
                @endif
            </span>
            <span class="shrink-0 text-sm font-bold text-brand">Detail &rarr;</span>
        </a>
    @endif

    {{-- Aksi: suka, komentar, bagikan, simpan tempat --}}
    <div class="relative flex items-center gap-0.5 px-2 pt-1.5 sm:px-3">
        <button type="button" @click="toggleLike()" :aria-pressed="liked" :disabled="liking"
            class="group flex min-h-11 items-center gap-1.5 rounded-full px-2.5 text-sm font-semibold transition-colors hover:bg-surface-low"
            :class="liked ? 'text-red-600' : 'text-ink-soft'" aria-label="Suka">
            <svg class="size-6" :class="pop ? 'like-pop' : ''" @animationend="pop = false" viewBox="0 0 24 24" :fill="liked ? 'currentColor' : 'none'" stroke="currentColor" stroke-width="1.9" stroke-linejoin="round" aria-hidden="true"><path d="M12 21s-7.5-4.6-9.6-9.3C.9 8.3 3 4.5 6.7 4.5c2.1 0 3.6 1.1 4.3 2.4.7-1.3 2.2-2.4 4.3-2.4 3.7 0 5.8 3.8 4.3 7.2C19.5 16.4 12 21 12 21Z"/></svg>
            <span x-text="likes.toLocaleString('id-ID')">{{ number_format($post->likes_count, 0, ',', '.') }}</span>
            @guest<svg class="size-3.5 text-ink-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-label="Khusus akun terdaftar"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>@endguest
        </button>
        <a href="{{ $url }}#komentar" class="flex min-h-11 items-center gap-1.5 rounded-full px-2.5 text-sm font-semibold text-ink-soft transition-colors hover:bg-surface-low" aria-label="Komentar">
            <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linejoin="round" aria-hidden="true"><path d="M20 12a8 8 0 0 1-11.8 7L4 20l1.1-4A8 8 0 1 1 20 12Z"/></svg>
            <span x-text="comments.toLocaleString('id-ID')">{{ number_format($post->comments_count, 0, ',', '.') }}</span>
        </a>
        <button type="button" @click="share()" class="flex min-h-11 items-center gap-1.5 rounded-full px-2.5 text-sm font-semibold text-ink-soft transition-colors hover:bg-surface-low" aria-label="Bagikan">
            <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 3 10 14M21 3l-7 18-4-7-7-4 18-7Z"/></svg>
            <span class="hidden sm:inline">Bagikan</span>
        </button>

        @if ($photos->count() > 1)
            <div class="pointer-events-none absolute left-1/2 top-1/2 flex -translate-x-1/2 gap-1" aria-hidden="true">
                @foreach ($photos as $photo)
                    <span class="size-1.5 rounded-full transition-all duration-200" :class="slide === {{ $loop->index }} ? 'w-4 bg-brand' : 'bg-line'"></span>
                @endforeach
            </div>
        @endif

        @if ($place)
            <button type="button" @click="toggleSave()" :aria-pressed="saved" class="ml-auto flex min-h-11 items-center gap-1.5 rounded-full px-2.5 text-sm font-semibold transition-colors hover:bg-surface-low"
                :class="saved ? 'text-brand' : 'text-ink-soft'" aria-label="Simpan {{ $place->name }} ke Tersimpan">
                <svg class="size-6" viewBox="0 0 24 24" :fill="saved ? 'currentColor' : 'none'" stroke="currentColor" stroke-width="1.9" stroke-linejoin="round" aria-hidden="true"><path d="M6 3h12v18l-6-4-6 4V3Z"/></svg>
                <span class="hidden sm:inline" x-text="saved ? 'Tersimpan' : 'Simpan'">{{ $saved ? 'Tersimpan' : 'Simpan' }}</span>
            </button>
        @endif
    </div>

    {{-- Pratinjau komentar + tanggapan cepat (linimasa) --}}
    @unless ($detail)
        <div class="flex flex-col gap-2 px-4 pb-4 pt-1 sm:px-5">
            <template x-if="comments > 1">
                <a href="{{ $url }}#komentar" class="text-sm font-medium text-ink-muted hover:text-ink">Lihat semua <span x-text="comments.toLocaleString('id-ID')"></span> komentar</a>
            </template>
            <div x-ref="preview">
                @if ($post->latestComment)
                    @include('kabar.partials.comment', ['comment' => $post->latestComment, 'compact' => true])
                @endif
            </div>
            @auth
                @if ($post->isPublished())
                    <form method="POST" action="{{ route('posts.comments.store', $post) }}" @submit.prevent="sendComment()" class="flex items-center gap-2 pt-1">
                        @csrf
                        <x-user-avatar :user="$viewer" size="size-8" text="text-xs" />
                        <label class="sr-only" for="tanggapan-{{ $post->public_id }}">Tulis tanggapan</label>
                        <input id="tanggapan-{{ $post->public_id }}" name="body" x-model="comment" maxlength="{{ \App\Models\PostComment::MAX_BODY }}" autocomplete="off" placeholder="Tulis tanggapan…"
                            class="h-10 min-w-0 flex-1 rounded-full border border-line/60 bg-surface-low px-4 text-base text-ink placeholder:text-ink-muted focus:border-brand-container focus:bg-white focus:outline-none focus:ring-2 focus:ring-brand-container/20 sm:text-sm">
                        <button type="submit" x-show="comment.trim().length" x-cloak :disabled="sending" x-transition.opacity
                            class="h-10 shrink-0 rounded-full bg-brand px-4 text-sm font-bold text-white transition-colors hover:bg-brand-strong disabled:opacity-60">Kirim</button>
                    </form>
                @endif
            @else
                <div class="flex items-center justify-between gap-3 rounded-xl border border-dashed border-line/80 bg-surface-low/70 px-3 py-2.5">
                    <p class="flex min-w-0 items-center gap-2 text-xs text-ink-soft">
                        <svg class="size-4 shrink-0 text-ink-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>
                        <span>Masuk untuk menyukai dan menanggapi postingan ini.</span>
                    </p>
                    <a href="{{ $loginUrl }}" class="inline-flex min-h-9 shrink-0 items-center rounded-full bg-ink px-4 text-xs font-bold text-white transition-colors hover:bg-brand-strong">Masuk</a>
                </div>
            @endauth
        </div>
    @else
        <div class="h-3"></div>
    @endunless
</article>
