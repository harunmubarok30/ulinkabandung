<?php

namespace Database\Seeders;

use App\Data\ReviewData;
use App\Enums\PlaceStatus;
use App\Enums\ReportReason;
use App\Enums\WifiSpeed;
use App\Models\Place;
use App\Models\Review;
use App\Models\User;
use App\Services\ModerationService;
use App\Services\PlaceAggregateService;
use App\Services\ReviewService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Data dummy untuk presentasi: mengisi data yang masih kosong agar setiap filter dan halaman punya contoh.
 *
 * - Review demo (lewat ReviewService, jadi rating, Wi-Fi, stopkontak, harga, dan "cocok untuk" diringkas dengan aturan
 *   yang sama seperti review asli; minimal 3 suara per tempat agar chip "cocok untuk" muncul).
 * - Status fasilitas (Wi-Fi, stopkontak, parkir, toilet, mushola, parkir mobil) yang masih "belum diketahui".
 * - Jam buka untuk tempat yang belum punya, sehingga filter "Buka sekarang" berisi.
 * - Satu kasus moderasi (review spam dilaporkan 3x) untuk demo "Laporan Penilaian Tempat".
 *
 * Semua perubahan dicatat di manifest (storage/app/private/presentasi-demo.json) sehingga bisa dikembalikan persis:
 * php artisan presentasi:hapus-demo. Kopi Progo sengaja tidak disentuh (dipakai untuk demo review langsung).
 */
class PresentasiDemoSeeder extends Seeder
{
    public const EMAIL_PATTERN = 'ulasan-demo-%@example.test';

    public const MANIFEST = 'presentasi-demo.json';

    private const SKIP_SLUGS = ['kopi-progo-n4320715786'];

    private const REVIEWERS = ['Ayu Lestari', 'Bima Saputra', 'Citra Wulandari', 'Dimas Prakoso', 'Eka Putri', 'Fajar Nugroho', 'Gita Maharani', 'Hendra Wijaya'];

    /** Jumlah tempat yang diberi review demo per kategori. */
    private const REVIEWED = ['cafe' => 20, 'kuliner' => 14, 'wisata' => 10, 'nongkrong' => 12];

    /** Pola "cocok untuk" per kategori (bergiliran per tempat). */
    private const TAGS = [
        'cafe' => [['NUGAS'], ['NUGAS', 'PASANGAN'], ['PASANGAN'], ['NUGAS'], ['NUGAS', 'ROMBONGAN']],
        'kuliner' => [['KELUARGA'], ['KELUARGA', 'ROMBONGAN'], ['ROMBONGAN'], ['KELUARGA', 'PASANGAN']],
        'wisata' => [['KELUARGA', 'ROMBONGAN'], ['PASANGAN'], ['KELUARGA'], ['ROMBONGAN', 'PASANGAN']],
        'nongkrong' => [['NUGAS'], ['PASANGAN', 'ROMBONGAN'], ['KELUARGA'], ['NUGAS', 'PASANGAN']],
    ];

    /** Jam buka bawaan per kategori untuk tempat yang belum punya. */
    private const HOURS = ['cafe' => ['08:00', '22:00'], 'kuliner' => ['10:00', '21:00'], 'wisata' => ['08:00', '17:00'], 'nongkrong' => ['05:00', '22:00']];

    private const OPENERS = [
        'cafe' => ['Suasananya tenang dan kopinya enak.', 'Tempatnya nyaman, pelayanannya ramah.', 'Interiornya estetik dan pencahayaannya pas.', 'Kopinya konsisten, rotinya juga enak.'],
        'kuliner' => ['Porsinya pas dan rasanya mantap.', 'Rasanya khas Bandung, harganya bersahabat.', 'Bumbunya meresap, penyajiannya cepat.', 'Menunya banyak pilihan dan semuanya enak.'],
        'wisata' => ['Pemandangannya indah dan udaranya sejuk.', 'Tempatnya terawat dan bersih.', 'Banyak spot foto yang bagus.', 'Cocok untuk melepas penat akhir pekan.'],
        'nongkrong' => ['Tempatnya luas dan teduh.', 'Enak untuk duduk santai sore hari.', 'Area terbukanya nyaman dan bersih.', 'Ramai tapi tetap nyaman untuk bersantai.'],
    ];

