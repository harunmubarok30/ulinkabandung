<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** PostGIS: menentukan kecamatan dari titik (ST_Covers) dan mencari kandidat duplikat. */
class GeoService
{
    /** Perkecilan poligon hasil pemotongan agar tidak ada sisa tumpang tindih sebesar pembulatan angka (meter). */
    private const SEPARATION_METERS = 0.1;

    /**
     * Kecamatan yang mencakup titik (kecamatan asli lebih diutamakan daripada zona sekitar);
     * null bila titik di luar semua kecamatan dan zona layanan (K17).
     */
    public function districtIdAt(float $lat, float $lng): ?int
    {
        $id = DB::table('districts')
            ->whereRaw('ST_Covers(boundary, ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography)', [$lng, $lat])
            ->orderByRaw('(bps_code = ?) asc', [$this->zoneCode()])
            ->value('id');

        return $id === null ? null : (int) $id;
    }

    /**
     * Status cakupan sebuah titik: `inside` (kecamatan terdaftar), `nearby` (zona sekitar, boleh dengan peringatan),
     * atau `far` (terlalu jauh, ditolak) beserta jarak ke batas kecamatan terdekat.
     *
     * @return array{status: string, district_id: ?int, district: ?string, distance_km: ?float, message: ?string}
     */
    public function coverageAt(float $lat, float $lng): array
    {
        $districtId = $this->districtIdAt($lat, $lng);

        if ($districtId !== null) {
            $district = DB::table('districts')->where('id', $districtId)->first(['name', 'bps_code']);
            $nearby = $district->bps_code === $this->zoneCode();

            return [
                'status' => $nearby ? 'nearby' : 'inside',
                'district_id' => $districtId,
                'district' => $district->name,
                'distance_km' => null,
                'message' => $nearby
                    ? 'Lokasi ini di luar Kota Bandung (zona sekitar). Pastikan tempatnya memang berada di sini sebelum mengirim usulan.'
                    : null,
            ];
        }

        $distance = $this->distanceToServiceAreaKm($lat, $lng);

        return ['status' => 'far', 'district_id' => null, 'district' => null, 'distance_km' => $distance, 'message' => $this->outsideMessage($lat, $lng)];
    }

    /** Jarak (km) dari titik ke batas kecamatan terdaftar terdekat, tanpa menghitung zona sekitar; null bila tidak ada kecamatan. */
    public function distanceToServiceAreaKm(float $lat, float $lng): ?float
    {
        $meters = DB::table('districts')
            ->where('bps_code', '<>', $this->zoneCode())
            ->selectRaw('min(ST_Distance(boundary, ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography)) as d', [$lng, $lat])
            ->value('d');

        return $meters === null ? null : round($meters / 1000, 1);
    }

    /** Pesan untuk titik di luar wilayah layanan, menyebut jarak dan batas maksimal agar pengguna tahu seberapa jauh. */
    public function outsideMessage(float $lat, float $lng): string
    {
        $distance = $this->distanceToServiceAreaKm($lat, $lng);
        $max = (int) config('ulinkabandung.nearby_zone_km');

        $far = $distance === null ? '' : ' (sekitar '.number_format($distance, 1, ',', '.').' km dari batas Kota Bandung dan sekitarnya)';

        return "Lokasi terlalu jauh dari Kota Bandung{$far}. Tempat yang dapat diusulkan hanya di Kota Bandung, Cimahi, seluruh Kabupaten Bandung, daerah sekitar maksimal {$max} km dari batas kota (mis. Banjaran), Lembang, dan Subang. Daerah seperti Garut tidak dapat diusulkan. Geser pin ke dalam wilayah tersebut.";
    }

    public function zoneCode(): string
    {
        return (string) config('ulinkabandung.nearby_zone_code');
    }

