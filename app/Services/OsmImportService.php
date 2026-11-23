<?php

namespace App\Services;

use App\Data\ImportSummary;
use App\Models\AuditLog;
use App\Support\OsmHoursParser;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * FC-11 · impor data awal dari OpenStreetMap (Overpass API). Idempoten: INSERT … ON CONFLICT (osm_type, osm_id)
 * DO NOTHING, sehingga tempat yang sudah ada tidak pernah ditimpa; jam buka dan fasilitas hanya ditambahkan
 * untuk tempat yang BARU masuk. Data ODbL: atribusi "© OpenStreetMap contributors" wajib tampil.
 */
class OsmImportService
{
    private const CHUNK = 500;

    /** Urutan = prioritas bila satu elemen muncul di lebih dari satu kelompok: kategori kelompok pertama dipakai. */
    private const GROUPS = [
        'cafe' => ['cat' => 'cafe', 'filter' => '["amenity"="cafe"]'],
        'makan' => ['cat' => 'kuliner', 'filter' => '["amenity"~"^(restaurant|fast_food|food_court)$"]'],
        'wisata' => ['cat' => 'wisata', 'filter' => '["tourism"~"^(attraction|museum|viewpoint|zoo|theme_park|gallery)$"]'],
        'taman' => ['cat' => 'nongkrong', 'filter' => '["leisure"="park"]'],
    ];

    /** Menjalankan impor. Bila pengambilan data gagal setelah percobaan ulang, tidak ada yang berubah di basis data. */
    public function run(?string $endpoint = null, ?callable $progress = null): ImportSummary
    {
        $progress ??= fn (string $msg) => null;
        $bbox = $this->boundingBox();

        // 1) Ambil semua kelompok dulu; baru menulis bila semuanya berhasil (data lama utuh bila gagal).
        $elements = [];
        foreach (self::GROUPS as $key => $group) {
            $progress("Mengambil $key dari Overpass…");
            $elements[$key] = $this->fetch($this->query($group['filter'], $bbox), $endpoint ?? config('ulinkabandung.overpass_url'));
        }

        // 2) Pemetaan, penyaringan nama/koordinat, dan de-duplikasi antar-kelompok.
        $places = [];
        $noName = 0;
        foreach (self::GROUPS as $key => $group) {
            foreach ($elements[$key] as $e) {
                $mapped = $this->map($e, $group['cat']);
                if ($mapped === null) {
                    $noName++;

                    continue;
                }
                $places[$mapped['type'].'/'.$mapped['id']] ??= $mapped;
            }
        }

        // 3) Tulis per 500 elemen per transaksi.
        $inside = $added = $duplicates = $excluded = $facilityRows = $hourRows = 0;
        foreach (array_chunk(array_values($places), self::CHUNK) as $i => $chunk) {
            $progress('Menulis blok '.($i + 1).' ('.count($chunk).' elemen)…');
            [$in, $new, $dup, $excl, $fac, $hrs] = $this->write($chunk);
            $inside += $in;
            $added += $new;
            $duplicates += $dup;
            $excluded += $excl;
            $facilityRows += $fac;
            $hourRows += $hrs;
        }

        $summary = new ImportSummary(
            named: count($places),
            insideCity: $inside,
            added: $added,
            alreadyExisting: $inside - $added - $duplicates - $excluded,
            skippedDuplicate: $duplicates,
            skippedExcluded: $excluded,
            skippedOutside: count($places) - $inside,
            skippedNoName: $noName,
            facilityRows: $facilityRows,
            hourRows: $hourRows,
        );

        // Hanya dicatat bila ada tempat baru, seperti skrip awal.
        if ($added > 0) {
            AuditLog::create([
                'actor_id' => null,
                'action' => 'osm.imported',
                'subject_type' => 'Place',
                'subject_id' => 0,
                'payload' => ['sumber' => 'OpenStreetMap (Overpass API)', 'data_per' => now()->toDateString()] + $summary->toArray(),
            ]);
        }

        return $summary;
    }

