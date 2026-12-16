<?php

namespace App\Http\Controllers;

use App\Enums\PlaceStatus;
use App\Enums\SuitabilityTag;
use App\Models\Category;
use App\Models\Place;
use App\Services\PlaceQueryService;
use App\Support\CategoryPalette;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Titik sebaran tempat untuk peta beranda. Hanya tempat ACTIVE (DRAFT dan CLOSED tidak publik) dan hanya data yang
 * sudah tampil di halaman tempat. Hasil di-cache beberapa menit, jadi tempat baru atau yang ditutup muncul dengan jeda singkat.
 */
class PlaceMapController extends Controller
{
    public const CACHE_KEY = 'map-points-v4';

    private const CACHE_SECONDS = 300;

    /**
     * Popup titik menampilkan ringkasan tempat (kategori, kecamatan, rating) tanpa permintaan tambahan ke server.
     *
     * @return JsonResponse points: [[lat, lng, nama, slug, category_id, district_id, rata-rata rating|null, jumlah review,
     *                      wifi (FAST|GOOD|SLOW)|null, harga mulai dari|null, 1 = harga perkiraan pengunjung], ...]
     *                      (larik pendek agar ringan), categories: [{id, name, color}], districts: {id: nama}
     */
    public function __invoke(): JsonResponse
    {
        $payload = Cache::remember(self::CACHE_KEY, self::CACHE_SECONDS, function (): array {
            $points = DB::table('places')
                ->leftJoin('place_prices', 'place_prices.place_id', '=', 'places.id')
                ->where('places.status', PlaceStatus::ACTIVE->value)
                ->selectRaw('ROUND(ST_Y(places.location::geometry)::numeric, 5)::float8 AS lat, ROUND(ST_X(places.location::geometry)::numeric, 5)::float8 AS lng,
                    places.name, places.slug, places.category_id, places.district_id, places.rating_sum, places.review_count, places.wifi_speed,
                    COALESCE(place_prices.min_price, places.price_from) AS start_price, place_prices.min_price IS NULL AS price_estimated')
                ->orderBy('places.id')
                ->get()
                ->map(fn ($p) => [
                    (float) $p->lat, (float) $p->lng, $p->name, $p->slug, (int) $p->category_id, (int) $p->district_id,
                    $p->review_count > 0 ? round($p->rating_sum / $p->review_count, 1) : null, (int) $p->review_count,
                    $p->wifi_speed, $p->start_price !== null ? (int) $p->start_price : null, $p->start_price !== null && $p->price_estimated ? 1 : 0,
                ])
                ->all();

            $all = Category::orderBy('id')->get(['id', 'name']);
            $colors = CategoryPalette::for($all);
            $categories = $all->map(fn (Category $c) => ['id' => $c->id, 'name' => $c->name, 'color' => $colors[$c->id]])->values()->all();
            $districts = DB::table('districts')->orderBy('id')->pluck('name', 'id')->all();

            return ['points' => $points, 'categories' => $categories, 'districts' => $districts];
        });

        // Cache hanya menyimpan array (cache.serializable_classes = false menolak objek demi keamanan);
        // districts diubah menjadi objek JSON {id: nama} setelah diambil.
        $payload['districts'] = (object) $payload['districts'];

        return response()->json($payload)->header('Cache-Control', 'public, max-age=120');
    }

    /**
     * Ringkasan satu tempat untuk jendela detail saat titik peta diketuk: foto, rating, status buka, jam hari ini,
     * alamat, harga, fasilitas tersedia, "Cocok untuk", dan status favorit pengguna. Hanya tempat ACTIVE.
     */
    public function summary(Request $request, Place $place, PlaceQueryService $queries): JsonResponse
    {
        abort_unless($place->status === PlaceStatus::ACTIVE, 404);

        $place = $queries->detail($place);
        $user = $request->user();
        $today = now(Place::TIMEZONE)->isoWeekday();
        $tags = SuitabilityTag::options();

        return response()->json([
            'name' => $place->name,
            'url' => route('places.show', $place),
            'category' => $place->category?->name,
            'district' => $place->district?->name,
            'address' => $place->address,
            'rating' => $place->averageRating(),
            'reviews' => (int) $place->review_count,
            'status' => $place->openStatus(),
            'hours_today' => $place->openingHours->where('weekday', $today)->map(fn ($h) => substr($h->opens_at, 0, 5) === '00:00' && substr($h->closes_at, 0, 5) === '24:00'
                ? '24 jam'
                : Place::formatTime($h->opens_at).'–'.Place::formatTime($h->closes_at))->values()->all(),
            'price' => $place->price?->formatted(),
            'starting_price' => $place->startingPrice(),
            'wifi' => $place->wifi_speed ? [
                'value' => $place->wifi_speed->value, 'label' => $place->wifi_speed->label(), 'hint' => $place->wifi_speed->hint(),
                'bars' => $place->wifi_speed->bars(), 'votes' => $place->wifi_votes,
            ] : null,
            'facilities' => $place->facilities->filter(fn ($f) => $f->pivot->status === 'AVAILABLE')->pluck('name')->values()->all(),
            'suitable' => $place->suitabilities->map(fn ($s) => $tags[$s->tag->value] ?? $s->tag->value)->values()->all(),
            // Foto resmi tempat lebih dulu, lalu foto pengunjung.
            'photos' => $place->officialPhotos->map(fn ($p) => $p->thumbUrl())->concat($place->photos->map(fn ($p) => $p->thumbUrl()))->take(4)->values()->all(),
            'directions' => $place->directionsUrl(),
            'favorite' => $user ? $user->favoritePlaces()->whereKey($place->id)->exists() : null,
            'favorite_url' => route('favorites.toggle', $place),
            'login_url' => route('login'),
        ])->header('Cache-Control', 'private, no-store');
    }
}
