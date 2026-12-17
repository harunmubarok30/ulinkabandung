@php
    // Pemilik terverifikasi tidak boleh menandai review tempatnya (ReviewPolicy::markHelpful); dicek sekali per halaman.
    $managesPlace = $place->isManagedBy(auth()->user());
@endphp
@foreach ($reviews as $review)
    @php
        $mine = auth()->id() === $review->user_id;
        $anonymous = $review->user?->isAnonymized();
    @endphp
    <article id="review-{{ $review->public_id }}" class="rounded-2xl border {{ $mine ? 'border-amber-300 bg-amber-50/40' : 'border-line/40' }} p-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex items-center gap-2">
                @if (! $anonymous && $review->user?->avatar_url)
                    <img src="{{ $review->user->avatar_url }}" alt="" referrerpolicy="no-referrer" class="size-8 rounded-full object-cover">
                @else
                    <span class="flex size-8 items-center justify-center rounded-full bg-stone-200 text-sm font-semibold text-ink-soft">{{ $anonymous ? '–' : mb_strtoupper(mb_substr($review->user?->name ?? '?', 0, 1)) }}</span>
                @endif
                <div>
                    <p class="text-sm font-semibold">{{ $review->user?->name ?? 'Pengguna terhapus' }} @if ($mine)<span class="text-xs font-normal text-brand">(Anda)</span>@endif</p>
                    <p class="text-xs text-ink-muted">{{ $review->published_at?->timezone('Asia/Jakarta')->translatedFormat('d M Y') }}@if ($review->version_no > 1) · diperbarui @endif</p>
                </div>
            </div>
            <div class="text-right">
                <p class="text-amber-500" aria-label="{{ $review->rating }} dari 5 bintang">{{ str_repeat('★', $review->rating) }}<span class="text-stone-300">{{ str_repeat('★', 5 - $review->rating) }}</span></p>
                @if ($review->isVerifiedVisitor())
                    <span class="inline-block rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-semibold text-emerald-700">✓ Pengunjung Terverifikasi</span>
                @endif
            </div>
        </div>

        @if ($review->body)
            <p class="mt-3 whitespace-pre-line text-sm text-ink-soft">{{ $review->body }}</p>
        @endif

        @if ($review->wifi_speed || $review->price_from || $review->has_socket !== null)
            <div class="mt-3 flex flex-wrap gap-1.5">
                <x-wifi-badge :speed="$review->wifi_speed" />
                @if ($review->has_socket !== null)
                    <span class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium {{ $review->has_socket ? 'bg-emerald-50 text-emerald-800' : 'bg-rose-50 text-rose-800' }}">{{ $review->has_socket ? '🔌 Ada stopkontak' : '🚫 Tidak ada stopkontak' }}</span>
                @endif
                <x-price-badge :amount="$review->price_from" prefix="Harga mulai" />
            </div>
        @endif

        @if ($review->photos->isNotEmpty())
            <div class="mt-3 flex flex-wrap gap-2">
                @foreach ($review->photos as $photo)
                    <a href="{{ $photo->url() }}" target="_blank" rel="noopener" class="block size-20 overflow-hidden rounded-xl bg-surface-container">
                        <img src="{{ $photo->thumbUrl() }}" alt="Foto review" loading="lazy" class="size-full object-cover">
                    </a>
                @endforeach
            </div>
        @endif

        @if ($mine)
            <p class="mt-3 text-xs text-ink-muted">{{ $review->helpful_count }} orang terbantu</p>
        @elseif ($managesPlace)
            <div class="mt-3 flex flex-wrap items-center gap-3 text-xs text-ink-muted">
                <span>👍 {{ $review->helpful_count }} orang terbantu</span>
                <span>{{ \App\Policies\ReviewPolicy::OWNER_CANNOT_MARK_HELPFUL }}</span>
                <a href="{{ route('owner.dashboard') }}" class="inline-flex min-h-9 items-center text-ink-soft underline hover:text-ink">Laporkan ke Admin lewat Dasbor Pemilik</a>
            </div>
        @else
            <div class="mt-3 flex flex-wrap items-center gap-3 text-xs"
                x-data="{ count: {{ (int) $review->helpful_count }}, voted: {{ ($review->voted ?? false) ? 'true' : 'false' }}, busy: false, error: '',
                    async vote() {
                        if (!authed) { window.location = loginUrl; return; }
                        this.busy = true; this.error = '';
                        try {
                            const r = await fetch('{{ route('reviews.helpful', $review) }}', { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf() } });
                            const j = await r.json().catch(() => ({}));
                            if (r.ok) { this.count = j.helpful_count; this.voted = true; }
                            else if (r.status === 401) { window.location = loginUrl; }
                            else if (r.status === 419) { this.error = 'Sesi Anda kedaluwarsa. Muat ulang halaman lalu coba lagi.'; }
                            else if (r.status === 429) { this.error = 'Terlalu sering. Coba lagi sebentar lagi.'; }
                            else { this.error = j.message || 'Gagal menandai. Coba lagi.'; }
                        } catch {
                            this.error = 'Gagal menandai. Periksa koneksi Anda.';
                        } finally {
                            this.busy = false;
                        }
                    } }">
                <button type="button" @click="vote()" :disabled="busy || voted" :aria-pressed="voted.toString()"
                    class="inline-flex min-h-9 items-center gap-1 rounded-full border px-3 py-1.5 font-medium disabled:cursor-default"
                    :class="voted ? 'border-amber-300 bg-amber-50 text-brand' : 'border-line/70 hover:bg-surface-low'">
                    👍 <span x-text="voted ? 'Membantu' : 'Tandai membantu'">Tandai membantu</span> · <span x-text="count">{{ (int) $review->helpful_count }}</span>
                </button>
                <button type="button" @click="openReportReview('{{ route('reviews.report', $review) }}')" class="inline-flex min-h-9 items-center px-1 text-ink-muted underline hover:text-red-700">Laporkan</button>
                <p x-show="error" x-cloak x-text="error" role="alert" class="basis-full text-red-700"></p>
            </div>
        @endif
    </article>
@endforeach
