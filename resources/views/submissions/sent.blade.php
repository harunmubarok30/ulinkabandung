@extends('layouts.app')

@section('title', 'Status usulan tempat')

@section('content')
    @php
        use App\Enums\SubmissionStatus;

        $pending = $submission->status === SubmissionStatus::PENDING;
        $approved = $submission->status === SubmissionStatus::APPROVED;
        $rejected = $submission->status === SubmissionStatus::REJECTED;
        $code = 'UKB-'.str_pad((string) $submission->id, 5, '0', STR_PAD_LEFT);
        $sentAt = $submission->created_at->timezone('Asia/Jakarta');
        $firstName = trim(explode(' ', (string) auth()->user()->name)[0]);
        $stage = $pending ? 2 : 3;
        $markers = [['lat' => $pin->lat, 'lng' => $pin->lng, 'name' => $submission->name, 'url' => $approved && $submission->place ? route('places.show', $submission->place) : null]];
    @endphp

    <div class="mx-auto flex max-w-[1200px] flex-col gap-6">
        {{-- Bilah atas: kembali, judul, kode usulan, dan dua aksi cepat --}}
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div class="flex items-center gap-3">
                <a href="{{ route('submissions.index') }}" aria-label="Kembali ke Usulan saya"
                    class="flex size-10 items-center justify-center rounded-full bg-white text-ink-soft shadow-sm transition-colors hover:text-brand">&larr;</a>
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="font-heading text-lg font-semibold">Status usulan tempat</span>
                        <span class="inline-flex items-center gap-1 rounded-full bg-open-soft px-2.5 py-0.5 text-[10px] font-semibold tracking-wide text-open">ID: {{ $code }}</span>
                    </div>
                    <p class="text-xs text-ink-soft">{{ $submission->district->name }} &bull; Diajukan {{ $sentAt->translatedFormat('d M Y') }}</p>
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-3">
                <a href="{{ route('submissions.create') }}" class="inline-flex items-center gap-2 rounded-xl bg-white px-4 py-2.5 text-sm font-semibold shadow-sm transition-colors hover:bg-surface-container">+ Usulkan tempat baru</a>
                <a href="{{ route('submissions.index') }}" class="inline-flex items-center gap-2 rounded-xl bg-brand-container px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition-colors hover:bg-brand">Kelola usulan saya</a>
            </div>
        </div>

        <div class="grid grid-cols-1 items-start gap-8 lg:grid-cols-12">
            <div class="flex flex-col gap-6 lg:col-span-8">
                {{-- 1. Kartu perayaan --}}
                <section class="relative flex flex-col items-center overflow-hidden rounded-2xl bg-white p-6 text-center shadow-sm sm:p-10" aria-labelledby="judul-terkirim">
                    <div class="pointer-events-none absolute -left-24 -top-24 size-64 rounded-full bg-brand-soft/70 blur-3xl" aria-hidden="true"></div>
                    <div class="pointer-events-none absolute -right-20 -top-20 size-64 rounded-full bg-open-soft/60 blur-3xl" aria-hidden="true"></div>
                    <div class="relative mb-5" aria-hidden="true">
                        <div class="flex size-24 items-center justify-center rounded-full bg-gradient-to-br from-brand-soft via-amber-100 to-brand/10 p-2.5">
                            <div class="flex size-full items-center justify-center rounded-full {{ $rejected ? 'bg-red-600' : 'bg-brand-container' }} text-white shadow-md">
                                <svg class="size-11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round">@if ($rejected)<path d="M18 6 6 18M6 6l12 12"/>@else<path d="m5 12.5 4.5 4.5L19 7.5"/>@endif</svg>
                            </div>
                        </div>
                    </div>
                    <div class="relative mb-3 inline-flex items-center gap-2 rounded-full {{ $rejected ? 'bg-red-50 text-red-800' : 'bg-open-soft text-open' }} px-3.5 py-1.5 text-sm font-semibold tracking-wide">
                        {{ $pending ? 'Usulan berhasil terkirim!' : ($approved ? 'Usulan disetujui!' : 'Usulan belum dapat disetujui') }}
                    </div>
                    <h1 id="judul-terkirim" class="relative mb-3 text-2xl font-bold tracking-tight sm:text-3xl">
                        @if ($rejected) Terima kasih sudah berkontribusi, {{ $firstName }} @else Terima kasih, {{ $firstName }}! 🎉 @endif
                    </h1>
                    <p class="relative mx-auto max-w-xl leading-relaxed text-ink-soft">
                        @if ($pending)
                            Usulan <strong>{{ $submission->name }}</strong> sedang ditinjau Admin untuk menjaga keaslian dan keakuratan data tempat di UlinKaBandung.
                        @elseif ($approved)
                            <strong>{{ $submission->name }}</strong> sudah tayang di direktori UlinKaBandung dan bisa dicari serta di-review semua orang.
                        @else
                            <strong>{{ $submission->name }}</strong> belum dapat ditayangkan. Alasannya ada di tahap tinjauan di bawah.
                        @endif
                    </p>
                    <div class="relative mt-6 flex w-full max-w-md flex-wrap items-center justify-center gap-x-6 gap-y-2 rounded-xl bg-surface-low/60 px-4 py-3 text-xs text-ink-soft">
                        <span class="flex items-center gap-2"><span class="text-open" aria-hidden="true">✓</span> Target tinjauan &le; 3 hari</span>
                        @if ($pending)
                            <span class="flex items-center gap-2"><span class="text-brand-container" aria-hidden="true">★</span> +{{ config('ulinkabandung.contribution.points.submission_approved') }} poin bila disetujui</span>
                        @endif
                        @if ($submission->review_rating !== null)
                            <span class="flex items-center gap-2"><span class="text-brand-container" aria-hidden="true">✎</span> Review Anda ikut tayang bila disetujui</span>
                        @endif
                    </div>
                </section>

                {{-- 2. Jalur tinjauan --}}
                <section class="rounded-2xl bg-white p-6 shadow-sm sm:p-8" aria-labelledby="judul-jalur">
                    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <span class="text-[10px] font-semibold uppercase tracking-wider text-ink-muted">Pemantauan tinjauan</span>
                            <h2 id="judul-jalur" class="mt-0.5 text-xl font-bold">Jalur tinjauan usulan</h2>
                        </div>
                        <span class="rounded-full bg-brand-soft px-3 py-1 text-sm font-bold text-brand-container">TAHAP {{ $stage }} DARI 3</span>
                    </div>

                    <ol class="relative flex flex-col gap-8 pl-4 before:absolute before:bottom-6 before:left-7 before:top-4 before:w-0.5 before:bg-line/50 before:content-[''] sm:pl-6 sm:before:left-9">
                        <li class="relative flex items-start gap-4 sm:gap-6">
                            <span class="z-10 flex size-8 shrink-0 items-center justify-center rounded-full bg-open text-white shadow-sm ring-4 ring-white" aria-hidden="true">✓</span>
                            <div class="flex-1 rounded-xl bg-surface-low/40 p-4 sm:p-5">
                                <div class="mb-1 flex flex-wrap items-center justify-between gap-2">
                                    <span class="font-semibold">Usulan dikirim</span>
                                    <span class="flex items-center gap-1 text-xs font-semibold text-open"><span class="size-1.5 rounded-full bg-open"></span>{{ $sentAt->translatedFormat('d M Y, H.i') }} WIB</span>
                                </div>
                                <p class="text-sm text-ink-soft">Formulir dan titik lokasi ({{ number_format($pin->lat, 4, ',', '') }}, {{ number_format($pin->lng, 4, ',', '') }}) berhasil diterima server UlinKaBandung.</p>
                                <div class="mt-3 flex flex-wrap gap-2 text-[11px] text-ink">
                                    <span class="rounded bg-white px-2.5 py-1 shadow-xs">Titik lokasi tersimpan</span>
                                    @if (count($facilities) > 0)<span class="rounded bg-white px-2.5 py-1 shadow-xs">{{ count($facilities) }} fasilitas terdata</span>@endif
                                    @if (! empty($submission->opening_hours))<span class="rounded bg-white px-2.5 py-1 shadow-xs">Jam buka terdata</span>@endif
                                    @if ($submission->is_owner)<span class="rounded bg-white px-2.5 py-1 shadow-xs">Bukti kepemilikan terlampir</span>@endif
                                    @if ($submission->possible_duplicate)<span class="rounded bg-amber-100 px-2.5 py-1 text-brand">Ada kemiripan dengan tempat lain</span>@endif
                                </div>
                            </div>
                        </li>

                        <li class="relative flex items-start gap-4 sm:gap-6">
                            <span class="z-10 flex size-8 shrink-0 items-center justify-center rounded-full {{ $pending ? 'animate-pulse bg-amber-600' : ($rejected ? 'bg-red-600' : 'bg-open') }} text-white shadow-sm ring-4 ring-white" aria-hidden="true">{{ $pending ? '…' : ($rejected ? '✕' : '✓') }}</span>
                            <div class="flex-1 rounded-xl {{ $pending ? 'bg-brand-soft/40' : ($rejected ? 'bg-red-50/60' : 'bg-surface-low/40') }} p-4 sm:p-5">
                                <div class="mb-1 flex flex-wrap items-center justify-between gap-2">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="font-semibold">Tinjauan Admin</span>
                                        <span class="rounded-md {{ $pending ? 'bg-amber-600' : ($rejected ? 'bg-red-600' : 'bg-open') }} px-2 py-0.5 text-[10px] font-semibold uppercase text-white">{{ $pending ? 'Sedang diproses' : ($rejected ? 'Ditolak' : 'Selesai') }}</span>
                                    </div>
                                    <span class="text-xs font-medium {{ $pending ? 'text-amber-700' : 'text-ink-soft' }}">
                                        {{ $pending ? 'Target maks. 3 hari' : $submission->reviewed_at?->timezone('Asia/Jakarta')->translatedFormat('d M Y, H.i').' WIB' }}
                                    </span>
                                </div>
                                <p class="text-sm text-ink-soft">
                                    @if ($rejected && $submission->review_note)
                                        Alasan: {{ $submission->review_note }}
                                    @else
                                        Pemeriksaan kesesuaian titik peta, kemiripan dengan tempat yang sudah ada, serta kelengkapan data tempat.
                                    @endif
                                </p>
                            </div>
                        </li>

                        <li class="relative flex items-start gap-4 sm:gap-6">
                            <span class="z-10 flex size-8 shrink-0 items-center justify-center rounded-full {{ $approved ? 'bg-open text-white' : 'bg-surface-high text-ink-muted' }} shadow-sm ring-4 ring-white" aria-hidden="true">{{ $approved ? '✓' : '○' }}</span>
                            <div class="flex-1 rounded-xl bg-surface-low/20 p-4 sm:p-5 {{ $pending ? 'opacity-80' : '' }}">
                                <div class="mb-1 flex flex-wrap items-center justify-between gap-2">
                                    <span class="font-semibold {{ $pending ? 'text-ink-soft' : '' }}">Dipublikasikan</span>
                                    @if ($approved && $submission->place)
                                        <a href="{{ route('places.show', $submission->place) }}" class="text-xs font-semibold text-brand underline">Lihat halaman tempat</a>
                                    @endif
                                </div>
                                <p class="text-sm text-ink-soft">
                                    @if ($rejected)
                                        Usulan ini tidak ditayangkan. Anda dapat mengusulkan tempat lain atau memperbaiki data lalu mengusulkan ulang.
                                    @else
                                        Tempat tayang di direktori publik UlinKaBandung dan dapat dicari pengunjung{{ $submission->review_rating !== null ? ', bersama review Anda' : '' }}.
                                    @endif
                                </p>
                            </div>
                        </li>
                    </ol>
                </section>

                {{-- 3. Ringkasan data tempat --}}
                <section class="rounded-2xl bg-white p-6 shadow-sm sm:p-8" aria-labelledby="judul-ringkasan">
                    <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <span class="text-[10px] font-semibold uppercase tracking-wider text-ink-muted">Ringkasan data tempat</span>
                            <h2 id="judul-ringkasan" class="mt-0.5 text-lg font-bold">Detail tempat yang diusulkan</h2>
                        </div>
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-brand-soft px-3 py-1 text-[11px] font-semibold text-brand-container">
                            <span class="size-2 rounded-full bg-brand-container"></span>{{ $pending ? 'Baru saja diusulkan' : ($approved ? 'Sudah tayang' : 'Tidak ditayangkan') }}
                        </span>
                    </div>
                    <div class="flex flex-col gap-5 rounded-xl bg-surface-low/50 p-4 sm:flex-row">
                        @php($cover = $submission->category?->coverUrl())
                        <div class="relative h-36 w-full shrink-0 overflow-hidden rounded-lg bg-surface-container sm:w-48">
                            @if ($cover)
                                <img src="{{ $cover }}" alt="" loading="lazy" class="size-full object-cover">
                            @endif
                            <span class="absolute left-2 top-2 rounded bg-ink/80 px-2 py-0.5 text-[11px] font-semibold text-white backdrop-blur-md">{{ $submission->category->name }}</span>
                            @if ($cover)<span class="absolute bottom-2 left-2 rounded bg-black/40 px-1.5 py-0.5 text-[10px] text-white/90">Ilustrasi kategori</span>@endif
                        </div>
                        <div class="flex min-w-0 flex-1 flex-col justify-between">
                            <div>
                                <h3 class="mb-1 truncate text-lg font-semibold">{{ $submission->name }}</h3>
                                <p class="mb-2.5 flex items-center gap-1 text-xs text-ink-soft">
                                    <svg class="size-4 shrink-0 text-ink-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 21s-7-6.2-7-11a7 7 0 1 1 14 0c0 4.8-7 11-7 11Z"/><circle cx="12" cy="10" r="2.5"/></svg>
                                    <span class="truncate">{{ $submission->address ?: 'Alamat belum diisi' }} &middot; {{ $submission->district->name }}</span>
                                </p>
                                @if ($submission->review_body)
                                    <p class="line-clamp-2 text-sm text-ink-soft">&ldquo;{{ $submission->review_body }}&rdquo; <span class="text-xs text-ink-muted">&mdash; review Anda</span></p>
                                @endif
                            </div>
                            <div class="mt-4 flex flex-wrap items-center gap-2">
                                @if ($submission->review_rating !== null)
                                    <span class="rounded bg-surface-container px-2.5 py-1 text-[11px] font-semibold text-ink-soft"><span class="text-brand-container">{{ str_repeat('★', $submission->review_rating) }}</span> review Anda</span>
                                @endif
                                <x-wifi-badge :speed="$submission->review_wifi_speed" />
                                <x-price-badge :amount="$submission->review_price_from" prefix="Harga mulai" />
                                @foreach ($facilities as $facility)
                                    <span class="rounded bg-surface-container px-2.5 py-1 text-[11px] text-ink-soft">{{ $facility }}</span>
                                @endforeach
                            </div>
                        </div>
                    </div>
                </section>
            </div>

            <aside class="flex flex-col gap-6 lg:col-span-4" aria-label="Ringkasan kontribusi">
                <x-contribution-card :summary="$contribution" :bonus="$pending ? config('ulinkabandung.contribution.points.submission_approved') : null" />

                {{-- Statistik usulan milik pengguna --}}
                <section class="rounded-2xl bg-white p-6 shadow-sm" aria-labelledby="judul-statistik">
                    <div class="mb-4 flex items-center justify-between">
                        <h2 id="judul-statistik" class="font-bold">Statistik usulan Anda</h2>
                        <span class="text-[11px] text-ink-soft">Seluruh usulan</span>
                    </div>
                    <div class="grid grid-cols-3 gap-3">
                        <div class="flex flex-col rounded-xl bg-surface-low p-3">
                            <span class="mb-2 w-fit rounded bg-blue-50 px-1.5 py-0.5 text-[10px] font-bold text-blue-700">Aktif</span>
                            <span class="font-heading text-3xl font-black">{{ $stats['pending'] }}</span>
                            <span class="mt-1 text-[11px] leading-tight text-ink-soft">Menunggu tinjauan</span>
                        </div>
                        <div class="flex flex-col rounded-xl bg-surface-low p-3">
                            <span class="mb-2 w-fit rounded bg-open-soft px-1.5 py-0.5 text-[10px] font-bold text-open">Tayang</span>
                            <span class="font-heading text-3xl font-black">{{ $stats['approved'] }}</span>
                            <span class="mt-1 text-[11px] leading-tight text-ink-soft">Tempat terbit</span>
                        </div>
                        <div class="flex flex-col rounded-xl bg-surface-low p-3">
                            <span class="mb-2 w-fit rounded bg-brand-soft px-1.5 py-0.5 text-[10px] font-bold text-brand-container">Rerata</span>
                            <span class="font-heading text-3xl font-black">{{ $stats['avg_hours'] !== null ? $stats['avg_hours'].'j' : '–' }}</span>
                            <span class="mt-1 text-[11px] leading-tight text-ink-soft">Lama tinjauan</span>
                        </div>
                    </div>
                </section>

                {{-- Peta mini titik usulan --}}
                <section class="overflow-hidden rounded-2xl bg-white p-6 shadow-sm" aria-labelledby="judul-peta-usulan">
                    <div class="mb-3 flex items-center justify-between">
                        <h2 id="judul-peta-usulan" class="font-bold">Lokasi usulan di peta</h2>
                        <span class="text-[11px] font-semibold text-open">{{ $submission->district->name }}</span>
                    </div>
                    <div id="map" data-markers="{{ json_encode($markers) }}" class="z-0 mb-3 h-44 w-full overflow-hidden rounded-xl border border-line/40"></div>
                    <p class="text-xs leading-relaxed text-ink-soft">Admin akan mencocokkan titik ini dengan peta dan tempat yang sudah terdaftar di sekitarnya.</p>
                </section>

                <section class="rounded-2xl bg-surface-low p-5">
                    <h2 class="mb-2 flex items-center gap-2.5 font-bold text-brand">Prinsip kurasi UlinKaBandung</h2>
                    <p class="text-sm leading-relaxed text-ink-soft">Kami memprioritaskan data yang akurat, tempat yang ramah warga, dan tidak ada tempat ganda, supaya panduan ini tetap bisa dipercaya.</p>
                </section>
            </aside>
        </div>

        {{-- Baki navigasi bawah --}}
        <div class="flex flex-col items-center justify-between gap-4 rounded-2xl bg-white p-6 text-xs text-ink-soft shadow-sm sm:flex-row">
            <p class="flex items-center gap-3">
                <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-open-soft text-open" aria-hidden="true">
                    <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9M10.3 21a1.9 1.9 0 0 0 3.4 0"/></svg>
                </span>
                <span>Pantau statusnya kapan saja di halaman <a href="{{ route('submissions.index') }}" class="font-semibold text-brand underline">Usulan saya</a>.</span>
            </p>
            <div class="flex items-center gap-4">
                <a href="{{ route('search') }}" class="font-semibold text-ink hover:text-brand">Jelajahi tempat</a>
                <span class="text-line" aria-hidden="true">&bull;</span>
                <a href="{{ route('home') }}" class="font-bold text-brand hover:text-brand-strong">Kembali ke beranda</a>
            </div>
        </div>
    </div>
@endsection
