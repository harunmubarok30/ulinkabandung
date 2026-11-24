@extends('layouts.app')

@section('title', 'Postingan dari '.(($post->user === null || $post->user->isAnonymized()) ? 'Pengguna terhapus' : $post->user->name))

@section('content')
    @php
        $viewer = auth()->user();
        $place = $post->place;
        $loginUrl = route('login', ['next' => parse_url(route('posts.show', $post), PHP_URL_PATH)]);
    @endphp
    <div class="mx-auto grid max-w-6xl gap-6 lg:grid-cols-[minmax(0,1fr)_21rem]">
        <div class="flex min-w-0 flex-col gap-4">
            <a href="{{ route('posts.index') }}" class="inline-flex min-h-9 items-center gap-1 self-start text-sm font-semibold text-brand hover:underline">&larr; Postingan Komunitas</a>

            @include('kabar.partials.post-card', ['post' => $post, 'detail' => true])

            {{-- Komentar --}}
            <section id="komentar" class="scroll-mt-24 rounded-2xl border border-line/40 bg-white p-4 shadow-2xs sm:p-5">
                <h2 class="text-lg font-bold">Komentar <span class="font-semibold text-ink-muted">({{ number_format($post->comments_count, 0, ',', '.') }})</span></h2>

                <div class="mt-4 flex flex-col gap-3">
                    @forelse ($comments as $comment)
                        @include('kabar.partials.comment', ['comment' => $comment, 'post' => $post])
                    @empty
                        <p class="rounded-xl border border-dashed border-line/70 p-5 text-center text-sm text-ink-muted">Belum ada komentar. {{ $viewer ? 'Jadilah yang pertama menanggapi.' : '' }}</p>
                    @endforelse
                </div>

                @auth
                    @if ($post->isPublished())
                        <form method="POST" action="{{ route('posts.comments.store', $post) }}" class="mt-4 flex items-start gap-2.5 border-t border-line/30 pt-4"
                            x-data="{ body: @js(old('body', '')) }">
                            @csrf
                            <x-user-avatar :user="$viewer" size="size-9" />
                            <div class="flex min-w-0 flex-1 flex-col gap-2">
                                <label for="komentar-baru" class="sr-only">Tulis komentar</label>
                                <textarea id="komentar-baru" name="body" x-model="body" rows="2" maxlength="{{ \App\Models\PostComment::MAX_BODY }}" required placeholder="Tulis tanggapan yang santun…"
                                    class="w-full resize-y rounded-xl border border-line/70 bg-surface-low px-3 py-2 text-base focus:border-brand-container focus:bg-white focus:outline-none focus:ring-2 focus:ring-brand-container/20 sm:text-sm"></textarea>
                                @error('body')<p class="text-xs text-red-700" role="alert">{{ $message }}</p>@enderror
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-xs text-ink-muted"><span x-text="body.length">0</span> / {{ \App\Models\PostComment::MAX_BODY }}</span>
                                    <button type="submit" :disabled="!body.trim()" class="min-h-10 rounded-xl bg-brand px-5 text-sm font-bold text-white transition-colors hover:bg-brand-strong disabled:opacity-50">Kirim komentar</button>
                                </div>
                            </div>
                        </form>
                    @endif
                @else
                    <div class="mt-4 flex flex-col items-center gap-2 rounded-xl border border-dashed border-line/80 bg-surface-low/70 p-5 text-center">
                        <svg class="size-6 text-ink-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>
                        <p class="text-sm text-ink-soft">
                            @if ($hiddenCommentCount > 0)
                                Masuk untuk membaca {{ $hiddenCommentCount }} komentar lainnya dan ikut menanggapi.
                            @else
                                Masuk untuk ikut menanggapi postingan ini.
                            @endif
                        </p>
                        <a href="{{ $loginUrl }}" class="inline-flex min-h-10 items-center rounded-full bg-ink px-5 text-sm font-bold text-white hover:bg-brand-strong">Masuk</a>
                    </div>
                @endauth
            </section>
        </div>

        <aside class="flex flex-col gap-4 lg:sticky lg:top-20 lg:self-start">
            @if ($place)
                <section class="overflow-hidden rounded-2xl border border-line/40 bg-white shadow-2xs">
                    @php($cover = $place->coverPhoto?->url() ?? $place->category?->coverUrl())
                    @if ($cover)
                        <img src="{{ $cover }}" alt="" class="aspect-[16/9] w-full object-cover">
                    @endif
                    <div class="flex flex-col gap-2 p-4">
                        <p class="text-[11px] font-bold uppercase tracking-wider text-ink-muted">Tempat yang dibahas</p>
                        <h2 class="text-lg font-bold leading-tight"><a href="{{ route('places.show', $place) }}" class="hover:text-brand">{{ $place->name }}</a></h2>
                        <p class="text-xs text-ink-muted">{{ $place->category?->name }} &middot; {{ $place->district?->name }}</p>
                        <x-place-meta :place="$place" />
                        <div class="mt-1 flex gap-2">
                            <a href="{{ route('places.show', $place) }}" class="inline-flex min-h-10 flex-1 items-center justify-center rounded-xl bg-brand px-4 text-sm font-bold text-white hover:bg-brand-strong">Lihat tempat</a>
                            <a href="{{ route('posts.index', ['tempat' => $place->slug]) }}" class="inline-flex min-h-10 items-center justify-center rounded-xl border border-line/70 px-4 text-sm font-semibold hover:bg-surface-low">Postingan lain</a>
                        </div>
                    </div>
                </section>

                @if ($related->isNotEmpty())
                    <section class="rounded-2xl border border-line/40 bg-white p-4 shadow-2xs">
                        <h2 class="mb-3 text-sm font-bold">Postingan lain tentang {{ $place->name }}</h2>
                        <div class="grid grid-cols-2 gap-2">
                            @foreach ($related as $item)
                                <a href="{{ route('posts.show', $item) }}" class="group relative block aspect-square overflow-hidden rounded-xl bg-surface-container">
                                    @if ($item->photos->first())
                                        <img src="{{ $item->photos->first()->thumbUrl() }}" alt="" loading="lazy" class="size-full object-cover transition-transform duration-300 group-hover:scale-105">
                                    @else
                                        <span class="flex size-full items-center p-3 text-xs leading-snug text-ink-soft">{{ \Illuminate\Support\Str::limit($item->body, 90) }}</span>
                                    @endif
                                    <span class="sr-only">Postingan dari {{ $item->user?->name }}</span>
                                </a>
                            @endforeach
                        </div>
                    </section>
                @endif
            @endif

            <section class="rounded-2xl bg-gradient-to-br from-brand-soft to-surface-high p-5">
                <h2 class="text-base font-bold">Punya cerita juga?</h2>
                <p class="mt-1 text-sm text-ink-soft">Bagikan foto dan pengalamanmu tentang tempat main di Bandung.</p>
                <a href="{{ $viewer ? route('posts.create', array_filter(['tempat' => $place?->slug])) : route('login', ['next' => '/kabar/tulis']) }}" class="mt-3 inline-flex min-h-11 w-full items-center justify-center rounded-xl bg-brand px-4 text-sm font-bold text-white hover:bg-brand-strong">
                    {{ $viewer ? 'Tulis postingan' : 'Masuk untuk menulis' }}
                </a>
            </section>
        </aside>
    </div>

    @auth
        @include('kabar.partials.report-modal')
    @endauth
@endsection
