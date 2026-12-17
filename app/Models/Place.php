<?php

namespace App\Models;

use App\Enums\FacilityStatus;
use App\Enums\OwnershipStatus;
use App\Enums\PlaceSource;
use App\Enums\PlaceStatus;
use App\Enums\SuitabilityTag;
use App\Enums\WifiSpeed;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;

#[Fillable(['slug', 'name', 'category_id', 'district_id', 'address', 'source', 'status'])]
class Place extends Model
{
    public const TIMEZONE = 'Asia/Jakarta';

    private const DAY_NAMES = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'];

    protected function casts(): array
    {
        return [
            'source' => PlaceSource::class,
            'status' => PlaceStatus::class,
            'osm_aliases' => 'array',
            'wifi_speed' => WifiSpeed::class,
            'wifi_votes' => 'integer',
            'socket_available' => 'boolean',
            'socket_votes' => 'integer',
            'price_from' => 'integer',
            'price_votes' => 'integer',
        ];
    }

    /**
     * Harga mulai dari untuk ditampilkan: harga resmi (pemilik/admin, place_prices) diutamakan; bila belum ada,
     * median isian pengunjung di review (ditandai perkiraan). null = belum ada data harga sama sekali.
     *
     * @return array{amount: int, estimated: bool, votes: int}|null
     */
    public function startingPrice(): ?array
    {
        $official = $this->relationLoaded('price') ? $this->price : $this->price()->first();
        if ($official !== null) {
            return ['amount' => (int) $official->min_price, 'estimated' => false, 'votes' => 0];
        }

        return $this->price_from ? ['amount' => $this->price_from, 'estimated' => true, 'votes' => $this->price_votes] : null;
    }

    public static function formatRupiah(int $amount): string
    {
        return 'Rp'.number_format($amount, 0, ',', '.');
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function facilities(): BelongsToMany
    {
        return $this->belongsToMany(Facility::class, 'place_facilities', 'place_id', 'facility_id')
            ->withPivot('status', 'updated_at');
    }

    /** Fasilitas yang diringkas di kartu hasil pencarian: Wi-Fi, stopkontak, dan parkir (motor/mobil). */
    public function quickFacilities(): BelongsToMany
    {
        return $this->facilities()->whereIn('facilities.code', ['wifi', 'colokan', 'parkir', 'parkir_mobil']);
    }

    /**
     * Ringkasan Wi-Fi, stopkontak, dan parkir untuk kartu hasil, dengan aturan yang sama seperti filter kebutuhan:
     * jawaban review (kecepatan Wi-Fi, suara stopkontak) atau fasilitas AVAILABLE berarti ada.
     *
     * @return array{wifi: ?bool, colokan: ?bool, parkir: ?bool} true = ada, false = tidak ada, null = belum diketahui
     */
    public function amenities(): array
    {
        $summary = function (array $codes, ?bool $fromReviews): ?bool {
            $statuses = $this->quickFacilities->whereIn('code', $codes)->map(fn (Facility $f) => $f->pivot->status)->all();

            return match (true) {
                $fromReviews === true, in_array(FacilityStatus::AVAILABLE->value, $statuses, true) => true,
                $fromReviews === false, in_array(FacilityStatus::UNAVAILABLE->value, $statuses, true) => false,
                default => null,
            };
        };

        return [
            'wifi' => $summary(['wifi'], $this->wifi_speed ? true : null),
            'colokan' => $summary(['colokan'], $this->socket_available),
            'parkir' => $summary(['parkir', 'parkir_mobil'], null),
        ];
    }

    /** Postingan Kabar Wargi yang menautkan tempat ini. */
    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }

    public function openingHours(): HasMany
    {
        return $this->hasMany(OpeningHour::class)->orderBy('weekday')->orderBy('opens_at');
    }

    public function price(): HasOne
    {
        return $this->hasOne(PlacePrice::class, 'place_id');
    }

    public function menuItems(): HasMany
    {
        return $this->hasMany(MenuItem::class)->orderByDesc('is_signature')->orderBy('name');
    }

