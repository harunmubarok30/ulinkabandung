@php
    $tags = \App\Enums\SuitabilityTag::options();
    $needsMap = \App\Data\SearchCriteria::NEEDS;
    $chip = 'inline-flex min-h-10 shrink-0 items-center whitespace-nowrap rounded-full border border-line/70 bg-white px-3.5 py-1.5 text-xs font-medium text-ink-soft shadow-2xs transition-colors hover:border-brand-container hover:text-brand peer-checked:border-brand peer-checked:bg-brand peer-checked:text-white peer-focus-visible:ring-2 peer-focus-visible:ring-brand-container';
    $categoryName = $criteria->category ? $categories->firstWhere('code', $criteria->category)?->name : null;
    $districtName = $criteria->district ? $districts->firstWhere('id', $criteria->district)?->name : null;
    $tagLabel = $criteria->suitability ? ($tags[$criteria->suitability] ?? null) : null;
    $without = fn (string ...$keys) => route('search', array_diff_key($criteria->toQuery(), array_flip($keys)));
@endphp
<form method="GET" action="{{ route('search') }}" class="flex flex-col gap-3.5 rounded-2xl border border-line/40 bg-white p-3 shadow-2xs md:p-4"
    x-data="{ locating: false, locate() {
        if (!navigator.geolocation) return;
        this.locating = true;
        navigator.geolocation.getCurrentPosition(
            p => { this.$refs.lat.value = p.coords.latitude.toFixed(6); this.$refs.lng.value = p.coords.longitude.toFixed(6); this.locating = false; },
            () => { this.locating = false; },
            { timeout: 5000 });
    } }" x-init="locate()">
    <input type="hidden" name="lat" x-ref="lat" value="{{ $criteria->lat }}">
    <input type="hidden" name="lng" x-ref="lng" value="{{ $criteria->lng }}">
    @if ($criteria->category)
        <input type="hidden" name="category" value="{{ $criteria->category }}">
    @endif
    @if ($criteria->view === 'map')
        <input type="hidden" name="view" value="map">
    @endif

    <div class="grid grid-cols-[minmax(0,1fr)_auto] gap-2 md:flex md:items-center">
        <label class="relative col-span-2 flex grow items-center">
            <span class="sr-only">Cari tempat</span>
            <svg class="pointer-events-none absolute left-3.5 size-5 text-ink-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
            <input type="search" name="q" value="{{ $criteria->q }}" maxlength="100" placeholder="Cari nama tempat atau kawasan, mis. kopi, Dago…"
                class="h-11 w-full rounded-xl border border-line/70 bg-white pl-11 pr-4 text-base md:h-12 md:text-sm text-ink placeholder:text-ink-muted focus:border-brand-container focus:outline-none focus:ring-2 focus:ring-brand-container/20">
        </label>
        <label class="relative flex min-w-0 items-center md:w-56">
            <span class="sr-only">Kecamatan</span>
            <svg class="pointer-events-none absolute left-3.5 size-4 text-brand" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 21s-7-6.2-7-11a7 7 0 0 1 14 0c0 4.8-7 11-7 11Z"/><circle cx="12" cy="10" r="2.5"/></svg>
            <select name="district" class="h-11 w-full rounded-xl md:h-12 border border-line/70 bg-white pl-10 pr-3 text-sm focus:border-brand-container focus:outline-none focus:ring-2 focus:ring-brand-container/20">
                <option value="">Seluruh Kota Bandung</option>
                @foreach ($districts as $district)
                    <option value="{{ $district->id }}" @selected($criteria->district === $district->id)>{{ $district->name }}</option>
                @endforeach
            </select>
        </label>
        <button type="submit" class="h-11 rounded-xl bg-brand px-5 text-sm font-bold text-white shadow-sm transition-all hover:bg-brand-strong hover:shadow md:h-12 md:px-6"><span class="md:hidden">Cari</span><span class="hidden md:inline">Perbarui pencarian</span></button>
    </div>

    <div data-drag-scroll class="relative -mx-3 flex items-center gap-2 overflow-x-auto px-3 text-sm no-scrollbar md:mx-0 md:flex-wrap md:overflow-visible md:px-0" role="group" aria-label="Cocok untuk">
        <span class="mr-1 shrink-0 text-[11px] font-medium uppercase tracking-wider text-ink-muted">Cocok untuk</span>
        <label class="cursor-pointer">
            <input type="radio" name="suitability" value="" @checked($criteria->suitability === null) class="peer sr-only">
            <span class="{{ $chip }}">Semua</span>
        </label>
        @foreach ($tags as $value => $label)
            <label class="cursor-pointer">
                <input type="radio" name="suitability" value="{{ $value }}" @checked($criteria->suitability === $value) class="peer sr-only">
                <span class="{{ $chip }}">{{ $label }}</span>
            </label>
        @endforeach
        <label class="shrink-0 cursor-pointer md:ml-auto">
            <input type="checkbox" name="open_now" value="1" @checked($criteria->openNow) class="peer sr-only">
            <span class="inline-flex min-h-10 items-center gap-1.5 whitespace-nowrap rounded-full border border-emerald-200 bg-emerald-50/80 px-3.5 py-1.5 text-xs font-semibold text-open transition-colors peer-checked:border-open peer-checked:bg-open peer-checked:text-white peer-focus-visible:ring-2 peer-focus-visible:ring-open">
                <span aria-hidden="true">●</span> Buka sekarang
            </span>
        </label>
        @foreach ($needsMap as $needValue => $needLabel)
            <label class="shrink-0 cursor-pointer">
                <input type="checkbox" name="needs[]" value="{{ $needValue }}" @checked(in_array($needValue, $criteria->needs, true)) class="peer sr-only">
                <span class="{{ $chip }}">{{ $needLabel }}</span>
            </label>
        @endforeach
    </div>

    @if (! $criteria->isEmpty())
        <div class="flex flex-wrap items-center gap-2 border-t border-line/30 pt-3 text-xs" aria-label="Filter terpasang">
            <span class="font-semibold text-ink-muted">Filter terpasang:</span>
            @foreach ([
                ['Kata kunci: '.$criteria->q, $criteria->q, ['q']],
                [$categoryName, $criteria->category, ['category']],
                [$districtName, $criteria->district, ['district']],
                [$tagLabel, $criteria->suitability, ['suitability']],
                ['Buka sekarang', $criteria->openNow, ['open_now']],
            ] as [$label, $active, $keys])
                @if ($active && $label)
                    <a href="{{ $without(...$keys) }}" class="inline-flex items-center gap-1.5 min-h-9 rounded-full bg-ink px-3 py-1.5 font-semibold text-white hover:bg-brand-strong" aria-label="Hapus filter {{ $label }}">
                        {{ $label }} <span aria-hidden="true">&times;</span>
                    </a>
                @endif
            @endforeach
            @foreach ($criteria->needs as $need)
                <a href="{{ route('search', array_filter(['needs' => array_values(array_diff($criteria->needs, [$need])) ?: null] + $criteria->toQuery(), fn ($v) => $v !== null)) }}"
                    class="inline-flex min-h-9 items-center gap-1.5 rounded-full bg-ink px-3 py-1.5 font-semibold text-white hover:bg-brand-strong" aria-label="Hapus filter {{ $needsMap[$need] }}">
                    {{ $needsMap[$need] }} <span aria-hidden="true">&times;</span>
                </a>
            @endforeach
            <a href="{{ route('search') }}" class="inline-flex min-h-9 items-center px-1 font-semibold text-brand underline-offset-2 hover:underline">Reset semua</a>
        </div>
    @endif
</form>
