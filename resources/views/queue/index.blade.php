@extends('layouts.app')

@section('title', 'Antrean tempat')

@section('content')
    @php
        $kinds = ['CLOSED' => 'Tutup permanen', 'WRONG_INFO' => 'Info salah', 'DUPLICATE' => 'Duplikat', 'OTHER' => 'Lainnya'];
        $late = fn ($at) => $at->lt(now()->subDays(3));
    @endphp
    <div class="flex flex-col gap-8" x-data="{ tab: 'usulan' }">
        <div>
            <h1 class="text-2xl font-bold">Antrean tempat</h1>
            <p class="mt-1 text-sm text-stone-500">Target tinjauan 3 hari; yang lebih lama ditandai merah. <a href="{{ route('moderation.index') }}" class="text-amber-700 underline">Moderasi review &rarr;</a></p>
        </div>

        <div class="flex gap-2 border-b border-stone-200 text-sm">
            <button @click="tab = 'usulan'" :class="tab === 'usulan' ? 'border-b-2 border-stone-900 font-semibold' : 'text-stone-500'" class="px-3 py-2">Usulan tempat ({{ $submissions->count() }})</button>
            <button @click="tab = 'laporan'" :class="tab === 'laporan' ? 'border-b-2 border-stone-900 font-semibold' : 'text-stone-500'" class="px-3 py-2">Laporan &amp; klaim ({{ $reports->count() + $claims->count() }})</button>
        </div>

        {{-- FC-10B · usulan --}}
        <section x-show="tab === 'usulan'" class="flex flex-col gap-4">
            @forelse ($submissions as $s)
                <article class="rounded-xl border {{ $late($s->created_at) ? 'border-red-300' : 'border-stone-200' }} bg-white p-5" x-data="{ reject: false }">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h2 class="font-semibold">{{ $s->name }}</h2>
                        <div class="flex gap-2 text-xs font-semibold">
                            @if ($s->possible_duplicate)<span class="rounded-full bg-amber-100 px-2.5 py-0.5 text-amber-800">Kemungkinan duplikat</span>@endif
                            @if ($s->is_owner)<span class="rounded-full bg-sky-100 px-2.5 py-0.5 text-sky-800">Mengaku pemilik</span>@endif
                            @if ($late($s->created_at))<span class="rounded-full bg-red-100 px-2.5 py-0.5 text-red-700">&gt; 3 hari</span>@endif
                        </div>
                    </div>
                    <p class="mt-1 text-sm text-stone-500">{{ $s->category->name }} &middot; {{ $s->district->name }} &middot; oleh {{ $s->submitter->name }} &middot; {{ $s->created_at->timezone('Asia/Jakarta')->translatedFormat('d M Y') }}</p>
                    @if ($s->address)<p class="mt-1 text-sm">{{ $s->address }}</p>@endif
                    <p class="mt-1 text-sm"><a class="text-amber-700 underline" target="_blank" rel="noopener" href="https://www.openstreetmap.org/?mlat={{ $s->lat }}&mlon={{ $s->lng }}#map=18/{{ $s->lat }}/{{ $s->lng }}">Lihat pin di peta</a>
                        @if ($s->is_owner) &middot; <a class="text-amber-700 underline" target="_blank" href="{{ route('queue.evidence', ['kind' => 'usulan', 'id' => $s->id]) }}">Bukti kepemilikan</a>@endif</p>

                    @if ($s->review_rating !== null)
                        <div class="mt-3 rounded-lg border border-stone-200 bg-stone-50 p-3 text-sm">
                            <p class="font-semibold">Review pengusul <span class="font-normal text-stone-500">(tayang otomatis bila usulan disetujui)</span></p>
                            <p class="mt-1 text-amber-600" aria-label="{{ $s->review_rating }} dari 5">{{ str_repeat('★', $s->review_rating) }}<span class="text-stone-300">{{ str_repeat('★', 5 - $s->review_rating) }}</span></p>
                            @if (! empty($s->review_suitability))
                                <p class="mt-1 text-stone-600">Cocok untuk: {{ collect($s->review_suitability)->map(fn ($t) => \App\Enums\SuitabilityTag::tryFrom($t)?->label() ?? $t)->implode(', ') }}</p>
                            @endif
                            @if ($s->review_wifi_speed || $s->review_price_from)
                                <div class="mt-1.5 flex flex-wrap gap-1.5">
                                    <x-wifi-badge :speed="$s->review_wifi_speed" />
                                    <x-price-badge :amount="$s->review_price_from" prefix="Harga mulai" />
                                </div>
                            @endif
                            @if ($s->review_body)<p class="mt-1">&ldquo;{{ $s->review_body }}&rdquo;</p>@endif
                        </div>
                    @endif

                    @if (! empty($s->candidates))
                        <div class="mt-3 rounded-lg bg-amber-50 p-3 text-sm">
                            <p class="font-semibold text-amber-900">Kandidat duplikat:</p>
                            <ul class="mt-1 text-amber-900">
                                @foreach ($s->candidates as $c)
                                    <li>&bull; @if ($c['blocking'])<strong class="text-red-700">Sama persis &middot;</strong> @endif{{ $c['name'] }} ({{ $c['category'] }}, {{ $c['distance_m'] }} m{{ $c['district'] ? ', '.$c['district'] : '' }}, mirip {{ (int) ($c['similarity'] * 100) }}%){{ $c['type'] === 'submission' ? ' · usulan menunggu' : '' }}
                                        @if ($c['slug']) <a class="underline" target="_blank" href="{{ route('places.show', $c['slug']) }}">buka</a>@endif</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    <div class="mt-4 flex flex-wrap items-start gap-2">
                        <form method="POST" action="{{ route('queue.submissions.decide', $s) }}">@csrf
                            <button name="decision" value="approve" class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700">Setujui</button></form>
                        <button type="button" @click="reject = !reject" class="rounded-lg border border-stone-300 px-4 py-2 text-sm font-semibold hover:bg-stone-50">Tolak…</button>
                    </div>
                    <form x-show="reject" x-cloak method="POST" action="{{ route('queue.submissions.decide', $s) }}" class="mt-3 flex flex-col gap-2">@csrf
                        <input type="hidden" name="decision" value="reject">
                        <textarea name="note" required maxlength="500" rows="2" placeholder="Alasan penolakan (wajib)" class="rounded-lg border border-stone-300 px-3 py-2 text-sm"></textarea>
                        @if (! empty($s->candidates))
                            <select name="duplicate_of" class="rounded-lg border border-stone-300 px-3 py-2 text-sm">
                                <option value="">Bukan duplikat</option>
                                @foreach ($s->candidates as $c) @if ($c['type'] === 'place')<option value="{{ $c['id'] }}">Duplikat dari: {{ $c['name'] }}</option>@endif @endforeach
                            </select>
                        @endif
                        <button class="self-start rounded-lg bg-red-600 px-4 py-2 text-sm font-semibold text-white hover:bg-red-700">Tolak usulan</button>
                    </form>
                </article>
            @empty
                <p class="rounded-xl border border-dashed border-stone-300 bg-white p-8 text-center text-sm text-stone-500">Tidak ada usulan menunggu.</p>
            @endforelse
        </section>

        {{-- FC-10C · laporan info & klaim --}}
        <section x-show="tab === 'laporan'" x-cloak class="flex flex-col gap-4">
            @foreach ($reports as $r)
                <article class="rounded-xl border {{ $late($r->created_at) ? 'border-red-300' : 'border-stone-200' }} bg-white p-5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h2 class="font-semibold"><a class="hover:underline" href="{{ route('places.show', $r->place) }}">{{ $r->place->name }}</a></h2>
                        <span class="rounded-full bg-stone-100 px-2.5 py-0.5 text-xs font-semibold">Laporan: {{ $kinds[$r->kind->value] }}</span>
                    </div>
                    <p class="mt-1 text-sm text-stone-500">oleh {{ $r->reporter->name }} &middot; {{ $r->created_at->timezone('Asia/Jakarta')->translatedFormat('d M Y') }}</p>
                    @if ($r->note)<p class="mt-2 text-sm">&ldquo;{{ $r->note }}&rdquo;</p>@endif
                    <div class="mt-4 flex flex-wrap gap-2">
                        <form method="POST" action="{{ route('queue.reports.resolve', $r) }}" class="contents">@csrf
                            <button name="decision" value="close" onclick="return confirm('Tandai tempat ini tutup permanen?')" class="rounded-lg bg-red-600 px-4 py-2 text-sm font-semibold text-white hover:bg-red-700">Tutup permanen</button>
                            <button name="decision" value="dismiss" class="rounded-lg border border-stone-300 px-4 py-2 text-sm font-semibold hover:bg-stone-50">Tidak terbukti</button>
                        </form>
                        <a href="{{ route('queue.reports.fix', $r) }}" class="rounded-lg border border-amber-400 bg-amber-50 px-4 py-2 text-sm font-semibold text-amber-900 hover:bg-amber-100">Perbaiki data</a>
                    </div>
                </article>
            @endforeach

            @foreach ($claims as $c)
                <article class="rounded-xl border {{ $late($c->created_at) ? 'border-red-300' : 'border-stone-200' }} bg-white p-5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h2 class="font-semibold"><a class="hover:underline" href="{{ route('places.show', $c->place) }}">{{ $c->place->name }}</a></h2>
                        <span class="rounded-full bg-sky-100 px-2.5 py-0.5 text-xs font-semibold text-sky-800">Klaim pemilik</span>
                    </div>
                    <p class="mt-1 text-sm text-stone-500">oleh {{ $c->user->name }} &middot; {{ $c->created_at->timezone('Asia/Jakarta')->translatedFormat('d M Y') }}</p>
                    <p class="mt-1 text-sm"><a class="text-amber-700 underline" target="_blank" href="{{ route('queue.evidence', ['kind' => 'klaim', 'id' => $c->id]) }}">Buka bukti kepemilikan</a></p>
                    <form method="POST" action="{{ route('queue.claims.verify', $c) }}" class="mt-4 flex gap-2">@csrf
                        <button name="decision" value="valid" class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700">Bukti sah</button>
                        <button name="decision" value="invalid" class="rounded-lg border border-stone-300 px-4 py-2 text-sm font-semibold hover:bg-stone-50">Tolak klaim</button>
                    </form>
                </article>
            @endforeach

            @if ($reports->isEmpty() && $claims->isEmpty())
                <p class="rounded-xl border border-dashed border-stone-300 bg-white p-8 text-center text-sm text-stone-500">Tidak ada laporan atau klaim menunggu.</p>
            @endif
        </section>
    </div>
@endsection