    public function suitabilities(): HasMany
    {
        return $this->hasMany(PlaceSuitability::class);
    }

    public function favorites(): HasMany
    {
        return $this->hasMany(Favorite::class);
    }

    public function ownerships(): HasMany
    {
        return $this->hasMany(PlaceOwnership::class);
    }

    public function reports(): HasMany
    {
        return $this->hasMany(PlaceReport::class);
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(PlaceSubmission::class);
    }

    /** Foto resmi tempat (sampul + galeri) dari pemilik/Admin, urut posisi; position 1 = sampul. */
    public function officialPhotos(): HasMany
    {
        return $this->hasMany(PlacePhoto::class)->orderBy('position');
    }

    /** Foto sampul resmi (posisi terkecil); null bila belum ada. Muat dengan with('coverPhoto') agar tidak N+1. */
    public function coverPhoto(): HasOne
    {
        return $this->hasOne(PlacePhoto::class)->ofMany('position', 'min');
    }

    /** Foto pengunjung; hanya dari review PUBLISHED (foto review yang sedang dimoderasi ikut tersembunyi). */
    public function photos(): HasManyThrough
    {
        return $this->hasManyThrough(ReviewPhoto::class, Review::class)
            ->where('reviews.status', 'PUBLISHED')
            ->orderByDesc('review_photos.created_at');
    }

    #[Scope]
    protected function active(Builder $query): Builder
    {
        return $query->where('places.status', PlaceStatus::ACTIVE);
    }

    /** Menambahkan kolom lat dan lng (geography → angka) agar peta dan tautan arah tidak perlu query tambahan. */
    #[Scope]
    protected function withCoordinates(Builder $query): Builder
    {
        return $query->addSelect('places.*')
            ->selectRaw('ST_Y(places.location::geometry) AS lat, ST_X(places.location::geometry) AS lng');
    }

    /**
     * "Cocok untuk": tempat dari kategori yang masuk akal untuk tag itu (config suitability_categories),
     * atau tempat yang dipilih pengunjung ≥ batas minimal review PUBLISHED (FC-3B).
     */
    #[Scope]
    protected function suitableFor(Builder $query, string $tag): Builder
    {
        $codes = SuitabilityTag::tryFrom($tag)?->categoryCodes() ?? [];

        return $query->where(function (Builder $w) use ($tag, $codes): void {
            $w->whereExists(fn ($q) => $q->select(DB::raw(1))
                ->from('place_suitabilities')
                ->whereColumn('place_suitabilities.place_id', 'places.id')
                ->where('place_suitabilities.tag', $tag)
                ->where('place_suitabilities.vote_count', '>=', config('ulinkabandung.suitability_min_votes')));

            if ($codes !== []) {
                $w->orWhereIn('places.category_id', fn ($q) => $q->select('id')->from('categories')->whereIn('code', $codes));
            }
        });
    }

    /**
     * "Buka sekarang": ada rentang jam hari ini yang mencakup waktu sekarang, atau rentang semalam
     * dari kemarin yang masih berlanjut. Tempat tanpa jam buka tidak ikut (statusnya tidak diketahui).
     */
    #[Scope]
    protected function openAt(Builder $query, CarbonInterface $now): Builder
    {
        $local = $now->copy()->setTimezone(self::TIMEZONE);
        $dow = $local->isoWeekday();
        $prev = $dow === 1 ? 7 : $dow - 1;
        $time = $local->format('H:i:s');

        return $query->whereExists(fn ($q) => $q->select(DB::raw(1))
            ->from('opening_hours AS oh')
            ->whereColumn('oh.place_id', 'places.id')
            ->where(function ($w) use ($dow, $prev, $time): void {
                $w->where(fn ($d) => $d->where('oh.weekday', $dow)
                    ->whereRaw('(CASE WHEN oh.closes_at > oh.opens_at THEN ?::time >= oh.opens_at AND ?::time < oh.closes_at ELSE ?::time >= oh.opens_at END)', [$time, $time, $time]))
                    ->orWhere(fn ($d) => $d->where('oh.weekday', $prev)
                        ->whereRaw('oh.closes_at < oh.opens_at AND ?::time < oh.closes_at', [$time]));
            }));
    }

