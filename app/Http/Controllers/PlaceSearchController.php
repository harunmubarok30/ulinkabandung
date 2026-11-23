<?php

namespace App\Http\Controllers;

use App\Enums\PlaceStatus;
use App\Http\Requests\SearchPlacesRequest;
use App\Models\Category;
use App\Models\District;
use App\Services\PlaceQueryService;
use App\Support\CategoryPalette;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/** FC-2 · beranda dan hasil pencarian memakai controller yang sama (Perancangan 3.12). */
class PlaceSearchController extends Controller
{
    /** Kartu pada baris geser "Populer" dan pada daftar "Rekomendasi" di beranda. */
    private const HOME_POPULAR = 10;

    private const HOME_RECOMMENDED = 12;

    private const HOME_AREAS = 14;

    public function index(SearchPlacesRequest $request, PlaceQueryService $places): View
    {
        $criteria = $request->criteria();
        $categories = Category::orderBy('id')->get();
        $shared = [
            'criteria' => $criteria,
            'categories' => $categories,
            'districts' => District::orderBy('name')->get(['id', 'name']),
        ];

        // Beranda: tanpa kata kunci dan filter, hanya pada alamat "/".
        if ($criteria->isEmpty() && $request->routeIs('home')) {
            $featured = $places->popular(self::HOME_POPULAR + self::HOME_RECOMMENDED);

            return view('places.home', $shared + [
                'popular' => $featured->take(self::HOME_POPULAR)->values(),
                'recommended' => $featured->slice(self::HOME_POPULAR)->values(),
                'categoryColors' => CategoryPalette::for($categories),
                'areas' => $this->busiestAreas(),
            ]);
        }

        $results = $places->search($criteria);

        return view('places.search', $shared + [
            'results' => $results,
            // Hasil kosong tetap memberi jalan keluar: ≤ 3 saran terdekat dan ajakan mengusulkan (US1-4).
            'nearby' => $results->isEmpty() ? $places->nearby($criteria) : collect(),
        ]);
    }

    /**
     * Kecamatan dengan tempat aktif terbanyak, untuk jalan pintas "Jelajah per kecamatan" di beranda.
     *
     * @return Collection<int, District>
     */
    private function busiestAreas()
    {
        return District::query()
            ->withCount(['places' => fn ($q) => $q->where('status', PlaceStatus::ACTIVE->value)])
            ->orderByDesc('places_count')
            ->orderBy('name')
            ->limit(self::HOME_AREAS)
            ->get(['id', 'name'])
            ->filter(fn (District $d) => $d->places_count > 0)
            ->values();
    }
}
