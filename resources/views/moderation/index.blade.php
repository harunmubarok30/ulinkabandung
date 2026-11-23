@extends('layouts.app')

@section('title', 'Moderasi review')

@section('content')
    @php
        $reasons = ['SPAM' => 'Spam', 'SARA' => 'SARA', 'FAKE' => 'Palsu', 'OTHER' => 'Lainnya'];
    @endphp
    <div class="flex flex-col gap-5">
        <div>
            <h1 class="text-2xl font-bold">{{ auth()->user()->isAdmin() ? 'Moderasi review' : 'Laporan review' }}</h1>
            <p class="mt-1 text-sm text-stone-500">
                @if (auth()->user()->isAdmin())
                    Kasus terbuka dari tenggat terdekat. Target tinjauan 24 jam. Keputusan bersifat final.
                    <a href="{{ route('queue.index') }}" class="text-amber-700 underline">Antrean tempat &rarr;</a>
                @else
                    Review di tempat Anda yang dilaporkan pengunjung. Target tinjauan 24 jam; keputusan bersifat final.
                    <a href="{{ route('owner.dashboard') }}" class="text-amber-700 underline">Tempat saya &rarr;</a>
                @endif
            </p>
        </div>

        @forelse ($cases as $case)
            @php
                $review = $case->review;
                $overdue = $case->due_at->isPast();
            @endphp
            <article class="rounded-xl border {{ $overdue ? 'border-red-300' : 'border-stone-200' }} bg-white p-5">
                @if ($case->isOwnerReport())
                    <p class="mb-3 inline-flex items-center gap-1.5 rounded-lg bg-sky-50 px-3 py-1.5 text-xs font-semibold text-sky-800">
                        <span aria-hidden="true">&#9873;</span> Dilaporkan pemilik tempat{{ $case->ownerReporter ? ': '.$case->ownerReporter->name : '' }} &middot; review masih tayang
                    </p>
                @endif
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <a href="{{ route('places.show', $review->place) }}" class="font-semibold hover:underline">{{ $review->place->name }}</a>
                    <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $overdue ? 'bg-red-100 text-red-700' : 'bg-stone-100 text-stone-600' }}">
                        {{ $overdue ? 'Lewat tenggat · ' : 'Tenggat ' }}{{ $case->due_at->timezone('Asia/Jakarta')->translatedFormat('d M H.i') }} WIB
                    </span>
                </div>

                <div class="mt-3 rounded-lg bg-stone-50 p-4">
                    <p class="text-sm"><span class="font-semibold">{{ $review->user?->name }}</span>
                        <span class="text-amber-500">{{ str_repeat('★', $review->rating) }}</span></p>
                    @if ($review->body)
                        <p class="mt-2 whitespace-pre-line text-sm text-stone-700">{{ $review->body }}</p>
                    @else
                        <p class="mt-2 text-sm italic text-stone-400">Hanya rating, tanpa teks.</p>
                    @endif
                    @if ($review->photos->isNotEmpty())
                        <div class="mt-3 flex flex-wrap gap-2">
                            @foreach ($review->photos as $photo)
                                <a href="{{ $photo->url() }}" target="_blank" rel="noopener" class="block size-20 overflow-hidden rounded-lg bg-stone-200">
                                    <img src="{{ $photo->thumbUrl() }}" alt="Foto review" class="size-full object-cover">
                                </a>
                            @endforeach
                        </div>
                    @endif
                </div>

                <div class="mt-3">
                    <p class="text-xs font-semibold uppercase tracking-wide text-stone-500">{{ $case->reports->count() }} laporan</p>
                    <ul class="mt-1 text-sm text-stone-700">
                        @foreach ($case->reports as $report)
                            <li>&bull; {{ $reasons[$report->reason->value] ?? $report->reason->value }}@if ($report->note): &ldquo;{{ $report->note }}&rdquo;@endif</li>
                        @endforeach
                    </ul>
                    <p class="mt-1 text-xs text-stone-400">Identitas pelapor sengaja tidak ditampilkan.</p>
                </div>

                <form method="POST" action="{{ route('moderation.resolve', $case) }}" class="mt-4 flex flex-wrap gap-2">
                    @csrf
                    <button name="decision" value="RESTORE" class="rounded-lg border border-stone-300 px-4 py-2 text-sm font-semibold hover:bg-stone-50">
                        Tidak melanggar &mdash; tayangkan kembali
                    </button>
                    <button name="decision" value="TAKEDOWN" onclick="return confirm('Hapus review ini? Review langsung hilang dari halaman publik dan terhapus permanen setelah {{ config('ulinkabandung.moderation.deleted_notice_hours') }} jam. Keputusan bersifat final.')"
                        class="rounded-lg bg-red-600 px-4 py-2 text-sm font-semibold text-white hover:bg-red-700">
                        Melanggar &mdash; hapus review
                    </button>
                </form>
            </article>
        @empty
            <p class="rounded-xl border border-dashed border-stone-300 bg-white p-10 text-center text-sm text-stone-500">Tidak ada kasus terbuka. 🎉</p>
        @endforelse
    </div>
@endsection