    /**
     * Hitung ulang zona sekitar: cincin selebar `nearby_zone_km` di luar gabungan semua kecamatan asli. Zona selalu
     * dibangun dari kecamatan asli sehingga tidak mungkin tumpang tindih dengan kecamatan mana pun, dan otomatis
     * menyusut atau melebar saat kecamatan ditambah, diubah, atau dihapus. Tempat di zona yang kini tercakup
     * kecamatan asli dipindahkan ke kecamatan itu.
     */
    public function rebuildNearbyZone(): void
    {
        DB::transaction(function (): void {
            $code = $this->zoneCode();
            $meters = (float) config('ulinkabandung.nearby_zone_km') * 1000;

            // Area tambahan (mis. Lembang, Subang) berupa lingkaran di sekitar titik pusatnya, digabung ke cincin.
            $extraSql = '';
            $extraBindings = [];
            foreach ((array) config('ulinkabandung.extra_zones') as $extra) {
                $extraSql .= ', ST_Buffer(ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography, ?)::geometry';
                array_push($extraBindings, $extra['lng'], $extra['lat'], (float) $extra['radius_km'] * 1000);
            }

            $ring = DB::selectOne(
                "WITH real AS (
                    SELECT ST_Union(boundary::geometry) AS u FROM districts WHERE bps_code <> ?
                 ), core AS (
                    SELECT ST_Union(boundary::geometry) AS c FROM districts WHERE bps_code <> ? AND NOT (bps_code = ANY (?::text[]))
                 ), simple AS (
                    SELECT ST_SimplifyPreserveTopology(COALESCE(core.c, real.u), 0.0002) AS s, real.u FROM real, core
                 ), allowed AS (
                    SELECT ST_Union(ARRAY[ST_Buffer(s::geography, ?)::geometry{$extraSql}]) AS a, u FROM simple WHERE u IS NOT NULL
                 ), cut AS (
                    SELECT ST_CollectionExtract(ST_MakeValid(ST_Difference(a, u)), 3) AS g FROM allowed
                 )
                 SELECT ST_AsGeoJSON(ST_Multi(ST_CollectionExtract(ST_MakeValid(ST_Buffer(g::geography, ?)::geometry), 3))) AS geojson FROM cut",
                [$code, $code, '{'.implode(',', (array) config('ulinkabandung.wide_area_codes')).'}', $meters, ...$extraBindings, -self::SEPARATION_METERS],
            )?->geojson;

            if ($ring === null) {
                return; // belum ada kecamatan asli: tidak ada zona
            }

            $exists = DB::table('districts')->where('bps_code', $code)->exists();
            $shape = 'ST_SetSRID(ST_Multi(ST_GeomFromGeoJSON(?)), 4326)';

            if ($exists) {
                DB::update("UPDATE districts SET boundary = {$shape}::geography, center = ST_PointOnSurface({$shape})::geography WHERE bps_code = ?", [$ring, $ring, $code]);
            } else {
                DB::insert(
                    "INSERT INTO districts (bps_code, name, center, boundary) VALUES (?, ?, ST_PointOnSurface({$shape})::geography, {$shape}::geography)",
                    [$code, config('ulinkabandung.nearby_zone_name'), $ring, $ring],
                );
            }

            $zoneId = (int) DB::table('districts')->where('bps_code', $code)->value('id');
            DB::update(
                'UPDATE places p SET district_id = d.id FROM districts d
                 WHERE p.district_id = ? AND d.bps_code <> ? AND ST_Covers(d.boundary, p.location)',
                [$zoneId, $code],
            );
        });
    }

    /**
     * Kandidat duplikat dari places (status apa pun kecuali DRAFT) dan usulan PENDING (FC-9B):
     * - dalam radius 100 m dengan nama mirip (similarity ≥ 0,4);
     * - di mana pun dengan nama (hampir) sama persis (similarity ≥ 0,9), misalnya pin yang meleset atau cabang lain.
     * `blocking` = nama (hampir) sama persis dan dalam radius 100 m: tempatnya sudah ada, usulan baru ditolak.
     * Urutan: blocking dulu, lalu yang dalam radius, lalu paling mirip dan terdekat.
     *
     * @return list<array{type: string, id: int, name: string, slug: ?string, category: ?string, district: ?string, distance_m: int, similarity: float, nearby: bool, blocking: bool}>
     */
    public function findDuplicates(string $name, float $lat, float $lng, ?int $exceptSubmissionId = null): array
    {
        $radius = (int) config('ulinkabandung.duplicate_radius_m');
        $threshold = (float) config('ulinkabandung.duplicate_similarity');
        $same = (float) config('ulinkabandung.duplicate_same_name_similarity');
        $pt = 'ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography';

        $rows = DB::select(
            "SELECT * FROM (
                SELECT 'place' AS type, p.id, p.name, p.slug, c.name AS category, dt.name AS district,
                       ST_Distance(p.location, $pt) AS distance_m, similarity(p.name, ?) AS sim
                FROM places p JOIN categories c ON c.id = p.category_id LEFT JOIN districts dt ON dt.id = p.district_id
                WHERE p.status <> 'DRAFT'
              UNION ALL
                SELECT 'submission', s.id, s.name, NULL, c.name, dt.name,
                       ST_Distance(s.location, $pt), similarity(s.name, ?)
                FROM place_submissions s JOIN categories c ON c.id = s.category_id LEFT JOIN districts dt ON dt.id = s.district_id
                WHERE s.status = 'PENDING' AND s.id IS DISTINCT FROM ?
             ) d
             WHERE (d.distance_m <= ? AND d.sim >= ?) OR d.sim >= ?
             ORDER BY (d.distance_m <= ? AND d.sim >= ?) DESC, (d.distance_m <= ?) DESC, d.sim DESC, d.distance_m ASC
             LIMIT 5",
            [$lng, $lat, $name, $lng, $lat, $name, $exceptSubmissionId, $radius, $threshold, $same, $radius, $same, $radius],
        );

        return array_map(fn ($r) => [
            'type' => $r->type,
            'id' => (int) $r->id,
            'name' => $r->name,
            'slug' => $r->slug,
            'category' => $r->category,
            'district' => $r->district,
            'distance_m' => (int) round($r->distance_m),
            'similarity' => round((float) $r->sim, 2),
            'nearby' => $r->distance_m <= $radius,
            'blocking' => $r->distance_m <= $radius && $r->sim >= $same,
        ], $rows);
    }

    /** Pesan penolakan untuk kandidat `blocking` dari findDuplicates(). */
    public function duplicateMessage(array $candidate): string
    {
        return $candidate['type'] === 'place'
            ? "\"{$candidate['name']}\" sudah terdaftar di lokasi ini ({$candidate['distance_m']} m dari pin). Buka halamannya untuk memberi review, atau klaim bila Anda pemiliknya."
            : "\"{$candidate['name']}\" di lokasi ini sudah diusulkan dan sedang ditinjau Admin. Tunggu hasilnya; tidak perlu mengusulkan lagi.";
    }

    /** Slug unik dari nama; bentrok diberi akhiran angka (-2, -3, …). Slug tidak berubah saat nama diubah. */
    public function uniqueSlug(string $name): string
    {
        $base = Str::limit(Str::slug($name) ?: 'tempat', 140, '');
        $slug = $base;
        for ($i = 2; DB::table('places')->where('slug', $slug)->exists(); $i++) {
            $slug = $base.'-'.$i;
        }

        return $slug;
    }
}
