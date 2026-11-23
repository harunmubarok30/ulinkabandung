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
            <p class="text-sm font-medium" aria-live="polite">{{ number_format($results->total(), 0, ',', '.') }} tempat ditemukan</p>
            <div class="inline-flex overflow-hidden rounded-lg border border-stone-300 text-sm" role="group" aria-label="Tampilan hasil">
                <a href="{{ route('search', array_diff_key($query, ['view' => 1])) }}"
                    class="px-4 py-1.5 pointer-coarse:py-3 {{ $isMap ? 'bg-white hover:bg-stone-50' : 'bg-stone-900 text-white' }}">Daftar</a>
                <a href="{{ route('search', $query + ['view' => 'map']) }}"
                    class="px-4 py-1.5 pointer-coarse:py-3 {{ $isMap ? 'bg-stone-900 text-white' : 'bg-white hover:bg-stone-50' }}">Peta</a>
            </div>
        </div>

        @if ($results->isEmpty())
            <div class="rounded-xl border border-dashed border-stone-300 bg-white p-8 text-center">
                <p class="font-semibold">Tidak ada tempat yang cocok.</p>
                <p class="mt-1 text-sm text-stone-500">Coba kata kunci lain, kurangi filter, atau usulkan tempat yang belum terdaftar.</p>
                <a href="{{ route('submissions.create') }}" class="mt-4 inline-block rounded-lg bg-stone-900 px-4 py-2 text-sm font-semibold text-white hover:bg-stone-700">Usulkan tempat ini</a>
            </div>

            @if ($nearby->isNotEmpty())
                <section>
                    <h2 class="mb-3 text-lg font-semibold">Tempat terdekat (dalam 5 km)</h2>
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
                    class="z-0 h-96 w-full overflow-hidden rounded-xl border border-stone-200"></div>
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
