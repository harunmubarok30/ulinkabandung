@php
    $tags = \App\Enums\SuitabilityTag::options();
@endphp
<form method="GET" action="{{ route('search') }}" class="flex flex-col gap-3 rounded-xl border border-stone-200 bg-white p-4"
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
            <span class="font-medium">Cari tempat</span>
            <input type="search" name="q" value="{{ $criteria->q }}" maxlength="100" placeholder="Nama tempat, mis. kopi, bakso…"
                class="rounded-lg border border-stone-300 px-3 py-2">
        </label>
        <label class="flex flex-col gap-1 text-sm sm:w-44">
            <span class="font-medium">Kategori</span>
            <select name="category" class="rounded-lg border border-stone-300 px-3 py-2">
                <option value="">Semua</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->code }}" @selected($criteria->category === $category->code)>{{ $category->name }}</option>
                @endforeach
            </select>
        </label>
        <label class="flex flex-col gap-1 text-sm sm:w-44">
            <span class="font-medium">Kecamatan</span>
            <select name="district" class="rounded-lg border border-stone-300 px-3 py-2">
                <option value="">Semua</option>
                @foreach ($districts as $district)
                    <option value="{{ $district->id }}" @selected($criteria->district === $district->id)>{{ $district->name }}</option>
                @endforeach
            </select>
        </label>
        <button type="submit" class="rounded-lg bg-stone-900 px-5 py-2 text-sm font-semibold text-white hover:bg-stone-700">Cari</button>
    </div>

    <div class="flex flex-wrap items-center gap-x-4 gap-y-2 text-sm">
        <span class="font-medium text-stone-600">Cocok untuk:</span>
        <label class="inline-flex items-center gap-1.5">
            <input type="radio" name="suitability" value="" @checked($criteria->suitability === null) class="size-4"> Semua
        </label>
        @foreach ($tags as $value => $label)
            <label class="inline-flex items-center gap-1.5">
                <input type="radio" name="suitability" value="{{ $value }}" @checked($criteria->suitability === $value) class="size-4"> {{ $label }}
            </label>
        @endforeach
        <label class="ml-auto inline-flex items-center gap-1.5 font-medium">
            <input type="checkbox" name="open_now" value="1" @checked($criteria->openNow) class="size-4 rounded"> Buka sekarang
        </label>
    </div>
</form>
