@php
    $tags = \App\Enums\SuitabilityTag::options();
@endphp
<form method="GET" action="{{ route('search') }}" class="flex flex-col gap-3.5 rounded-2xl border border-line/40 bg-white p-4 shadow-2xs md:p-5"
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
    @if ($criteria->view === 'map')
        <input type="hidden" name="view" value="map">
    @endif

    <div class="flex flex-col gap-3 sm:flex-row sm:items-end">
        <label class="flex grow flex-col gap-1 text-sm">
            <span class="text-xs font-semibold text-ink-soft">Cari tempat</span>
            <input type="search" name="q" value="{{ $criteria->q }}" maxlength="100" placeholder="Nama tempat, mis. kopi, bakso…"
                class="h-11 rounded-2xl border border-line/70 bg-white px-4 text-ink placeholder:text-ink-muted focus:border-brand-container focus:outline-none focus:ring-2 focus:ring-brand-container/20">
        </label>
        <label class="flex flex-col gap-1 text-sm sm:w-44">
            <span class="text-xs font-semibold text-ink-soft">Kategori</span>
            <select name="category" class="h-11 rounded-2xl border border-line/70 bg-white px-3 focus:border-brand-container focus:outline-none focus:ring-2 focus:ring-brand-container/20">
                <option value="">Semua</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->code }}" @selected($criteria->category === $category->code)>{{ $category->name }}</option>
                @endforeach
            </select>
        </label>
        <label class="flex flex-col gap-1 text-sm sm:w-44">
            <span class="text-xs font-semibold text-ink-soft">Kecamatan</span>
            <select name="district" class="h-11 rounded-2xl border border-line/70 bg-white px-3 focus:border-brand-container focus:outline-none focus:ring-2 focus:ring-brand-container/20">
                <option value="">Semua</option>
                @foreach ($districts as $district)
                    <option value="{{ $district->id }}" @selected($criteria->district === $district->id)>{{ $district->name }}</option>
                @endforeach
            </select>
        </label>
        <button type="submit" class="h-11 rounded-2xl bg-brand px-6 text-xs font-bold tracking-wide text-white shadow-sm transition-all hover:bg-brand-strong hover:shadow">Cari</button>
    </div>

    <div class="flex flex-wrap items-center gap-2 text-sm" role="group" aria-label="Cocok untuk">
        <span class="mr-1 text-[11px] font-medium uppercase tracking-wider text-ink-muted">Cocok untuk</span>
        @php($pill = 'inline-flex min-h-10 items-center rounded-full border border-line/70 bg-white px-3.5 py-1.5 text-xs font-medium text-ink-soft shadow-2xs transition-colors hover:border-brand-container hover:text-brand peer-checked:border-brand peer-checked:bg-brand peer-checked:text-white peer-focus-visible:ring-2 peer-focus-visible:ring-brand-container')
        <label class="cursor-pointer">
            <input type="radio" name="suitability" value="" @checked($criteria->suitability === null) class="peer sr-only">
            <span class="{{ $pill }}">Semua</span>
        </label>
        @foreach ($tags as $value => $label)
            <label class="cursor-pointer">
                <input type="radio" name="suitability" value="{{ $value }}" @checked($criteria->suitability === $value) class="peer sr-only">
                <span class="{{ $pill }}">{{ $label }}</span>
            </label>
        @endforeach
        <label class="cursor-pointer sm:ml-auto">
            <input type="checkbox" name="open_now" value="1" @checked($criteria->openNow) class="peer sr-only">
            <span class="inline-flex min-h-10 items-center gap-1.5 rounded-full border border-emerald-200 bg-emerald-50/80 px-3.5 py-1.5 text-xs font-semibold text-open transition-colors peer-checked:border-open peer-checked:bg-open peer-checked:text-white peer-focus-visible:ring-2 peer-focus-visible:ring-open">
                <span aria-hidden="true">●</span> Buka sekarang
            </span>
        </label>
    </div>
</form>