    /** @return array{0: float, 1: float, 2: float, 3: float} selatan, barat, utara, timur (dengan margin kecil) */
    private function boundingBox(): array
    {
        $row = DB::selectOne('SELECT ST_YMin(e) AS s, ST_XMin(e) AS w, ST_YMax(e) AS n, ST_XMax(e) AS e2 FROM (SELECT ST_Extent(boundary::geometry) AS e FROM districts WHERE bps_code LIKE ?) x', [config('ulinkabandung.osm_import_bps_prefix').'%']);
        if ($row === null || $row->s === null) {
            throw new RuntimeException('Tabel districts masih kosong. Jalankan seeder dulu: php artisan db:seed');
        }

        return [round($row->s - 0.005, 4), round($row->w - 0.005, 4), round($row->n + 0.005, 4), round($row->e2 + 0.005, 4)];
    }

    /** @param array{0: float, 1: float, 2: float, 3: float} $b */
    private function query(string $filter, array $b): string
    {
        return sprintf('[out:json][timeout:120];(nwr%s["name"](%s,%s,%s,%s););out tags center;', $filter, $b[0], $b[1], $b[2], $b[3]);
    }

    /** @return list<array<string, mixed>> */
    private function fetch(string $query, string $endpoint): array
    {
        // Jeda bertahap; setelah percobaan terakhir gagal, impor dihentikan (FC-11 langkah 3).
        $response = Http::asForm()
            ->withHeaders(['User-Agent' => 'UlinKaBandung/1.0 (proyek kuliah Pemrograman Web Lanjut, Universitas Widyatama)'])
            ->timeout(150)
            ->retry(config('ulinkabandung.overpass_retry_ms'), throw: false)
            ->post($endpoint, ['data' => $query]);

        if (! $response->successful() || ! is_array($response->json('elements'))) {
            throw new RuntimeException('Overpass API tidak merespons dengan benar (HTTP '.$response->status().'). Impor dihentikan; data lama tidak berubah.');
        }

        return $response->json('elements');
    }

    /**
     * @param  array<string, mixed>  $e
     * @return array<string, mixed>|null null bila tanpa nama atau tanpa koordinat
     */
    private function map(array $e, string $category): ?array
    {
        $tags = $e['tags'] ?? [];
        $lat = $e['lat'] ?? $e['center']['lat'] ?? null;
        $lon = $e['lon'] ?? $e['center']['lon'] ?? null;
        $name = $this->clean($tags['name'] ?? '');
        if ($name === '' || $lat === null || $lon === null || ! isset($e['type'], $e['id'])) {
            return null;
        }

        $address = $this->address($tags);
        $hours = isset($tags['opening_hours']) ? OsmHoursParser::parse((string) $tags['opening_hours']) : null;

        return [
            'type' => (string) $e['type'],
            'id' => (int) $e['id'],
            'slug' => Str::limit(Str::slug($name) ?: 'tempat', 120, '').'-'.substr((string) $e['type'], 0, 1).(int) $e['id'],
            'name' => mb_substr($name, 0, 150),
            'cat' => $category,
            'lat' => (float) $lat,
            'lon' => (float) $lon,
            'address' => $address === '' ? null : mb_substr($address, 0, 255),
            'wifi' => $this->wifi($tags),
            'toilet' => $this->toilet($tags),
            'hours' => $hours,
        ];
    }

    /** @param array<string, string> $tags */
    private function address(array $tags): string
    {
        if (! empty($tags['addr:full'])) {
            return $this->clean($tags['addr:full']);
        }
        if (empty($tags['addr:street'])) {
            return '';
        }

        $address = $this->clean($tags['addr:street']);
        if (! empty($tags['addr:housenumber'])) {
            $address .= ' No. '.$this->clean($tags['addr:housenumber']);
        }
        $sub = $tags['addr:suburb'] ?? $tags['addr:subdistrict'] ?? null;

        return $sub ? $address.', '.$this->clean($sub) : $address;
    }

