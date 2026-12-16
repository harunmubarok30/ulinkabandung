{{-- Kerangka halaman legal (privasi, syarat): judul, pengantar, bagian bernomor, dan tautan ke dokumen lainnya. --}}
<article class="mx-auto flex max-w-3xl flex-col gap-6">
    <header class="rounded-3xl border border-line/40 bg-gradient-to-br from-amber-50/90 via-surface to-orange-50/60 p-6 shadow-sm md:p-8">
        <h1 class="font-heading text-2xl font-extrabold md:text-3xl">{{ $heading }}</h1>
        <p class="mt-2 text-sm leading-relaxed text-ink-soft">{{ $intro }}</p>
        <p class="mt-3 text-xs text-ink-muted">Berlaku sejak 24 November 2026.</p>
    </header>

    @foreach ($sections as $i => [$title, $points])
        <section class="rounded-2xl border border-line/40 bg-white p-5 shadow-2xs">
            <h2 class="text-base font-bold md:text-lg">{{ $i + 1 }}. {{ $title }}</h2>
            <ul class="mt-3 flex list-disc flex-col gap-2 pl-5 text-sm leading-relaxed text-ink-soft marker:text-brand">
                @foreach ($points as $point)
                    <li>{{ $point }}</li>
                @endforeach
            </ul>
        </section>
    @endforeach

    @if (config('ulinkabandung.contact_email'))
        <section class="rounded-2xl border border-line/40 bg-white p-5 shadow-2xs">
            <h2 class="text-base font-bold md:text-lg">Kontak pengelola</h2>
            <p class="mt-2 text-sm leading-relaxed text-ink-soft">
                Pertanyaan atau permintaan terkait data pribadi:
                <a href="mailto:{{ config('ulinkabandung.contact_email') }}" class="font-semibold text-brand underline">{{ config('ulinkabandung.contact_email') }}</a>
            </p>
        </section>
    @endif

    <p class="text-sm text-ink-soft">
        Lihat juga <a href="{{ route($other[0]) }}" class="inline-flex min-h-9 items-center font-semibold text-brand hover:underline">{{ $other[1] }}</a>
        &middot; <a href="{{ route('help') }}" class="inline-flex min-h-9 items-center font-semibold text-brand hover:underline">Bantuan &amp; FAQ</a>
    </p>
</article>