    public function averageRating(): ?float
    {
        if ($this->review_count < 1) {
            return null;
        }

        return round($this->rating_sum / $this->review_count, 1);
    }

    /**
     * Status buka pada $now (WIB). null = jam buka belum diketahui. Rentang yang melewati tengah malam
     * (closes_at < opens_at) berlanjut ke hari berikutnya, jadi baris kemarin juga diperiksa.
     *
     * @return array{open: bool, label: string}|null
     */
    public function openStatus(?CarbonInterface $now = null): ?array
    {
        $hours = $this->relationLoaded('openingHours') ? $this->openingHours : $this->openingHours()->get();
        if ($hours->isEmpty()) {
            return null;
        }

        $local = ($now ?? now())->copy()->setTimezone(self::TIMEZONE);
        $dow = $local->isoWeekday();
        $prev = $dow === 1 ? 7 : $dow - 1;
        $time = $local->format('H:i:s');

        foreach ($hours as $h) {
            $overnight = $h->closes_at < $h->opens_at;
            $today = $h->weekday === $dow && ($overnight ? $time >= $h->opens_at : ($time >= $h->opens_at && $time < $h->closes_at));
            $carried = $h->weekday === $prev && $overnight && $time < $h->closes_at;
            if ($today || $carried) {
                return ['open' => true, 'label' => 'Buka sekarang · tutup '.self::formatTime($h->closes_at)];
            }
        }

        // Tutup: cari pembukaan berikutnya dalam 7 hari ke depan.
        for ($offset = 0; $offset <= 7; $offset++) {
            $day = (($dow - 1 + $offset) % 7) + 1;
            $next = $hours->where('weekday', $day)
                ->filter(fn ($h) => $offset > 0 || $h->opens_at > $time)
                ->sortBy('opens_at')->first();
            if ($next) {
                $when = match (true) {
                    $offset === 0 => '',
                    $offset === 1 => 'besok ',
                    default => self::DAY_NAMES[$day].' ',
                };

                return ['open' => false, 'label' => 'Tutup · buka lagi '.$when.self::formatTime($next->opens_at)];
            }
        }

        return ['open' => false, 'label' => 'Tutup'];
    }

    public static function formatTime(string $time): string
    {
        return str_replace(':', '.', substr($time, 0, 5));
    }

    /** @return array<int, string> weekday ISO → nama hari */
    public static function dayNames(): array
    {
        return self::DAY_NAMES;
    }

    /** Tautan Google Maps URLs tanpa API key; origin dikosongkan sehingga Google memakai lokasi perangkat (FC-3D). */
    public function directionsUrl(): string
    {
        [$lat, $lng] = $this->coordinates();

        return 'https://www.google.com/maps/dir/?api=1&destination='.$lat.','.$lng;
    }

    /** @return array{0: float, 1: float} [lat, lng] */
    public function coordinates(): array
    {
        if (isset($this->attributes['lat'], $this->attributes['lng'])) {
            return [(float) $this->attributes['lat'], (float) $this->attributes['lng']];
        }

        $row = DB::selectOne('SELECT ST_Y(location::geometry) AS lat, ST_X(location::geometry) AS lng FROM places WHERE id = ?', [$this->getKey()]);
        $this->attributes['lat'] = (float) $row->lat;
        $this->attributes['lng'] = (float) $row->lng;

        return [(float) $row->lat, (float) $row->lng];
    }

    /** Label atribusi sumber data (FC-3B). Atribusi OSM wajib selalu terlihat (ODbL). */
    public function isFromOsm(): bool
    {
        return $this->source === PlaceSource::OSM;
    }

    /** Pemilik terverifikasi tempat ini (status VERIFIED). */
    public function isManagedBy(?User $user): bool
    {
        if ($user === null) {
            return false;
        }

        return $this->ownerships()->where('user_id', $user->id)->where('status', OwnershipStatus::VERIFIED->value)->exists();
    }
}
