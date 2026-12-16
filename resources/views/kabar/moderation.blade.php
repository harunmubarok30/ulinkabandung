@extends('layouts.app')

@section('title', 'Laporan Postingan Komunitas')

@section('backWidth', 'max-w-5xl')

@section('content')
    @php
        $reasons = \App\Models\PostReport::REASONS;
    @endphp
    <div class="mx-auto flex max-w-5xl flex-col gap-6">
        <div>
            <h1 class="text-2xl font-extrabold md:text-3xl">Laporan Postingan Komunitas</h1>
            <p class="mt-1 text-sm text-ink-soft">Laporan postingan dan komentar dari pengguna dan Pemilik Tempat. Satu keputusan berlaku untuk semua laporan atas tulisan yang sama, dan setiap keputusan tercatat di audit log.</p>
        </div>

        <section class="flex flex-col gap-3">
            <h2 class="text-lg font-bold">Laporan terbuka <span class="text-ink-muted">({{ $groups->count() }})</span></h2>
            @forelse ($groups as $reports)
                @php
                    $first = $reports->first();
                    $post = $first->post;
                    $comment = $first->comment;
                    $target = $comment ?? $post;
                    $authorName = ($target->user === null || $target->user->isAnonymized()) ? 'Pengguna terhapus' : $target->user->name;
                @endphp
                <article class="flex flex-col gap-3 rounded-2xl border border-line/40 bg-white p-4 shadow-2xs sm:p-5">
                    <div class="flex flex-wrap items-center gap-2 text-xs">
                        <span class="rounded-full bg-red-100 px-2.5 py-1 font-bold text-red-800">{{ $comment ? 'Komentar' : 'Postingan' }} &middot; {{ $reports->count() }} laporan</span>
                        @if ($reports->contains('from_owner', true))
                            <span class="rounded-full bg-amber-100 px-2.5 py-1 font-bold text-brand-container ring-1 ring-inset ring-amber-300">Laporan Pemilik Tempat &middot; menunggu take down</span>
                        @endif
                        @foreach ($reports->countBy(fn ($r) => $r->reason->value) as $reason => $n)
                            <span class="rounded-full bg-surface-container px-2.5 py-1 font-semibold text-ink-soft">{{ $reasons[$reason] ?? $reason }} &times;{{ $n }}</span>
                        @endforeach
                        <span class="text-ink-muted">Pertama dilaporkan {{ $first->created_at->locale('id')->diffForHumans() }}</span>
                    </div>
                    <div class="flex gap-3">
                        @if (! $comment && $post->photos->first())
                            <img src="{{ $post->photos->first()->thumbUrl() }}" alt="" class="size-20 shrink-0 rounded-xl object-cover">
                        @endif
                        <div class="min-w-0">
                            <p class="text-sm font-bold">{{ $authorName }}@if ($post->place)<span class="font-normal text-ink-muted"> &middot; tentang <a href="{{ route('places.show', $post->place) }}" class="text-brand hover:underline">{{ $post->place->name }}</a></span>@endif</p>
                            <p class="whitespace-pre-line break-words text-sm text-ink">{{ \Illuminate\Support\Str::limit($target->body, 400) }}</p>
                            <a href="{{ route('posts.show', $post) }}{{ $comment ? '#komentar-'.$comment->id : '' }}" class="mt-1 inline-flex min-h-9 items-center text-xs font-semibold text-brand hover:underline">Buka di linimasa &rarr;</a>
                        </div>
                    </div>
                    @if ($reports->whereNotNull('note')->isNotEmpty())
                        <ul class="flex flex-col gap-1 rounded-xl bg-surface-low p-3 text-xs text-ink-soft">
                            @foreach ($reports->whereNotNull('note') as $r)
                                <li>&ldquo;{{ $r->note }}&rdquo; <span class="text-ink-muted">&mdash; {{ $r->reporter?->name ?? 'Pengguna' }}@if ($r->from_owner) (Pemilik Tempat)@endif</span></li>
                            @endforeach
                        </ul>
                    @endif
                    <div class="flex flex-wrap gap-2">
                        <form method="POST" action="{{ route('posts.moderation.resolve', $first) }}">
                            @csrf
                            <input type="hidden" name="decision" value="HIDDEN">
                            <button class="min-h-10 rounded-xl bg-red-700 px-4 text-sm font-bold text-white hover:bg-red-800">{{ $reports->contains('from_owner', true) ? 'Setujui take down' : 'Sembunyikan '.($comment ? 'komentar' : 'postingan') }}</button>
                        </form>
                        <form method="POST" action="{{ route('posts.moderation.resolve', $first) }}">
                            @csrf
                            <input type="hidden" name="decision" value="DISMISSED">
                            <button class="min-h-10 rounded-xl border border-line/70 px-4 text-sm font-semibold hover:bg-surface-low">{{ $reports->contains('from_owner', true) ? 'Tolak laporan' : 'Abaikan laporan' }}</button>
                        </form>
                    </div>
                </article>
            @empty
                <p class="rounded-2xl border border-dashed border-line/70 bg-white p-8 text-center text-sm text-ink-muted">Tidak ada laporan terbuka. Linimasa aman. 🎉</p>
            @endforelse
        </section>

        <section class="grid gap-4 md:grid-cols-2">
            <div class="rounded-2xl border border-line/40 bg-white p-4 sm:p-5">
                <h2 class="mb-3 text-base font-bold">Postingan disembunyikan</h2>
                @forelse ($hiddenPosts as $hidden)
                    <div class="flex items-start justify-between gap-3 border-t border-line/30 py-3 first:border-0 first:pt-0">
                        <div class="min-w-0 text-sm">
                            <a href="{{ route('posts.show', $hidden) }}" class="line-clamp-2 font-medium hover:text-brand">{{ $hidden->body }}</a>
                            <p class="text-xs text-ink-muted">{{ $hidden->user?->name }} &middot; oleh {{ $hidden->hiddenBy?->name ?? 'Admin' }}, {{ $hidden->hidden_at?->locale('id')->diffForHumans() }}</p>
                        </div>
                        <form method="POST" action="{{ route('posts.moderation.restore', $hidden) }}">
                            @csrf
                            <button class="min-h-9 shrink-0 rounded-lg border border-line/70 px-3 text-xs font-semibold hover:bg-surface-low">Tayangkan</button>
                        </form>
                    </div>
                @empty
                    <p class="text-sm text-ink-muted">Tidak ada.</p>
                @endforelse
            </div>
            <div class="rounded-2xl border border-line/40 bg-white p-4 sm:p-5">
                <h2 class="mb-3 text-base font-bold">Komentar disembunyikan</h2>
                @forelse ($hiddenComments as $hidden)
                    <div class="flex items-start justify-between gap-3 border-t border-line/30 py-3 first:border-0 first:pt-0">
                        <div class="min-w-0 text-sm">
                            <a href="{{ route('posts.show', $hidden->post) }}#komentar-{{ $hidden->id }}" class="line-clamp-2 font-medium hover:text-brand">{{ $hidden->body }}</a>
                            <p class="text-xs text-ink-muted">{{ $hidden->user?->name }} &middot; oleh {{ $hidden->hiddenBy?->name ?? 'Admin' }}, {{ $hidden->hidden_at?->locale('id')->diffForHumans() }}</p>
                        </div>
                        <form method="POST" action="{{ route('posts.moderation.comments.restore', $hidden) }}">
                            @csrf
                            <button class="min-h-9 shrink-0 rounded-lg border border-line/70 px-3 text-xs font-semibold hover:bg-surface-low">Tayangkan</button>
                        </form>
                    </div>
                @empty
                    <p class="text-sm text-ink-muted">Tidak ada.</p>
                @endforelse
            </div>
        </section>
    </div>
@endsection
