@extends('layouts.app')

@section('title', 'Usulan saya')

@section('content')
    @php
        $badge = ['PENDING' => ['Menunggu tinjauan', 'bg-amber-100 text-brand'], 'APPROVED' => ['Disetujui', 'bg-emerald-100 text-emerald-800'], 'REJECTED' => ['Ditolak', 'bg-red-100 text-red-800']];
    @endphp
    <div class="flex flex-col gap-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold">Usulan saya</h1>
                <p class="mt-1 text-sm text-ink-muted">Pantau status usulan tempat baru Anda.</p>
            </div>
            <a href="{{ route('submissions.create') }}" class="rounded-full bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-strong">Usulkan tempat</a>
        </div>

        @forelse ($submissions as $s)
            <article class="rounded-2xl border border-line/40 bg-white p-4">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="font-semibold">{{ $s->name }}</h2>
                    <span class="flex items-center gap-1.5">
                        @if ($s->status !== \App\Enums\SubmissionStatus::PENDING && $s->reviewed_at && ($seenBefore === null || $s->reviewed_at->gt($seenBefore)))
                            <span class="rounded-full bg-brand px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide text-white">Baru</span>
                        @endif
                        <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $badge[$s->status->value][1] }}">{{ $badge[$s->status->value][0] }}</span>
                    </span>
                </div>
                <p class="mt-1 text-sm text-ink-muted">{{ $s->category->name }} &middot; {{ $s->district->name }} &middot; diajukan {{ $s->created_at->timezone('Asia/Jakarta')->translatedFormat('d M Y') }}</p>
                @if ($s->review_rating !== null)
                    <p class="mt-2 text-sm text-ink-soft">Review Anda: <span class="text-amber-600">{{ str_repeat('★', $s->review_rating) }}</span>
                        @if ($s->status === \App\Enums\SubmissionStatus::PENDING) &middot; tayang setelah usulan disetujui
                        @elseif ($s->status === \App\Enums\SubmissionStatus::APPROVED) &middot; sudah tayang
                        @else &middot; tidak ditayangkan @endif
                    </p>
                    @if ($s->review_wifi_speed || $s->review_price_from)
                        <div class="mt-1.5 flex flex-wrap gap-1.5">
                            <x-wifi-badge :speed="$s->review_wifi_speed" />
                            <x-price-badge :amount="$s->review_price_from" prefix="Harga mulai" />
                        </div>
                    @endif
                @endif
                @if ($s->status === \App\Enums\SubmissionStatus::APPROVED && $s->place)
                    <p class="mt-2 text-sm"><a class="text-brand underline" href="{{ route('places.show', $s->place) }}">Lihat halaman tempat</a></p>
                @elseif ($s->status === \App\Enums\SubmissionStatus::REJECTED)
                    <p class="mt-2 rounded-xl bg-red-50 p-3 text-sm text-red-800">Alasan: {{ $s->review_note }}
                        @if ($s->place) <a class="underline" href="{{ route('places.show', $s->place) }}">Tempat ini sudah terdaftar &rarr;</a> @endif
                    </p>
                @endif
            </article>
        @empty
            <p class="rounded-2xl border border-dashed border-line/70 bg-white p-8 text-center text-sm text-ink-muted">Belum ada usulan.</p>
        @endforelse

        {{ $submissions->links() }}
    </div>
@endsection
