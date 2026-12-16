<?php

namespace App\Services;

use App\Enums\FacilityGroup;
use App\Exceptions\DomainRuleException;
use App\Models\Category;
use App\Models\District;
use App\Models\Facility;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Admin · CRUD data master (kategori, kecamatan, fasilitas) dalam transaksi beserta audit.
 * Hapus ditolak bila masih dipakai (relasi ON DELETE RESTRICT) dengan pesan yang jelas, bukan galat basis data.
 */
class MasterDataAdminService
{
    public function __construct(private AuditLogger $audit, private GeoService $geo) {}

    public function createCategory(string $code, string $name, User $admin): Category
    {
        return DB::transaction(function () use ($code, $name, $admin): Category {
            $category = Category::create(['code' => $code, 'name' => $name]);
            $this->audit->log('category.created', $category, ['code' => $code, 'name' => $name], $admin);

            return $category;
        });
    }

    public function updateCategory(Category $category, string $name, User $admin): Category
    {
        return DB::transaction(function () use ($category, $name, $admin): Category {
            $from = $category->name;
            $category->update(['name' => $name]);
            $this->audit->log('category.updated', $category, ['from' => $from, 'to' => $name], $admin);

            return $category;
        });
    }

    public function deleteCategory(Category $category, User $admin): void
    {
        DB::transaction(function () use ($category, $admin): void {
            $used = DB::table('places')->where('category_id', $category->id)->count()
                + DB::table('place_submissions')->where('category_id', $category->id)->count()
                + DB::table('posts')->where('category_id', $category->id)->count();
            if ($used > 0) {
                throw new DomainRuleException("Kategori \"{$category->name}\" masih dipakai {$used} tempat/usulan/postingan, jadi tidak dapat dihapus.");
            }

            $category->delete();
            $this->audit->log('category.deleted', $category, ['code' => $category->code, 'name' => $category->name], $admin);
        });
    }

    public function createFacility(string $code, string $name, FacilityGroup $group, User $admin): Facility
    {
        return DB::transaction(function () use ($code, $name, $group, $admin): Facility {
            $facility = Facility::create(['code' => $code, 'name' => $name, 'group' => $group]);

            // Setiap tempat selalu punya satu baris place_facilities per fasilitas (UNKNOWN sampai diisi).
            DB::statement("INSERT INTO place_facilities (place_id, facility_id, status) SELECT id, ?, 'UNKNOWN' FROM places", [$facility->id]);
            $this->audit->log('facility.created', $facility, ['code' => $code, 'name' => $name, 'group' => $group->value], $admin);

            return $facility;
        });
    }

    public function updateFacility(Facility $facility, string $name, FacilityGroup $group, User $admin): Facility
    {
        return DB::transaction(function () use ($facility, $name, $group, $admin): Facility {
            $from = ['name' => $facility->name, 'group' => $facility->group->value];
            $facility->update(['name' => $name, 'group' => $group]);
            $this->audit->log('facility.updated', $facility, ['from' => $from, 'to' => ['name' => $name, 'group' => $group->value]], $admin);

            return $facility;
        });
    }

    public function deleteFacility(Facility $facility, User $admin): void
    {
        DB::transaction(function () use ($facility, $admin): void {
            $used = DB::table('place_facilities')->where('facility_id', $facility->id)->where('status', '!=', 'UNKNOWN')->count();
            if ($used > 0) {
                throw new DomainRuleException("Fasilitas \"{$facility->name}\" sudah diisi pada {$used} tempat, jadi tidak dapat dihapus.");
            }

            DB::table('place_facilities')->where('facility_id', $facility->id)->delete();
            $facility->delete();
            $this->audit->log('facility.deleted', $facility, ['code' => $facility->code, 'name' => $facility->name], $admin);
        });
    }

    public function createDistrict(string $bpsCode, string $name, float $lat, float $lng, string $boundaryGeoJson, User $admin): District
    {
        return DB::transaction(function () use ($bpsCode, $name, $lat, $lng, $boundaryGeoJson, $admin): District {
            $this->assertNotZoneCode($bpsCode);
            $fitted = $this->fitBoundary($boundaryGeoJson, null);

            $id = DB::selectOne(
                'INSERT INTO districts (bps_code, name, center, boundary)
                 VALUES (?, ?, ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography, ST_SetSRID(ST_GeomFromGeoJSON(?), 4326)::geography)
                 RETURNING id',
                [$bpsCode, $name, $lng, $lat, $fitted],
            )->id;

            $this->geo->rebuildNearbyZone();

            $district = District::findOrFail($id);
            $this->audit->log('district.created', $district, ['bps_code' => $bpsCode, 'name' => $name], $admin);

            return $district;
        });
    }

