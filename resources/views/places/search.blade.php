@extends('layouts.app')

@section('title', $criteria->q ? 'Cari: '.$criteria->q : 'Jelajah tempat')

@section('content')
    @php
        $isMap = $criteria->view === 'map';
        $query = $criteria->toQuery();
        $markers = $results->getCollection()
            ->map(fn ($p) => [
                'lat' => (float) $p->lat, 'lng' => (float) $p->lng, 'name' => $p->name, 'slug' => $p->slug, 'url' => route('places.show', $p),
                'category' => $p->category->name ?? null, 'district' => $p->district->name ?? null,
                'rating' => $p->averageRating(), 'reviews' => (int) $p->review_count,
                'wifi' => $p->wifi_speed?->value, 'price' => $p->startingPrice()['amount'] ?? null, 'priceEstimated' => $p->startingPrice()['estimated'] ?? false,
            ])
            ->values();
    @endphp
    <div class="flex flex-col gap-5">
        @include('places.partials.search-form')

        <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="text-sm font-semibold text-ink" aria-live="polite">{{ number_format($results->total(), 0, ',', '.') }} tempat ditemukan</p>
            <div class="inline-flex overflow-hidden rounded-full border border-line/70 bg-white text-xs font-semibold shadow-2xs" role="group" aria-label="Tampilan hasil">
                <a href="{{ route('search', array_diff_key($query, ['view' => 1])) }}"
                    class="px-5 py-2 pointer-coarse:py-3 transition-colors {{ $isMap ? 'text-ink-soft hover:bg-amber-50' : 'bg-brand text-white' }}">Daftar</a>
                <a href="{{ route('search', $query + ['view' => 'map']) }}"
                    class="px-5 py-2 pointer-coarse:py-3 transition-colors {{ $isMap ? 'bg-brand text-white' : 'text-ink-soft hover:bg-amber-50' }}">Peta</a>
            </div>
        </div>

        @if ($results->isEmpty())
            <div class="rounded-3xl border border-dashed border-line bg-white p-8 text-center">
                <p class="font-heading text-lg font-bold">Tidak ada tempat yang cocok.</p>
                <p class="mt-1 text-sm text-ink-soft">Coba kata kunci lain, kurangi filter, atau usulkan tempat yang belum terdaftar.</p>
                <a href="{{ route('submissions.create') }}" class="mt-4 inline-block rounded-full bg-brand px-6 py-2.5 text-xs font-bold text-white shadow-sm transition-colors hover:bg-brand-strong">Usulkan tempat ini</a>
            </div>

            @if ($nearby->isNotEmpty())
                <section>
                    <h2 class="mb-3 text-xl font-bold">Tempat terdekat (dalam 5 km)</h2>
                    <div class="grid gap-4 sm:grid-cols-3">
                        @foreach ($nearby as $place)
                            <x-place-card :place="$place" />
                        @endforeach
                    </div>
                </section>
            @endif
        @else
            @if ($isMap)
                <div id="map" data-markers="{{ json_encode($markers) }}" data-detail-url="{{ route('map.place', ['place' => '__slug__']) }}"
                    class="z-0 h-96 w-full overflow-hidden rounded-3xl border border-line/50 shadow-xs"></div>
            @endif

            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($results as $place)
                    <x-place-card :place="$place" />
                @endforeach
            </div>

            <div>{{ $results->links() }}</div>
        @endif
    </div>
@endsection
