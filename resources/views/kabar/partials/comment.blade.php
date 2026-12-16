@php
    /** @var \App\Models\PostComment $comment */
    $compact = $compact ?? false;
    $viewer = auth()->user();
    $commenter = $comment->user;
    $commenterName = ($commenter === null || $commenter->isAnonymized()) ? 'Pengguna terhapus' : $commenter->name;
    $byAuthor = isset($post) && $comment->user_id === $post->user_id;
@endphp
<div id="komentar-{{ $comment->id }}" class="flex gap-2.5 {{ $compact ? '' : 'scroll-mt-24' }}">
    <x-user-avatar :user="$commenter" size="size-8" text="text-xs" />
    <div class="min-w-0 flex-1">
        <div class="inline-block max-w-full rounded-2xl px-3 py-2 {{ $comment->isPublished() ? 'bg-surface-low' : 'bg-red-50 ring-1 ring-red-200' }}">
            <p class="flex flex-wrap items-center gap-x-1.5 text-xs font-bold text-ink">
                {{ $commenterName }}
                @if ($byAuthor)<span class="rounded-full bg-brand-soft px-1.5 py-px text-[10px] font-bold text-brand-container">Penulis</span>@endif
                @unless ($comment->isPublished())<span class="rounded-full bg-red-100 px-1.5 py-px text-[10px] font-bold text-red-800">Disembunyikan</span>@endunless
            </p>
            <p class="whitespace-pre-line break-words text-sm leading-snug text-ink {{ $compact ? 'line-clamp-3' : '' }}">{{ $comment->body }}</p>
        </div>
        <div class="mt-0.5 flex flex-wrap items-center gap-x-3 px-2 text-[11px] text-ink-muted">
            <time datetime="{{ $comment->created_at->toIso8601String() }}">{{ $comment->created_at->locale('id')->diffForHumans() }}</time>
            @if (! $compact && $viewer)
                @if ($viewer->id !== $comment->user_id && $comment->isPublished())
                    <button type="button" class="min-h-8 font-semibold hover:text-red-700"
                        @click="$dispatch('open-report', { url: @js(route('posts.report', $post)), commentId: {{ $comment->id }}, label: 'komentar ini' })">Laporkan</button>
                @endif
                @can('delete', $comment)
                    <form method="POST" action="{{ route('posts.comments.destroy', $comment) }}" onsubmit="return confirm('Hapus komentar ini?')">
                        @csrf @method('DELETE')
                        <button type="submit" class="min-h-8 font-semibold hover:text-red-700">Hapus</button>
                    </form>
                @endcan
                @if ($viewer->isAdmin())
                    <form method="POST" action="{{ route($comment->isPublished() ? 'posts.moderation.comments.hide' : 'posts.moderation.comments.restore', $comment) }}">
                        @csrf
                        <button type="submit" class="min-h-8 font-semibold hover:text-ink">{{ $comment->isPublished() ? 'Sembunyikan' : 'Tayangkan' }}</button>
                    </form>
                @endif
            @endif
        </div>
    </div>
</div>