    public function updateDistrict(District $district, string $bpsCode, string $name, float $lat, float $lng, ?string $boundaryGeoJson, User $admin): District
    {
        return DB::transaction(function () use ($district, $bpsCode, $name, $lat, $lng, $boundaryGeoJson, $admin): District {
            $this->assertNotZone($district);
            $this->assertNotZoneCode($bpsCode);

            DB::update(
                'UPDATE districts SET bps_code = ?, name = ?, center = ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography WHERE id = ?',
                [$bpsCode, $name, $lng, $lat, $district->id],
            );

            if ($boundaryGeoJson !== null) {
                $fitted = $this->fitBoundary($boundaryGeoJson, $district->id);
                DB::update('UPDATE districts SET boundary = ST_SetSRID(ST_GeomFromGeoJSON(?), 4326)::geography WHERE id = ?', [$fitted, $district->id]);

                $stranded = DB::selectOne(
                    'SELECT count(*) AS c FROM places p JOIN districts d ON d.id = p.district_id WHERE d.id = ? AND NOT ST_Covers(d.boundary, p.location)',
                    [$district->id],
                )->c;
                if ($stranded > 0) {
                    throw new DomainRuleException("Batas baru membuat {$stranded} tempat di kecamatan \"{$district->name}\" berada di luar wilayahnya. Perluas batasnya atau pindahkan tempat itu dulu.");
                }
                $this->geo->rebuildNearbyZone();
            }

            $district = District::findOrFail($district->id);
            $this->audit->log('district.updated', $district, ['bps_code' => $bpsCode, 'name' => $name, 'boundary_replaced' => $boundaryGeoJson !== null], $admin);

            return $district;
        });
    }

    public function deleteDistrict(District $district, User $admin): void
    {
        DB::transaction(function () use ($district, $admin): void {
            $this->assertNotZone($district);

            $used = DB::table('places')->where('district_id', $district->id)->count()
                + DB::table('place_submissions')->where('district_id', $district->id)->count();
            if ($used > 0) {
                throw new DomainRuleException("Kecamatan \"{$district->name}\" masih dipakai {$used} tempat/usulan, jadi tidak dapat dihapus.");
            }

            $district->delete();
            $this->geo->rebuildNearbyZone();
            $this->audit->log('district.deleted', $district, ['bps_code' => $district->bps_code, 'name' => $district->name], $admin);
        });
    }

    /** Zona sekitar dihitung otomatis dari kecamatan asli, jadi tidak boleh diubah atau dihapus manual. */
    private function assertNotZone(District $district): void
    {
        if ($district->bps_code === $this->geo->zoneCode()) {
            throw new DomainRuleException('"'.$district->name.'" adalah zona otomatis di sekitar kecamatan terdaftar dan tidak dapat diubah atau dihapus. Tambahkan kecamatan asli, maka zona menyesuaikan sendiri.');
        }
    }

    private function assertNotZoneCode(string $bpsCode): void
    {
        if ($bpsCode === $this->geo->zoneCode()) {
            throw new DomainRuleException('Kode BPS itu dicadangkan untuk zona otomatis. Gunakan kode lain.');
        }
    }

    /**
     * Validasi batas wilayah dan pastikan tidak tumpang tindih dengan kecamatan asli lain. Tumpang tindih besar
     * (> 5.000 m2) ditolak dengan menyebut nama kecamatannya; sisa kecil dipotong otomatis. Hasil diperkecil 10 cm
     * agar tepi yang bersinggungan tidak tumpang tindih akibat pembulatan angka.
     */
    private function fitBoundary(string $geoJson, ?int $ignoreId): string
    {
        $valid = DB::selectOne('SELECT ST_IsValid(ST_GeomFromGeoJSON(?)) AS ok', [$geoJson])->ok;
        if (! $valid) {
            throw new DomainRuleException('Batas wilayah (GeoJSON) tidak valid, misalnya garis berpotongan sendiri.');
        }

        $row = DB::selectOne(
            'WITH n AS (
                SELECT ST_MakeValid(ST_SetSRID(ST_GeomFromGeoJSON(?), 4326)) AS g
             ), others AS (
                SELECT name, boundary::geometry AS b FROM districts WHERE bps_code <> ? AND id IS DISTINCT FROM ?
             )
             SELECT
                (SELECT string_agg(o.name, \', \') FROM others o, n WHERE ST_Intersects(n.g, o.b) AND ST_Area(ST_Intersection(n.g, o.b)::geography) > 5000) AS conflicts,
                ST_AsGeoJSON(ST_Multi(ST_CollectionExtract(ST_MakeValid(ST_Buffer(
                    ST_CollectionExtract(ST_MakeValid(ST_Difference(n.g, COALESCE((SELECT ST_Union(b) FROM others), ST_GeomFromText(\'POLYGON EMPTY\', 4326)))), 3)::geography,
                    -0.1)::geometry), 3))) AS geojson
             FROM n',
            [$geoJson, $this->geo->zoneCode(), $ignoreId],
        );

        if ($row->conflicts !== null) {
            throw new DomainRuleException("Batas wilayah tumpang tindih dengan kecamatan: {$row->conflicts}. Sesuaikan batasnya agar tidak saling menimpa.");
        }
        if ($row->geojson === null || str_contains($row->geojson, '[]')) {
            throw new DomainRuleException('Batas wilayah tidak menyisakan area setelah dipotong dari kecamatan lain.');
        }

        return $row->geojson;
    }
}
