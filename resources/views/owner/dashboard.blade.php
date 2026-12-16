@extends('layouts.app')

@section('title', 'Tempat saya')

@section('content')
    @php
        $statusBadge = [
            'PUBLISHED' => ['Tayang', 'bg-emerald-100 text-emerald-800'],
            'UNDER_MODERATION' => ['Dilaporkan, ditinjau', 'bg-amber-100 text-brand'],
            'HIDDEN' => ['Dihapus', 'bg-red-100 text-red-800'],
        ];
        $filterUrl = fn (array $override) => route('owner.dashboard', array_filter(array_merge([
            'tempat' => $selected?->slug, 'bintang' => $stars,
        ], $override), fn ($v) => $v !== null && $v !== ''));
        $chip = 'inline-flex min-h-10 items-center rounded-full border px-3.5 text-sm font-medium transition';
    @endphp
    <div class="flex flex-col gap-6">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold">Tempat saya</h1>
                <p class="mt-1 text-sm text-ink-muted">Pantau review dan reviewer di tempat yang Anda kelola.</p>
            </div>
            <a href="{{ route('moderation.index') }}"
                class="inline-flex min-h-11 items-center gap-2 rounded-2xl border px-4 text-sm font-semibold {{ $openCases > 0 ? 'border-amber-400 bg-amber-50 text-amber-900' : 'border-line/70 bg-white' }}">
                Laporan Penilaian Tempat
                <span class="rounded-full px-2 py-0.5 text-xs {{ $openCases > 0 ? 'bg-amber-500 text-white' : 'bg-surface-container text-ink-muted' }}">{{ $openCases }}</span>
            </a>
        </div>

        @if ($places->isEmpty())
            <div class="rounded-2xl border border-dashed border-line/70 bg-white p-8 text-center">
                <p class="font-semibold">Belum ada tempat yang Anda kelola.</p>
                <p class="mt-1 text-sm text-ink-muted">Buka halaman tempat Anda lalu pilih &ldquo;Klaim tempat ini&rdquo; beserta bukti kepemilikan. Setelah Admin menyetujui, tempat muncul di sini.</p>
            </div>
        @else
            {{-- Ringkasan per tempat --}}
            <section aria-labelledby="judul-tempat" class="flex flex-col gap-3">
                <h2 id="judul-tempat" class="text-lg font-bold">Tempat yang Anda kelola</h2>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($places as $place)
                        @php($avg = $place->averageRating())
                        <article class="flex flex-col gap-2 rounded-2xl border bg-white p-4 {{ $selected?->id === $place->id ? 'border-amber-400 ring-1 ring-amber-300' : 'border-line/40' }}">
                            <div>
                                <h3 class="font-semibold">{{ $place->name }}</h3>
                                <p class="text-xs text-ink-muted">{{ $place->category->name ?? '' }} &middot; {{ $place->district->name ?? '' }}</p>
                            </div>
                            <p class="text-sm">
                                @if ($avg !== null)
                                    <span class="font-semibold text-brand">★ {{ number_format($avg, 1, ',', '.') }}</span>
                                    <span class="text-ink-muted">dari {{ $place->review_count }} review</span>
                                @else
                                    <span class="text-ink-muted">Belum ada review</span>
                                @endif
                            </p>
                            @php($startPrice = $place->startingPrice())
                            @if ($place->wifi_speed || $startPrice)
                                <div class="flex flex-wrap gap-1.5">
                                    <x-wifi-badge :speed="$place->wifi_speed" :votes="$place->wifi_votes" />
                                    @if ($startPrice)
                                        <x-price-badge :amount="$startPrice['amount']" :estimated="$startPrice['estimated']" :votes="$startPrice['votes']" />
                                    @endif
                                </div>
                            @endif
                            <div class="mt-auto flex flex-wrap gap-2 text-sm">
                                <a href="{{ $filterUrl(['tempat' => $place->slug]) }}" class="inline-flex min-h-10 items-center rounded-xl border border-line/70 px-3 font-medium hover:bg-surface-low">Lihat review</a>
                                <a href="{{ route('owner.places.edit', $place) }}" class="inline-flex min-h-10 items-center rounded-xl border border-amber-400 bg-amber-50 px-3 font-medium text-amber-900 hover:bg-amber-100">Ubah info</a>
                                <a href="{{ route('places.show', $place) }}" class="inline-flex min-h-10 items-center rounded-xl px-3 text-brand hover:underline">Halaman publik</a>
                            </div>
                        </article>
                    @endforeach
                </div>
            </section>

            {{-- Postingan Komunitas tentang tempat yang dikelola: pemilik dapat melaporkannya ke Admin (menunggu take down). --}}
            <section aria-labelledby="judul-komunitas" x-data class="flex flex-col gap-3 rounded-2xl border border-line/40 bg-white p-4 sm:p-5">
                <div class="flex flex-wrap items-end justify-between gap-2">
                    <div>
                        <h2 id="judul-komunitas" class="text-lg font-bold">Postingan komunitas tentang tempat Anda</h2>
                        <p class="text-xs text-ink-muted">Postingan yang tidak sesuai bisa dilaporkan ke Admin. Postingan tetap tayang sampai Admin menyetujui take down.</p>
                    </div>
                    @if ($selected)
                        <a href="{{ route('posts.index', ['tempat' => $selected->slug]) }}" class="inline-flex min-h-9 items-center text-sm font-semibold text-brand hover:underline">Lihat semua</a>
                    @endif
                </div>
                @if ($communityPosts->isEmpty())
                    <p class="rounded-xl border border-dashed border-line/70 p-5 text-center text-sm text-ink-muted">Belum ada postingan komunitas tentang tempat Anda.</p>
                @else
                    <ul class="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-3">
                        @foreach ($communityPosts as $communityPost)
                            <li class="flex min-w-0 gap-3 rounded-xl bg-surface-low p-3">
                                @if ($communityPost->photos->first())
                                    <img src="{{ $communityPost->photos->first()->thumbUrl() }}" alt="" loading="lazy" class="size-16 shrink-0 rounded-lg object-cover">
                                @endif
                                <div class="flex min-w-0 flex-1 flex-col gap-1">
                                    <p class="line-clamp-2 text-sm leading-snug">{{ $communityPost->body }}</p>
                                    <p class="truncate text-xs text-ink-muted">{{ $communityPost->user?->isAnonymized() ? 'Pengguna terhapus' : $communityPost->user?->name }} &middot; {{ $communityPost->place?->name }} &middot; {{ $communityPost->created_at->locale('id')->diffForHumans() }}</p>
                                    <div class="mt-auto flex flex-wrap items-center gap-x-3 gap-y-1 text-xs">
                                        <a href="{{ route('posts.show', $communityPost) }}" class="inline-flex min-h-8 items-center font-semibold text-brand hover:underline">Lihat</a>
                                        @if (in_array($communityPost->id, $reportedPostIds, true))
                                            <span class="rounded-full bg-amber-100 px-2 py-0.5 font-semibold text-brand-container">Sudah dilaporkan</span>
                                        @else
                                            <button type="button" class="inline-flex min-h-8 items-center font-semibold text-red-700 hover:underline"
                                                @click="$dispatch('open-report', { url: @js(route('owner.posts.report', $communityPost)), label: 'postingan ini ke Admin', owner: true })">Laporkan ke Admin</button>
                                        @endif
                                    </div>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif

                @if ($postReports->isNotEmpty())
                    <div class="border-t border-line/30 pt-3">
                        <h3 class="mb-2 text-sm font-bold">Laporan postingan Anda ke Admin</h3>
                        <ul class="flex flex-col divide-y divide-line/30 text-sm">
                            @foreach ($postReports as $postReport)
                                @php([$reportLabel, $reportTone] = ['OPEN' => ['Menunggu persetujuan Admin', 'bg-amber-100 text-brand-container'], 'HIDDEN' => ['Disetujui · postingan diturunkan', 'bg-emerald-100 text-emerald-800'], 'DISMISSED' => ['Ditolak Admin · postingan tetap tayang', 'bg-surface-container text-ink-soft']][$postReport->status->value === 'OPEN' ? 'OPEN' : ($postReport->decision?->value ?? 'DISMISSED')])
                                <li class="flex flex-col items-start gap-1.5 py-2.5 sm:flex-row sm:items-center sm:justify-between sm:gap-3">
                                    <div class="w-full min-w-0 sm:flex-1">
                                        <p class="truncate">{{ $postReport->post ? \Illuminate\Support\Str::limit($postReport->post->body, 90) : 'Postingan sudah dihapus' }}</p>
                                        <p class="text-xs text-ink-muted">{{ $postReport->post?->place?->name }} &middot; dilaporkan {{ $postReport->created_at->locale('id')->diffForHumans() }}@if ($postReport->resolved_at) &middot; diputus {{ $postReport->resolved_at->locale('id')->diffForHumans() }}@endif</p>
                                    </div>
                                    <span class="shrink-0 rounded-full px-2.5 py-1 text-xs font-semibold {{ $reportTone }}">{{ $reportLabel }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </section>

            <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_20rem]">
                {{-- Daftar review --}}
                <section aria-labelledby="judul-review" class="flex min-w-0 flex-col gap-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h2 id="judul-review" class="text-lg font-bold">
                            Review {{ $selected ? 'di '.$selected->name : 'terbaru' }}
                            <span class="text-sm font-normal text-ink-muted">({{ number_format($reviews->total(), 0, ',', '.') }})</span>
                        </h2>
                        @if ($selected)
                            <a href="{{ $filterUrl(['tempat' => null]) }}" class="text-sm text-brand hover:underline">Semua tempat</a>
                        @endif
                    </div>
                    <div class="flex flex-wrap gap-2" role="group" aria-label="Saring menurut bintang">
                        <a href="{{ $filterUrl(['bintang' => null]) }}" @if (! $stars) aria-current="true" @endif
                            class="{{ $chip }} {{ ! $stars ? 'border-brand bg-brand text-white' : 'border-line/70 bg-white hover:border-amber-400' }}">Semua</a>
                        @foreach ([5, 4, 3, 2, 1] as $n)
                            <a href="{{ $filterUrl(['bintang' => $n]) }}" @if ($stars === $n) aria-current="true" @endif
                                class="{{ $chip }} {{ $stars === $n ? 'border-brand bg-brand text-white' : 'border-line/70 bg-white hover:border-amber-400' }}">{{ $n }} ★</a>
                        @endforeach
                    </div>

                    @forelse ($reviews as $review)
                        <article class="rounded-2xl border border-line/40 bg-white p-4">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <p class="text-sm">
                                    <span class="font-semibold">{{ $review->user?->name ?? 'Pengguna terhapus' }}</span>
                                    <span class="text-amber-500" aria-label="{{ $review->rating }} dari 5">{{ str_repeat('★', $review->rating) }}<span class="text-stone-300">{{ str_repeat('★', 5 - $review->rating) }}</span></span>
                                </p>
                                <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $statusBadge[$review->status->value][1] }}">{{ $statusBadge[$review->status->value][0] }}</span>
                            </div>
                            <p class="mt-1 text-xs text-ink-muted">
                                @unless ($selected) {{ $review->place->name }} &middot; @endunless
                                {{ $review->published_at->timezone('Asia/Jakarta')->translatedFormat('d M Y H.i') }} WIB
                                &middot; {{ $review->helpful_count }} membantu
                                @if ($review->photos->isNotEmpty()) &middot; {{ $review->photos->count() }} foto @endif
                            </p>
                            @if ($review->status === \App\Enums\ReviewStatus::HIDDEN)
                                @php($deletedAt = \Illuminate\Support\Carbon::parse($review->deleted_at ?? $review->updated_at)->timezone('Asia/Jakarta'))
                                <p class="mt-2 rounded-xl bg-red-50 px-3 py-2 text-sm text-red-800">
                                    Komentar ini sudah dihapus pada {{ $deletedAt->translatedFormat('d M H.i') }} WIB dan tidak tampil lagi di halaman publik.
                                    Informasi ini hilang pukul {{ $deletedAt->copy()->addHours((int) config('ulinkabandung.moderation.deleted_notice_hours'))->format('H.i') }} WIB, lalu komentar terhapus permanen.
                                </p>
                            @elseif ($review->body)
                                <p class="mt-2 whitespace-pre-line text-sm text-ink-soft">{{ $review->body }}</p>
                            @else
                                <p class="mt-2 text-sm italic text-ink-muted">Hanya rating, tanpa teks.</p>
                            @endif
                            @if ($review->status !== \App\Enums\ReviewStatus::HIDDEN && ($review->wifi_speed || $review->price_from))
                                <div class="mt-2 flex flex-wrap gap-1.5">
                                    <x-wifi-badge :speed="$review->wifi_speed" />
                                    <x-price-badge :amount="$review->price_from" prefix="Harga mulai" />
                                </div>
                            @endif

                            {{-- Laporkan ke Admin: Admin memutus tayang atau dihapus; review tetap tayang selama ditinjau. --}}
                            @if ($review->reported_to_admin)
                                <p class="mt-3 inline-flex items-center gap-1.5 rounded-xl bg-sky-50 px-3 py-1.5 text-xs font-semibold text-sky-800">
                                    <span aria-hidden="true">&#9873;</span> Sudah dilaporkan ke Admin, menunggu keputusan
                                </p>
                            @elseif ($review->status !== \App\Enums\ReviewStatus::HIDDEN && $review->user_id !== auth()->id())
                                <div class="mt-3" x-data="{ open: {{ old('review') === $review->public_id ? 'true' : 'false' }} }">
                                    <button type="button" @click="open = !open" :aria-expanded="open"
                                        class="inline-flex min-h-10 items-center gap-1.5 rounded-xl border border-red-200 px-3 text-sm font-medium text-red-700 hover:bg-red-50">
                                        <span aria-hidden="true">&#9873;</span> Laporkan ke Admin
                                    </button>
                                    <form x-show="open" x-cloak method="POST" action="{{ route('owner.reviews.report', $review) }}" class="mt-3 flex flex-col gap-2 rounded-xl border border-line/40 bg-surface p-3 text-sm">
                                        @csrf
                                        <input type="hidden" name="review" value="{{ $review->public_id }}">
                                        <label class="flex flex-col gap-1">
                                            <span class="font-medium">Alasan</span>
                                            <select name="reason" required class="rounded-xl border border-line/70 bg-white px-3 py-2">
                                                <option value="FAKE" @selected(old('reason') === 'FAKE')>Palsu / bukan pengunjung sungguhan</option>
                                                <option value="SPAM" @selected(old('reason') === 'SPAM')>Spam atau promosi</option>
                                                <option value="SARA" @selected(old('reason') === 'SARA')>SARA, kasar, atau menghina</option>
                                                <option value="OTHER" @selected(old('reason') === 'OTHER')>Lainnya</option>
                                            </select>
                                        </label>
                                        <label class="flex flex-col gap-1">
                                            <span class="font-medium">Jelaskan kepada Admin (10–500 karakter)</span>
                                            <textarea name="note" required minlength="10" maxlength="500" rows="3" class="rounded-xl border border-line/70 bg-white px-3 py-2" placeholder="Mis. tidak ada transaksi pada tanggal itu, atau isi review menyerang pribadi.">{{ old('review') === $review->public_id ? old('note') : '' }}</textarea>
                                        </label>
                                        <p class="text-xs text-ink-muted">Review tetap tayang selama ditinjau. Admin yang memutus: tetap tayang atau dihapus.</p>
                                        <div class="flex gap-2">
                                            <button class="min-h-10 rounded-xl bg-red-600 px-4 font-semibold text-white hover:bg-red-700">Kirim laporan</button>
                                            <button type="button" @click="open = false" class="min-h-10 rounded-xl px-4 hover:bg-surface-container">Batal</button>
                                        </div>
                                    </form>
                                </div>
                            @endif
                        </article>
                    @empty
                        <p class="rounded-2xl border border-dashed border-line/70 bg-white p-8 text-center text-sm text-ink-muted">Belum ada review yang cocok.</p>
                    @endforelse

                    <div>{{ $reviews->links() }}</div>
                </section>

                {{-- Reviewer teraktif --}}
                <aside aria-labelledby="judul-reviewer" class="flex flex-col gap-3">
                    <h2 id="judul-reviewer" class="text-lg font-bold">Reviewer teraktif</h2>
                    @if ($reviewers->isEmpty())
                        <p class="rounded-2xl border border-dashed border-line/70 bg-white p-5 text-sm text-ink-muted">Belum ada reviewer.</p>
                    @else
                        <ol class="flex flex-col divide-y divide-line/30 rounded-2xl border border-line/40 bg-white">
                            @foreach ($reviewers as $r)
                                <li class="flex items-center justify-between gap-3 px-4 py-3 text-sm">
                                    <span class="min-w-0 truncate font-medium">{{ $r->name ?? 'Pengguna terhapus' }}</span>
                                    <span class="shrink-0 text-xs text-ink-muted">{{ $r->total }} review &middot; <span class="text-brand">★ {{ number_format((float) $r->avg_rating, 1, ',', '.') }}</span></span>
                                </li>
                            @endforeach
                        </ol>
                    @endif
                </aside>
            </div>
        @endif
    </div>
    @include('kabar.partials.report-modal')
@endsection