    private const TAG_TEXT = [
        'NUGAS' => 'Cocok untuk nugas berjam-jam.', 'PASANGAN' => 'Pas untuk jalan berdua.',
        'KELUARGA' => 'Nyaman dibawa keluarga dan anak-anak.', 'ROMBONGAN' => 'Muat untuk datang beramai-ramai.',
    ];

    /** @var array{users: list<int>, facilities: list<array{place_id: int, facility_id: int, before: string}>, hours: list<int>, places: list<int>} */
    private array $manifest = ['users' => [], 'facilities' => [], 'hours' => [], 'places' => []];

    public function run(ReviewService $reviews, ModerationService $moderation): void
    {
        self::remove();
        mt_srand(2026);

        $users = [];
        foreach (self::REVIEWERS as $i => $name) {
            $users[] = User::forceCreate([
                'name' => $name, 'email' => str_replace('%', (string) ($i + 1), self::EMAIL_PATTERN),
                'password' => Hash::make(Str::random(40)), 'email_verified_at' => now(), 'submissions_seen_at' => now(),
            ]);
        }
        $this->manifest['users'] = array_map(fn (User $u) => $u->id, $users);

        $facilityIds = DB::table('facilities')->pluck('id', 'code');
        $reviewed = $this->pickPlaces();
        $created = 0;

        foreach ($reviewed as $index => $place) {
            $code = $place->category->code;
            $profile = $this->profile($code, $index);
            $count = 3 + mt_rand(0, 2);
            $order = $this->shuffle(range(0, count($users) - 1));
            for ($r = 0; $r < $count; $r++) {
                $tags = $profile['tags'];
                if (mt_rand(1, 100) <= 25) {
                    $tags[] = array_rand(self::TAG_TEXT);
                }
                $tags = array_values(array_unique($tags));
                $review = $reviews->submit($users[$order[$r]], $place, new ReviewData(
                    rating: max(3, min(5, $profile['rating'] + mt_rand(-1, 1))),
                    body: $this->body($code, $tags, $profile),
                    suitability: $tags,
                    photoTokens: [],
                    keepPhotoIds: [],
                    submissionKey: (string) Str::uuid(),
                    wifiSpeed: $profile['wifi'] ? WifiSpeed::from(mt_rand(1, 100) <= 80 ? $profile['wifi'] : $this->neighbourWifi($profile['wifi'])) : null,
                    priceFrom: $profile['price'] ? $profile['price'] + 1000 * mt_rand(-3, 3) : null,
                    hasSocket: $profile['socket'],
                ));
                $at = now()->subDays(mt_rand(1, 75))->subMinutes(mt_rand(0, 900));
                DB::table('reviews')->where('id', $review->id)->update(['published_at' => $at, 'created_at' => $at, 'updated_at' => $at]);
                $created++;
            }
            $this->manifest['places'][] = $place->id;
            $this->setFacilities($place->id, $code, $facilityIds, $profile, true);
        }

        // Status fasilitas untuk tempat lain (tanpa review), agar kartu hasil tidak serba "?".
        $extra = Place::query()->where('status', PlaceStatus::ACTIVE->value)->whereNotIn('id', $reviewed->pluck('id'))
            ->whereNotIn('slug', self::SKIP_SLUGS)->with('category')->orderBy('id')->limit(120)->get();
        foreach ($extra as $place) {
            $this->setFacilities($place->id, $place->category->code, $facilityIds, ['wifi' => $place->category->code === 'cafe' && mt_rand(1, 100) <= 60 ? 'GOOD' : null, 'socket' => null], false);
        }

        // Jam buka untuk tempat aktif yang belum punya.
        $withoutHours = Place::query()->where('status', PlaceStatus::ACTIVE->value)->whereNotIn('slug', self::SKIP_SLUGS)
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('opening_hours')->whereColumn('opening_hours.place_id', 'places.id'))
            ->with('category')->get();
        foreach ($withoutHours as $place) {
            [$open, $close] = self::HOURS[$place->category->code] ?? ['08:00', '21:00'];
            foreach (range(1, 7) as $weekday) {
                $this->manifest['hours'][] = DB::table('opening_hours')->insertGetId(['place_id' => $place->id, 'weekday' => $weekday, 'opens_at' => $open, 'closes_at' => $close]);
            }
        }

