@extends('layouts.app')

@section('title', 'Terdekat')

@section('backWidth', 'max-w-xl')

@section('content')
    @php
        $base = fn (array $override = []) => array_filter(array_merge([
            'lat' => $lat, 'lng' => $lng, 'radius' => $radius === config('ulinkabandung.nearby_page_default_radius_m') ? null : $radius,
            'category' => $category, 'open_now' => $openNow ? 1 : null,
        ], $override), fn ($v) => $v !== null && $v !== '');
        $km = fn (int $m) => $m < 1000 ? $m.' m' : ($m / 1000).' km';
        $keep = array_filter(['category' => $category, 'radius' => $radius === config('ulinkabandung.nearby_page_default_radius_m') ? null : $radius, 'open_now' => $openNow ? 1 : null]);
        $nextRadius = collect($radii)->first(fn ($r) => $r > $radius);
        $chip = 'inline-flex min-h-10 shrink-0 items-center rounded-full border px-3.5 text-sm font-medium transition';
    @endphp
    <div class="flex flex-col gap-5" x-data="nearMe({ url: @js(route('nearby')), hasLocation: {{ $hasLocation ? 'true' : 'false' }}, params: @js((object) $keep) })">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold">Terdekat</h1>
                <p class="mt-1 text-sm text-ink-muted">Rekomendasi tempat di sekitar Anda, diurutkan dari yang paling dekat.</p>
            </div>
            @if ($hasLocation)
                <button type="button" @click="locate()" :disabled="state === 'asking'"
                    class="inline-flex min-h-11 items-center gap-2 rounded-2xl border border-line/70 bg-white px-4 text-sm font-semibold hover:bg-surface-low disabled:opacity-60">
                    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3"/><circle cx="12" cy="12" r="8"/></svg>
                    <span x-text="state === 'asking' ? 'Mencari lokasi…' : 'Perbarui lokasi'">Perbarui lokasi</span>
                </button>
            @endif
        </div>

        {{-- Pesan izin lokasi: dipakai baik saat belum ada lokasi maupun saat memperbarui lokasi. --}}
        <div x-show="['denied', 'timeout', 'unavailable', 'unsupported', 'insecure'].includes(state)" x-cloak role="alert"
            class="rounded-2xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900">
            <p x-show="state === 'denied'"><strong>Izin lokasi ditolak.</strong> Fitur Terdekat membutuhkan lokasi Anda. Izinkan lewat ikon gembok di sebelah alamat situs (Lokasi &rarr; Izinkan), lalu tekan tombol di bawah. Anda tetap bisa <a href="{{ route('search') }}" class="underline">mencari berdasarkan kecamatan</a>.</p>
            <p x-show="state === 'timeout'"><strong>Lokasi terlalu lama didapat.</strong> Pastikan GPS atau Wi-Fi aktif, lalu coba lagi.</p>
            <p x-show="state === 'unavailable'"><strong>Lokasi tidak dapat ditentukan.</strong> Periksa layanan lokasi di perangkat Anda, lalu coba lagi.</p>
            <p x-show="state === 'unsupported'"><strong>Peramban ini tidak mendukung lokasi.</strong> Gunakan peramban lain, atau <a href="{{ route('search') }}" class="underline">cari berdasarkan kecamatan</a>.</p>
            <p x-show="state === 'insecure'"><strong>Lokasi hanya bisa diminta lewat sambungan aman (https).</strong> Buka situs lewat alamat https, atau <a href="{{ route('search') }}" class="underline">cari berdasarkan kecamatan</a>.</p>
        </div>

        @unless ($hasLocation)
            {{-- Syarat fitur: tanpa lokasi tidak ada tempat yang ditampilkan. --}}
            <section class="mx-auto flex w-full max-w-xl flex-col items-center gap-4 rounded-2xl border border-line/40 bg-white px-6 py-10 text-center" aria-labelledby="judul-izin">
                <span class="flex size-16 items-center justify-center rounded-full bg-amber-100 text-brand" aria-hidden="true">
                    <svg class="size-8" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M12 21s-7-6.2-7-11a7 7 0 1 1 14 0c0 4.8-7 11-7 11Z"/><circle cx="12" cy="10" r="2.5"/></svg>
                </span>
                <h2 id="judul-izin" class="text-lg font-bold">Aktifkan lokasi untuk melihat tempat terdekat</h2>
                <p class="text-sm text-ink-soft">Kami memakai lokasi Anda hanya untuk menghitung jarak ke tempat-tempat di sekitar. Lokasi tidak disimpan di server dan tidak dibagikan.</p>
                <button type="button" @click="locate()" :disabled="state === 'asking' || state === 'insecure' || state === 'unsupported'"
                    class="inline-flex min-h-12 items-center gap-2 rounded-2xl bg-brand px-6 text-sm font-semibold text-white hover:bg-brand-strong disabled:opacity-60">
                    <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3"/><circle cx="12" cy="12" r="8"/></svg>
                    <span x-text="state === 'asking' ? 'Menunggu izin lokasi…' : (['denied', 'timeout', 'unavailable'].includes(state) ? 'Coba lagi' : 'Aktifkan lokasi saya')">Aktifkan lokasi saya</span>
                </button>
                <p x-show="state === 'asking'" x-cloak class="text-xs text-ink-muted">Pilih &ldquo;Izinkan&rdquo; pada kotak izin lokasi di peramban Anda.</p>
            </section>
        @else
            {{-- Filter: jangkauan, kategori, buka sekarang. Semuanya tautan biasa agar tetap bekerja tanpa JavaScript. --}}
            <div class="flex flex-col gap-3">
                <div class="flex flex-wrap items-center gap-2" role="group" aria-label="Jangkauan">
                    <span class="mr-1 text-sm font-medium text-ink-soft">Jangkauan</span>
                    @foreach ($radii as $r)
                        <a href="{{ route('nearby', $base(['radius' => $r === config('ulinkabandung.nearby_page_default_radius_m') ? null : $r])) }}"
                            @if ($r === $radius) aria-current="true" @endif
                            class="{{ $chip }} {{ $r === $radius ? 'border-brand bg-brand text-white' : 'border-line/70 bg-white hover:border-amber-400' }}">{{ $km($r) }}</a>
                    @endforeach
                </div>
                <div class="flex flex-wrap items-center gap-2" role="group" aria-label="Kategori">
                    <a href="{{ route('nearby', $base(['category' => null])) }}" @if (! $category) aria-current="true" @endif
                        class="{{ $chip }} {{ ! $category ? 'border-brand bg-brand text-white' : 'border-line/70 bg-white hover:border-amber-400' }}">Semua</a>
                    @foreach ($categories as $c)
                        <a href="{{ route('nearby', $base(['category' => $c->code])) }}" @if ($category === $c->code) aria-current="true" @endif
                            class="{{ $chip }} {{ $category === $c->code ? 'border-brand bg-brand text-white' : 'border-line/70 bg-white hover:border-amber-400' }}">{{ $c->name }}</a>
                    @endforeach
                    <a href="{{ route('nearby', $base(['open_now' => $openNow ? null : 1])) }}" @if ($openNow) aria-current="true" @endif
                        class="{{ $chip }} {{ $openNow ? 'border-emerald-700 bg-emerald-700 text-white' : 'border-emerald-300 bg-white text-emerald-800 hover:bg-emerald-50' }}">&#9679; Buka sekarang</a>
                </div>
            </div>

            @if ($outsideMessage)
                <p class="rounded-2xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900" role="status">
                    <strong>Lokasi Anda di luar area layanan.</strong> {{ $outsideMessage }}
                </p>
            @endif

            <p class="text-sm font-medium" aria-live="polite">
                {{ number_format($results->total(), 0, ',', '.') }} tempat dalam {{ $km($radius) }} dari lokasi Anda
            </p>

            @if ($results->isEmpty())
                <div class="rounded-2xl border border-dashed border-line/70 bg-white p-8 text-center">
                    <p class="font-semibold">Belum ada tempat dalam jangkauan ini.</p>
                    <p class="mt-1 text-sm text-ink-muted">Perbesar jangkauan, lepas filter kategori, atau usulkan tempat yang belum terdaftar.</p>
                    <div class="mt-4 flex flex-wrap justify-center gap-2">
                        @if ($nextRadius)
                            <a href="{{ route('nearby', $base(['radius' => $nextRadius])) }}" class="rounded-full bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-strong">Perbesar ke {{ $km($nextRadius) }}</a>
                        @endif
                        <a href="{{ route('submissions.create') }}" class="rounded-full border border-line/70 px-4 py-2 text-sm font-semibold hover:bg-surface-low">Usulkan tempat</a>
                    </div>
                </div>
            @else
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-4">
                    @foreach ($results as $place)
                        <x-place-card :place="$place" />
                    @endforeach
                </div>
                <div>{{ $results->links() }}</div>
            @endif
        @endunless
    </div>
@endsection
