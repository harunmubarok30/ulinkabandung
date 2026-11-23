<?php

namespace App\Services;

use App\Data\SearchCriteria;
use App\Enums\ReviewStatus;
use App\Models\Place;
use App\Models\Review;
use App\Models\User;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/** FC-2 · FC-3 · pencarian, saran terdekat, detail dengan eager loading, dan review terurut. */
class PlaceQueryService
{
    public const PER_PAGE = 20;

    public const REVIEWS_PER_PAGE = 10;

    /** Pencarian hanya menyentuh tempat ACTIVE (K17); DRAFT dan CLOSED tidak pernah muncul. */
    public function search(SearchCriteria $c): LengthAwarePaginator
    {
        $query = Place::query()
            ->active()
            ->withCoordinates()
            ->with(['category', 'district', 'openingHours', 'price', 'coverPhoto'])
            ->when($c->q, function (Builder $q, string $term): void {
                // ILIKE dilayani indeks GIN trigram pada places.name.
                $q->where('places.name', 'ilike', '%'.$this->escapeLike($term).'%');
            })
            ->when($c->category, fn (Builder $q, string $code) => $q->whereHas('category', fn ($w) => $w->where('code', $code)))
            ->when($c->district, fn (Builder $q, int $id) => $q->where('places.district_id', $id))
            ->when($c->suitability, fn (Builder $q, string $tag) => $q->suitableFor($tag))
            ->when($c->openNow, fn (Builder $q) => $q->openAt(now()));

        if ($c->q) {
            $query->orderByRaw('similarity(places.name, ?) DESC', [$c->q]);
        }

        return $query
            ->orderByRaw('CASE WHEN places.review_count > 0 THEN places.rating_sum::float / places.review_count END DESC NULLS LAST')
            ->orderByDesc('places.review_count')
            ->orderBy('places.name')
            ->orderBy('places.id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();
    }

    /**
     * Saran bila hasil kosong: ≤ 3 tempat ACTIVE dalam radius 5 km dari titik acuan
     * (GPS → pusat kecamatan terpilih → pusat kota), diurutkan jarak (operator <->).
     */
    public function nearby(SearchCriteria $c, int $limit = 3): Collection
    {
        [$lat, $lng] = $this->referencePoint($c);
        $ref = 'ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography';

        return Place::query()
            ->active()
            ->withCoordinates()
            ->with(['category', 'district', 'openingHours', 'price', 'coverPhoto'])
            ->selectRaw("ST_Distance(places.location, $ref) AS distance_m", [$lng, $lat])
            ->whereRaw("ST_DWithin(places.location, $ref, ?)", [$lng, $lat, config('ulinkabandung.nearby_radius_m')])
            ->orderByRaw("places.location <-> $ref", [$lng, $lat])
            ->limit($limit)
            ->get();
    }

    /**
     * Halaman "Terdekat": tempat ACTIVE dalam radius dari posisi pengguna, terdekat lebih dulu.
     * Operator <-> memakai indeks GiST; ST_DWithin membatasi jangkauan. Tiap baris membawa distance_m.
     */
    public function nearest(float $lat, float $lng, int $radiusM, ?string $category = null, bool $openNow = false): LengthAwarePaginator
    {
        $ref = 'ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography';

        return Place::query()
            ->active()
            ->withCoordinates()
            ->with(['category', 'district', 'openingHours', 'price', 'coverPhoto'])
            ->selectRaw("ST_Distance(places.location, $ref) AS distance_m", [$lng, $lat])
            ->whereRaw("ST_DWithin(places.location, $ref, ?)", [$lng, $lat, $radiusM])
            ->when($category, fn (Builder $q, string $code) => $q->whereHas('category', fn ($w) => $w->where('code', $code)))
            ->when($openNow, fn (Builder $q) => $q->openAt(now()))
            ->orderByRaw("places.location <-> $ref", [$lng, $lat])
            ->orderBy('places.id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();
    }

    /** @return array{0: float, 1: float} [lat, lng] */
    public function referencePoint(SearchCriteria $c): array
    {
        if ($c->lat !== null && $c->lng !== null) {
            return [$c->lat, $c->lng];
        }

        if ($c->district !== null) {
            $row = DB::selectOne('SELECT ST_Y(center::geometry) AS lat, ST_X(center::geometry) AS lng FROM districts WHERE id = ?', [$c->district]);
            if ($row) {
                return [(float) $row->lat, (float) $row->lng];
            }
        }

        return [config('ulinkabandung.city_center.lat'), config('ulinkabandung.city_center.lng')];
    }

    /** Tempat populer untuk beranda: paling banyak diulas, lalu rating tertinggi. */
    public function popular(int $limit = 8): Collection
    {
        return Place::query()
            ->active()
            ->withCoordinates()
            ->with(['category', 'district', 'openingHours', 'price', 'coverPhoto'])
            ->orderByDesc('places.review_count')
            ->orderByRaw('CASE WHEN places.review_count > 0 THEN places.rating_sum::float / places.review_count END DESC NULLS LAST')
            // Belum ada review: tempat yang datanya lengkap (jam buka, harga) lebih berguna ditampilkan lebih dulu.
            ->orderByRaw('((EXISTS (SELECT 1 FROM opening_hours oh WHERE oh.place_id = places.id))::int + (EXISTS (SELECT 1 FROM place_prices pp WHERE pp.place_id = places.id))::int) DESC')
            // Sisanya berputar tiap hari (stabil sepanjang hari) agar beranda bervariasi, bukan abjad yang itu-itu saja.
            ->orderByRaw('md5(places.id::text || current_date::text)')
            ->orderBy('places.name')
            ->limit($limit)
            ->get();
    }

    /** Memuat semua yang dibutuhkan halaman detail sekaligus (tanpa N+1). */
    public function detail(Place $place): Place
    {
        $place = Place::query()->withCoordinates()->whereKey($place->getKey())->firstOrFail();

        $place->load([
            'category', 'district', 'price', 'openingHours', 'menuItems',
            'facilities' => fn ($q) => $q->orderBy('facilities.id'),
            'suitabilities' => fn ($q) => $q->where('vote_count', '>=', config('ulinkabandung.suitability_min_votes'))->orderByDesc('vote_count'),
            'photos' => fn ($q) => $q->limit(8),
        ]);

        return $place;
    }

    /** Review PUBLISHED terurut: "helpful" (paling membantu, bawaan) atau "terbaru" (K8), 10 per muat. */
    public function reviews(Place $place, string $order = 'helpful', ?User $viewer = null): CursorPaginator
    {
        $query = Review::query()
            ->where('place_id', $place->id)
            ->where('status', ReviewStatus::PUBLISHED->value)
            ->with(['user', 'photos'])
            ->when($viewer, fn (Builder $q, User $u) => $q->withExists(['helpfulVotes as voted' => fn ($w) => $w->where('user_id', $u->id)]));

        if ($order === 'terbaru') {
            $query->orderByDesc('published_at');
        } else {
            $query->orderByDesc('helpful_count')->orderByDesc('published_at');
        }

        return $query->orderByDesc('id')->cursorPaginate(self::REVIEWS_PER_PAGE)->withQueryString();
    }

    private function escapeLike(string $term): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term);
    }
}