    /** @param array<string, string> $tags */
    private function wifi(array $tags): string
    {
        return match (strtolower($tags['internet_access'] ?? '')) {
            'wlan', 'wifi', 'yes' => 'AVAILABLE',
            'no' => 'UNAVAILABLE',
            default => 'UNKNOWN',
        };
    }

    /** @param array<string, string> $tags */
    private function toilet(array $tags): string
    {
        return match (strtolower($tags['toilets'] ?? '')) {
            'yes' => 'AVAILABLE',
            'no' => 'UNAVAILABLE',
            default => 'UNKNOWN',
        };
    }

    private function clean(string $s): string
    {
        return trim((string) preg_replace('/\s+/', ' ', (string) preg_replace('/[\x00-\x1F\x7F]/u', ' ', $s)));
    }

    /**
     * @param  list<array<string, mixed>>  $chunk
     * @return array{0: int, 1: int, 2: int, 3: int, 4: int, 5: int} [di dalam kecamatan, tempat baru, dilewati karena ganda, dilewati karena sengaja dihapus, baris fasilitas, baris jam buka]
     */
    private function write(array $chunk): array
    {
        return DB::transaction(function () use ($chunk): array {
            // Bersihkan dulu: bila impor dipanggil di dalam transaksi yang lebih luas, ON COMMIT DROP belum berlaku.
            DB::statement('DROP TABLE IF EXISTS osm_stage, osm_hours');
            DB::statement('CREATE TEMP TABLE osm_stage (osm_type text NOT NULL, osm_id bigint NOT NULL, slug text NOT NULL, name text NOT NULL, cat text NOT NULL, lon double precision NOT NULL, lat double precision NOT NULL, address text, wifi text NOT NULL, toilet text NOT NULL, PRIMARY KEY (osm_type, osm_id)) ON COMMIT DROP');
            DB::statement('CREATE TEMP TABLE osm_hours (osm_type text NOT NULL, osm_id bigint NOT NULL, weekday smallint NOT NULL, opens_at time NOT NULL, closes_at time NOT NULL) ON COMMIT DROP');

            DB::table('osm_stage')->insert(array_map(fn ($p) => [
                'osm_type' => $p['type'], 'osm_id' => $p['id'], 'slug' => $p['slug'], 'name' => $p['name'], 'cat' => $p['cat'],
                'lon' => $p['lon'], 'lat' => $p['lat'], 'address' => $p['address'], 'wifi' => $p['wifi'], 'toilet' => $p['toilet'],
            ], $chunk));

            $hours = [];
            foreach ($chunk as $p) {
                foreach ($p['hours'] ?? [] as [$day, $open, $close]) {
                    $hours[] = ['osm_type' => $p['type'], 'osm_id' => $p['id'], 'weekday' => $day, 'opens_at' => $open, 'closes_at' => $close];
                }
            }
            foreach (array_chunk($hours, 1000) as $rows) {
                DB::table('osm_hours')->insert($rows);
            }

            // Satu pernyataan: tempat dimasukkan, lalu fasilitas dan jam buka hanya untuk baris yang benar-benar baru.
            // Dilewati: titik yang sengaja dihapus (osm_exclusions). Elemen ganda juga dilewati: pernah digabung (osm_aliases), atau bernama sama dengan tempat lain / elemen lain
            // dalam impor ini sejauh < osm_duplicate_radius_m (yang dipertahankan: beralamat, lalu node, lalu id terkecil).
            $r = DB::selectOne(<<<'SQL'
                WITH base AS (
                    SELECT DISTINCT ON (s.osm_type, s.osm_id) s.*, c.id AS category_id, d.id AS district_id,
                           ST_SetSRID(ST_MakePoint(s.lon, s.lat), 4326)::geography AS pt,
                           lower(regexp_replace(trim(s.name), '\s+', ' ', 'g')) AS norm
                    FROM osm_stage s
                    JOIN categories c ON c.code = s.cat
                    JOIN districts d ON ST_Covers(d.boundary, ST_SetSRID(ST_MakePoint(s.lon, s.lat), 4326)::geography)
                        AND d.bps_code LIKE ?
                    ORDER BY s.osm_type, s.osm_id, d.id
                ), cand AS (
                    SELECT b.* FROM base b
                    WHERE NOT EXISTS (SELECT 1 FROM places p WHERE p.osm_aliases @> jsonb_build_array(b.osm_type || '/' || b.osm_id))
                      AND NOT EXISTS (SELECT 1 FROM osm_exclusions x WHERE x.osm_type = b.osm_type AND x.osm_id = b.osm_id)
                      AND NOT EXISTS (
                          SELECT 1 FROM places p
                          WHERE (p.osm_type, p.osm_id) IS DISTINCT FROM (b.osm_type, b.osm_id)
                            AND lower(regexp_replace(trim(p.name), '\s+', ' ', 'g')) = b.norm
                            AND ST_DWithin(p.location, b.pt, ?))
                      AND NOT EXISTS (
                          SELECT 1 FROM base o
                          WHERE o.norm = b.norm AND ST_DWithin(o.pt, b.pt, ?)
                            AND (o.address IS NULL, o.osm_type, o.osm_id) < (b.address IS NULL, b.osm_type, b.osm_id))
                ), ins AS (
                    INSERT INTO places (slug, name, category_id, district_id, address, location, source, osm_type, osm_id, status)
                    SELECT slug, name, category_id, district_id, address, pt, 'OSM', osm_type, osm_id, 'ACTIVE' FROM cand
                    ON CONFLICT (osm_type, osm_id) DO NOTHING
                    RETURNING id, osm_type, osm_id
                ), fac AS (
                    INSERT INTO place_facilities (place_id, facility_id, status)
                    SELECT ins.id, f.id,
                           CASE f.code WHEN 'wifi' THEN s.wifi WHEN 'toilet' THEN s.toilet ELSE 'UNKNOWN' END
                    FROM ins JOIN osm_stage s ON s.osm_type = ins.osm_type AND s.osm_id = ins.osm_id
                    CROSS JOIN facilities f
                    RETURNING 1
                ), hrs AS (
                    INSERT INTO opening_hours (place_id, weekday, opens_at, closes_at)
                    SELECT ins.id, h.weekday, h.opens_at, h.closes_at
                    FROM ins JOIN osm_hours h ON h.osm_type = ins.osm_type AND h.osm_id = ins.osm_id
                    RETURNING 1
                )
                SELECT (SELECT count(*) FROM base) AS inside, (SELECT count(*) FROM ins) AS added,
                       (SELECT count(*) FROM base b WHERE NOT EXISTS (SELECT 1 FROM cand c WHERE c.osm_type = b.osm_type AND c.osm_id = b.osm_id)
                            AND NOT EXISTS (SELECT 1 FROM places p WHERE p.osm_type = b.osm_type AND p.osm_id = b.osm_id)
                            AND NOT EXISTS (SELECT 1 FROM osm_exclusions x WHERE x.osm_type = b.osm_type AND x.osm_id = b.osm_id)) AS dup,
                       (SELECT count(*) FROM base b WHERE EXISTS (SELECT 1 FROM osm_exclusions x WHERE x.osm_type = b.osm_type AND x.osm_id = b.osm_id)
                            AND NOT EXISTS (SELECT 1 FROM places p WHERE p.osm_type = b.osm_type AND p.osm_id = b.osm_id)) AS excl,
                       (SELECT count(*) FROM fac) AS fac, (SELECT count(*) FROM hrs) AS hrs
                SQL, [config('ulinkabandung.osm_import_bps_prefix').'%', (int) config('ulinkabandung.osm_duplicate_radius_m'), (int) config('ulinkabandung.osm_duplicate_radius_m')]);

            return [(int) $r->inside, (int) $r->added, (int) $r->dup, (int) $r->excl, (int) $r->fac, (int) $r->hrs];
        });
    }
}
