@php
    $tags = \App\Enums\SuitabilityTag::options();
    $categoryNames = $categories->pluck('name', 'code');
    $hintFor = fn (string $value) => collect(\App\Enums\SuitabilityTag::from($value)->categoryCodes())
        ->map(fn ($code) => $categoryNames[$code] ?? null)->filter()->implode(' / ');
@endphp
{{-- Kotak cari di hero beranda: satu baris cari, filter kategori/kecamatan bisa dilipat, "Cocok untuk" berupa pil. --}}
<form method="GET" action="{{ route('search') }}" class="flex flex-col gap-3"
    x-data="{ open: false, locating: false, locate() {
        if (!navigator.geolocation) return;
        this.locating = true;
        navigator.geolocation.getCurrentPosition(
            p => { this.$refs.lat.value = p.coords.latitude.toFixed(6); this.$refs.lng.value = p.coords.longitude.toFixed(6); this.locating = false; },
            () => { this.locating = false; },
            { timeout: 5000 });
    } }" x-init="locate()">
    <input type="hidden" name="lat" x-ref="lat" value="{{ $criteria->lat }}">
    <input type="hidden" name="lng" x-ref="lng" value="{{ $criteria->lng }}">

    <div class="flex gap-2">
        <label class="relative min-w-0 grow">
            <span class="sr-only">Cari tempat</span>
            <svg class="pointer-events-none absolute left-3 top-1/2 size-5 sm:left-3.5 -translate-y-1/2 text-ink-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
            <input type="search" name="q" value="{{ $criteria->q }}" maxlength="100" placeholder="Kopi, Dago…"
                class="h-12 w-full rounded-2xl border border-line/70 bg-white pl-10 pr-3 text-base sm:pl-11 sm:pr-4 text-ink shadow-xs placeholder:text-ink-muted focus:border-brand-container focus:outline-none focus:ring-2 focus:ring-brand-container/20 sm:text-sm">
        </label>
        <button type="button" @click="open = !open" :aria-expanded="open" aria-controls="home-filters"
            class="inline-flex h-12 shrink-0 items-center gap-1.5 rounded-2xl border border-line/70 bg-white px-3 text-xs sm:px-4 font-semibold text-ink-soft shadow-xs transition-colors hover:bg-amber-50/50">
            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 6h16M7 12h10M10 18h4"/></svg>
            <span class="hidden sm:inline">Filter</span><span class="sr-only sm:hidden">Filter</span>
        </button>
        <button type="submit" class="h-12 shrink-0 rounded-2xl bg-brand px-4 text-xs sm:px-6 font-bold tracking-wide text-white shadow-sm transition-all hover:bg-brand-strong hover:shadow">Cari</button>
    </div>

    <div id="home-filters" x-show="open" x-cloak x-transition class="grid gap-3 sm:grid-cols-2">
        <label class="flex flex-col gap-1 text-sm">
            <span class="font-medium">Kategori</span>
            <select name="category" class="rounded-xl border border-line/70 bg-white px-3 py-2">
                <option value="">Semua</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->code }}" @selected($criteria->category === $category->code)>{{ $category->name }}</option>
                @endforeach
            </select>
        </label>
        <label class="flex flex-col gap-1 text-sm">
            <span class="font-medium">Kecamatan</span>
            <select name="district" class="rounded-xl border border-line/70 bg-white px-3 py-2">
                <option value="">Semua</option>
                @foreach ($districts as $district)
                    <option value="{{ $district->id }}" @selected($criteria->district === $district->id)>{{ $district->name }}</option>
                @endforeach
            </select>
        </label>
    </div>

    <div class="flex flex-wrap items-center gap-2 text-sm" role="group" aria-label="Cocok untuk">
        <span class="mr-1 text-[11px] font-medium uppercase tracking-wider text-ink-muted">Cocok untuk</span>
        @foreach ($tags as $value => $label)
            <label class="cursor-pointer">
                <input type="radio" name="suitability" value="{{ $value }}" @checked($criteria->suitability === $value) class="peer sr-only">
                <span title="Menampilkan: {{ $hintFor($value) }}" class="inline-flex min-h-10 items-center rounded-full border border-line/70 bg-white px-3.5 py-1.5 text-xs font-medium text-ink-soft shadow-2xs transition-colors hover:border-brand-container hover:text-brand peer-checked:border-brand peer-checked:bg-brand peer-checked:text-white peer-focus-visible:ring-2 peer-focus-visible:ring-brand-container">{{ $label }}</span>
            </label>
        @endforeach
        <label class="cursor-pointer">
            <input type="checkbox" name="open_now" value="1" @checked($criteria->openNow) class="peer sr-only">
            <span class="inline-flex min-h-10 items-center gap-1.5 rounded-full border border-emerald-200 bg-emerald-50/80 px-3.5 py-1.5 text-xs font-semibold text-open transition hover:bg-emerald-50 peer-checked:border-open peer-checked:bg-open peer-checked:text-white peer-focus-visible:ring-2 peer-focus-visible:ring-emerald-500">
                <span aria-hidden="true">●</span> Buka sekarang
            </span>
        </label>
    </div>
    @if ($criteria->suitability && isset($tags[$criteria->suitability]))
        <p class="text-xs text-ink-soft">Cocok untuk {{ mb_strtolower($tags[$criteria->suitability]) }}: menampilkan {{ $hintFor($criteria->suitability) }} serta tempat yang dipilih pengunjung.</p>
    @endif
</form>
