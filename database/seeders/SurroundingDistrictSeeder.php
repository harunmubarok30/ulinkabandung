<?php

namespace Database\Seeders;

use App\Services\GeoService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Kecamatan di sekitar Kota Bandung (Kota Cimahi, Kabupaten Bandung, Kabupaten Bandung Barat) agar tempat di
 * perbatasan boleh diusulkan. Sumber batas: OpenStreetMap contributors (ODbL), disimpan di data/districts_sekitar.json.
 *
 * Jaminan tanpa tumpang tindih: tiap poligon baru dipotong (ST_Difference) dari gabungan semua kecamatan yang sudah
 * ada, termasuk yang baru dimasukkan sebelumnya, sehingga tidak ada titik yang masuk dua kecamatan. Poligon lebih dulu
 * diperlebar 25 m agar celah sempit dengan kecamatan Kota Bandung tertutup. Aman dijalankan ulang (kode BPS yang sudah ada dilewati).
 */
class SurroundingDistrictSeeder extends Seeder
{
    private const GROW_METERS = 25;

    private const MIN_PIECE_M2 = 5000;

    public function run(): void
    {
        $path = __DIR__.'/data/districts_sekitar.json';
        $rows = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

        foreach ($rows as $row) {
            DB::transaction(fn () => $this->insertDistrict($row));
        }

        // Zona sekitar (Lembang, Subang, Banjaran, dst.) dibangun dari kecamatan asli, tanpa tumpang tindih.
        app(GeoService::class)->rebuildNearbyZone();
    }

    /** @param array{bps_code: string, name: string, geometry: array<string, mixed>} $row */
    private function insertDistrict(array $row): void
    {
        if (DB::table('districts')->where('bps_code', $row['bps_code'])->exists()) {
            return;
        }

        $cut = DB::selectOne(
            'WITH shape AS (
                SELECT ST_Buffer(ST_MakeValid(ST_SetSRID(ST_GeomFromGeoJSON(?), 4326))::geography, ?)::geometry AS g
             ), taken AS (
                SELECT ST_Union(boundary::geometry) AS u FROM districts WHERE bps_code <> ?
             ), diff AS (
                SELECT ST_CollectionExtract(ST_MakeValid(ST_Difference(shape.g, COALESCE(taken.u, ST_GeomFromText(\'POLYGON EMPTY\', 4326)))), 3) AS g
                FROM shape, taken
             ), pieces AS (
                SELECT (ST_Dump(g)).geom AS g FROM diff
             )
             SELECT ST_AsGeoJSON(ST_Multi(ST_CollectionExtract(ST_MakeValid(ST_Buffer(ST_Collect(g)::geography, -0.1)::geometry), 3))) AS geojson, count(*) AS n
             FROM pieces WHERE ST_Area(g::geography) >= ?',
            [json_encode($row['geometry']), self::GROW_METERS, app(GeoService::class)->zoneCode(), self::MIN_PIECE_M2],
        );

        if ($cut->geojson === null || (int) $cut->n === 0) {
            throw new RuntimeException("Kecamatan {$row['name']} tidak menyisakan wilayah setelah dipotong dari kecamatan lain.");
        }

        DB::insert(
            'INSERT INTO districts (bps_code, name, center, boundary)
             SELECT ?, ?, ST_PointOnSurface(b.g)::geography, b.g::geography
             FROM (SELECT ST_SetSRID(ST_Multi(ST_GeomFromGeoJSON(?)), 4326) AS g) b',
            [$row['bps_code'], $row['name'], $cut->geojson],
        );
    }
}
