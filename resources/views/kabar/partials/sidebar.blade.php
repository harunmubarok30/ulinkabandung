@php($submissionPoints = config('ulinkabandung.contribution.points.submission_approved'))
{{-- Kolom samping linimasa (layar lebar): pedoman, tempat yang ramai dibicarakan, dan ajakan berkontribusi. --}}
<section class="rounded-2xl border border-line/40 bg-white p-5 shadow-2xs">
    <h2 class="flex items-center gap-2 text-base font-bold">
        <svg class="size-5 text-brand" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3 4 6v6c0 4.5 3.4 8.3 8 9 4.6-.7 8-4.5 8-9V6l-8-3Z"/><path d="m9 12 2 2 4-4"/></svg>
        Tentang Postingan Komunitas
    </h2>
    <p class="mt-2 text-sm leading-relaxed text-ink-soft">Ruang berbagi cerita, foto, dan pengalaman terbaru seputar tempat main di Bandung langsung dari wargi yang datang ke sana.</p>
    <ul class="mt-3 flex flex-col gap-2 text-sm text-ink-soft">
        @foreach (['Foto asli milik sendiri, tanpa suntingan berlebihan', 'Informasi jujur, santun, dan bebas SARA', 'Tanpa promosi berbayar terselubung'] as $rule)
            <li class="flex items-start gap-2">
                <svg class="mt-0.5 size-4 shrink-0 text-open" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-5"/></svg>
                {{ $rule }}
            </li>
        @endforeach
    </ul>
    <a href="{{ route('terms') }}" class="mt-3 inline-flex min-h-9 items-center text-xs font-semibold text-brand hover:underline">Baca pedoman komunitas</a>
</section>

@if ($trending->isNotEmpty())
    <section class="rounded-2xl border border-line/40 bg-white p-5 shadow-2xs">
        <h2 class="flex items-center gap-2 text-base font-bold">
            <svg class="size-5 text-brand" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m3 17 6-6 4 4 8-8"/><path d="M15 7h6v6"/></svg>
            Paling ramai dibicarakan
        </h2>
        <ul class="mt-3 flex flex-col gap-1">
            @foreach ($trending as $hot)
                <li>
                    <a href="{{ $hot->post_total > 0 ? route('posts.index', ['tempat' => $hot->slug]) : route('places.show', $hot) }}" class="group flex items-center gap-3 rounded-xl p-2 transition-colors hover:bg-surface-low">
                        @include('kabar.partials.place-thumb', ['place' => $hot, 'size' => 'size-12'])
                        <span class="min-w-0 flex-1">
                            <span class="block truncate text-sm font-bold text-ink group-hover:text-brand">{{ $hot->name }}</span>
                            <span class="block truncate text-xs text-ink-muted">{{ $hot->category?->name }} &middot; {{ $hot->district?->name }}</span>
                            <span class="text-xs font-semibold text-open">
                                @if ($hot->post_total > 0){{ $hot->post_total }} postingan bulan ini @elseif ($hot->averageRating() !== null)★ {{ number_format($hot->averageRating(), 1, ',', '.') }} &middot; {{ $hot->review_count }} review @else Populer @endif
                            </span>
                        </span>
                    </a>
                </li>
            @endforeach
        </ul>
    </section>
@endif

<section class="relative overflow-hidden rounded-2xl bg-gradient-to-br from-brand-soft to-surface-high p-5">
    <span class="inline-flex items-center gap-1 rounded-full bg-brand-container px-2.5 py-1 text-[11px] font-bold text-white">+{{ $submissionPoints }} poin kontribusi</span>
    <h2 class="mt-2 text-base font-bold">Tahu tempat yang belum terdaftar?</h2>
    <p class="mt-1 text-sm leading-relaxed text-ink-soft">Usulkan kedai, kuliner, atau tempat nongkrong favoritmu. Setelah disetujui Admin, kamu dapat poin kontribusi.</p>
    <div class="mt-4 flex flex-col gap-2">
        <a href="{{ route('submissions.create') }}" class="inline-flex min-h-11 items-center justify-center rounded-xl bg-brand px-4 text-sm font-bold text-white shadow-sm transition-colors hover:bg-brand-strong">Usulkan tempat</a>
        @auth
            <a href="{{ route('posts.create') }}" class="inline-flex min-h-10 items-center justify-center rounded-xl bg-white/80 px-4 text-sm font-semibold text-brand transition-colors hover:bg-white">Tulis postingan</a>
        @endauth
    </div>
</section>