        // Satu review spam yang dilaporkan 3 pengguna: kasus terbuka di "Laporan Penilaian Tempat".
        $target = $reviewed->first(fn (Place $p) => $p->category->code === 'cafe');
        if ($target) {
            $author = collect($users)->first(fn (User $u) => ! Review::where('place_id', $target->id)->where('user_id', $u->id)->exists());
            $spam = $reviews->submit($author, $target, new ReviewData(
                rating: 5, body: 'PROMO! Diskon 50% semua menu khusus hari ini, info lengkap hubungi WA 0812-0000-0000. Jangan sampai kehabisan!',
                suitability: [], photoTokens: [], keepPhotoIds: [], submissionKey: (string) Str::uuid(),
            ));
            $reporters = collect($users)->reject(fn (User $u) => $u->id === $author->id)->take(3);
            foreach ($reporters as $reporter) {
                $moderation->report($spam, $reporter, ReportReason::SPAM, null);
            }
            $created++;
        }

        Storage::disk(config('ulinkabandung.evidence_disk'))->put(self::MANIFEST, json_encode($this->manifest));
        $this->command?->info("Data demo presentasi: {$created} review di ".count($reviewed).' tempat, '.count($this->manifest['facilities']).' status fasilitas, '
            .count($withoutHours).' tempat diberi jam buka, 1 kasus moderasi.');
    }

    /** Mengembalikan semua perubahan berdasarkan manifest. Mengembalikan jumlah akun demo yang dihapus. */
    public static function remove(): int
    {
        $disk = Storage::disk(config('ulinkabandung.evidence_disk'));
        $manifest = $disk->exists(self::MANIFEST) ? json_decode($disk->get(self::MANIFEST), true) : null;
        $userIds = DB::table('users')->where('email', 'like', self::EMAIL_PATTERN)->pluck('id')->all();
        if ($manifest === null && $userIds === []) {
            return 0;
        }

        DB::transaction(function () use ($manifest, $userIds): void {
            $placeIds = DB::table('reviews')->whereIn('user_id', $userIds)->pluck('place_id')->unique();
            DB::table('review_reports')->whereIn('reporter_id', $userIds)->delete();
            // review_photos, review_versions, chip, suara, laporan, dan kasusnya ikut terhapus (ON DELETE CASCADE).
            DB::table('reviews')->whereIn('user_id', $userIds)->delete();
            foreach ($placeIds as $placeId) {
                app(PlaceAggregateService::class)->refresh((int) $placeId);
            }
            foreach ($manifest['facilities'] ?? [] as $f) {
                DB::table('place_facilities')->where('place_id', $f['place_id'])->where('facility_id', $f['facility_id'])->update(['status' => $f['before']]);
            }
            foreach (array_chunk($manifest['hours'] ?? [], 1000) as $chunk) {
                DB::table('opening_hours')->whereIn('id', $chunk)->delete();
            }
            DB::table('audit_logs')->whereIn('actor_id', $userIds)->delete();
            DB::table('users')->whereIn('id', $userIds)->delete();
        });
        $disk->delete(self::MANIFEST);

        return count($userIds);
    }

    /** @return Collection<int, Place> */
    private function pickPlaces(): Collection
    {
        $picked = collect();
        foreach (self::REVIEWED as $code => $limit) {
            $picked = $picked->merge(Place::query()
                ->where('status', PlaceStatus::ACTIVE->value)->where('review_count', 0)->whereNotIn('slug', self::SKIP_SLUGS)
                ->whereHas('category', fn ($q) => $q->where('code', $code))
                ->orderByRaw('EXISTS (SELECT 1 FROM opening_hours h WHERE h.place_id = places.id) DESC')
                ->orderByRaw('(address IS NOT NULL) DESC')->orderBy('name')
                ->with('category')->limit($limit)->get());
        }

        return $picked->values();
    }

    /** @return array{tags: list<string>, rating: int, wifi: ?string, socket: ?bool, price: ?int} */
    private function profile(string $code, int $index): array
    {
        $tags = self::TAGS[$code][$index % count(self::TAGS[$code])];
        $roll = mt_rand(1, 100);

        return match ($code) {
            'cafe' => ['tags' => $tags, 'rating' => mt_rand(4, 5), 'wifi' => $roll <= 55 ? 'FAST' : ($roll <= 90 ? 'GOOD' : 'SLOW'), 'socket' => mt_rand(1, 100) <= 80, 'price' => 1000 * mt_rand(18, 35)],
            'kuliner' => ['tags' => $tags, 'rating' => mt_rand(4, 5), 'wifi' => $roll <= 40 ? ($roll <= 15 ? 'GOOD' : 'SLOW') : null, 'socket' => $roll <= 30 ? true : null, 'price' => 1000 * mt_rand(12, 45)],
            'wisata' => ['tags' => $tags, 'rating' => mt_rand(4, 5), 'wifi' => null, 'socket' => null, 'price' => $roll <= 70 ? 1000 * mt_rand(10, 30) : null],
            default => ['tags' => $tags, 'rating' => mt_rand(3, 5), 'wifi' => $roll <= 25 ? 'SLOW' : null, 'socket' => $roll <= 20 ? true : null, 'price' => null],
        };
    }

    private function setFacilities(int $placeId, string $code, Collection $facilityIds, array $profile, bool $reviewed): void
    {
        $plan = [
            'wifi' => $profile['wifi'] ? 'AVAILABLE' : null,
            'colokan' => $profile['socket'] === true ? 'AVAILABLE' : ($profile['socket'] === false ? 'UNAVAILABLE' : ($code === 'cafe' && mt_rand(1, 100) <= 50 ? 'AVAILABLE' : null)),
            'parkir' => mt_rand(1, 100) <= ($reviewed ? 85 : 70) ? 'AVAILABLE' : null,
            'toilet' => mt_rand(1, 100) <= ($reviewed ? 80 : 60) ? 'AVAILABLE' : null,
            'mushola' => mt_rand(1, 100) <= ($reviewed ? 60 : 40) ? 'AVAILABLE' : null,
            'parkir_mobil' => in_array($code, ['kuliner', 'wisata'], true) && mt_rand(1, 100) <= 60 ? 'AVAILABLE' : null,
        ];
        foreach ($plan as $facility => $status) {
            $facilityId = $facilityIds[$facility] ?? null;
            if ($status === null || $facilityId === null) {
                continue;
            }
            $before = DB::table('place_facilities')->where('place_id', $placeId)->where('facility_id', $facilityId)->value('status');
            if ($before !== 'UNKNOWN') {
                continue; // data asli (dari OSM, pemilik, atau Admin) tidak ditimpa
            }
            DB::table('place_facilities')->where('place_id', $placeId)->where('facility_id', $facilityId)->update(['status' => $status]);
            $this->manifest['facilities'][] = ['place_id' => $placeId, 'facility_id' => (int) $facilityId, 'before' => $before];
        }
    }

    private function body(string $code, array $tags, array $profile): string
    {
        $parts = [self::OPENERS[$code][mt_rand(0, count(self::OPENERS[$code]) - 1)]];
        $parts[] = self::TAG_TEXT[$tags[0]];
        if ($profile['wifi'] === 'FAST') {
            $parts[] = 'Wi-Fi kencang untuk rapat daring.';
        }
        if ($profile['socket'] === true) {
            $parts[] = 'Stopkontak tersedia di banyak meja.';
        }
        if (mt_rand(1, 100) <= 40) {
            $parts[] = ['Parkir motor cukup luas.', 'Datang pagi supaya tidak antre.', 'Akhir pekan lumayan ramai.', 'Pasti balik lagi ke sini.'][mt_rand(0, 3)];
        }

        return implode(' ', $parts);
    }

    private function neighbourWifi(string $speed): string
    {
        return ['FAST' => 'GOOD', 'GOOD' => mt_rand(0, 1) ? 'FAST' : 'SLOW', 'SLOW' => 'GOOD'][$speed];
    }

    /** @param list<int> $items @return list<int> */
    private function shuffle(array $items): array
    {
        for ($i = count($items) - 1; $i > 0; $i--) {
            $j = mt_rand(0, $i);
            [$items[$i], $items[$j]] = [$items[$j], $items[$i]];
        }

        return $items;
    }
}
