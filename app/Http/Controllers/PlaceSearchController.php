<?php

namespace App\Http\Controllers;

use App\Enums\PlaceStatus;
use App\Http\Requests\SearchPlacesRequest;
use App\Models\Category;
use App\Models\District;
use App\Models\Place;
use App\Services\PlaceQueryService;
use App\Support\CategoryPalette;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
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
            // Jumlah tempat aktif per kategori: ubin kategori di halaman cari dan kolase kategori di beranda.
            'categoryCounts' => DB::table('places')->where('status', PlaceStatus::ACTIVE->value)->groupBy('category_id')->selectRaw('category_id, count(*) as total')->pluck('total', 'category_id'),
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
            // Kecamatan terpadat untuk kategori yang dipilih.
            'topDistricts' => $this->topDistricts($criteria->category),
            'categoryColors' => CategoryPalette::for($categories),
            'popularFallback' => $results->isEmpty() ? $places->popular(3) : collect(),
        ]);
    }

    /**
     * Pratinjau untuk pop-up preferensi: jumlah tempat yang cocok dan dua teratas, memakai kriteria dan urutan
     * yang sama persis dengan halaman hasil, jadi angka di pop-up selalu sama dengan yang tampil setelahnya.
     */
    public function preview(SearchPlacesRequest $request, PlaceQueryService $places): JsonResponse
    {
        $criteria = $request->criteria();
        $results = $places->search($criteria);

        return response()->json([
            'total' => $results->total(),
            'url' => route('search', $criteria->toQuery()),
            'places' => $results->getCollection()->take(2)->map(fn (Place $p) => [
                'name' => $p->name,
                'url' => route('places.show', $p),
                'meta' => trim(($p->category->name ?? '').' · '.($p->district->name ?? ''), ' ·'),
                'rating' => $p->averageRating(),
                'reviews' => (int) $p->review_count,
                'wifi' => $p->wifi_speed?->label(),
                'cover' => $p->coverPhoto?->thumbUrl() ?? $p->category?->coverUrl(),
            ])->values(),
        ]);
    }

    /**
     * Tiga kecamatan dengan tempat aktif terbanyak (untuk kategori terpilih bila ada), buat kartu "Sebaran titik terbanyak".
     *
     * @return Collection<int, object{name: string, total: int}>
     */
    private function topDistricts(?string $categoryCode): Collection
    {
        return DB::table('places')
            ->join('districts', 'districts.id', '=', 'places.district_id')
            ->where('places.status', PlaceStatus::ACTIVE->value)
            ->when($categoryCode, fn ($q) => $q->whereIn('places.category_id', Category::where('code', $categoryCode)->select('id')))
            ->groupBy('districts.id', 'districts.name')
            ->orderByRaw('count(*) DESC')
            ->orderBy('districts.name')
            ->limit(3)
            ->selectRaw('districts.id, districts.name, count(*) as total')
            ->get();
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
