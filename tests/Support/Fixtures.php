<?php

namespace Tests\Support;

use App\Models\Place;
use App\Models\Review;
use App\Models\User;
use App\Services\PlaceAggregateService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Data contoh yang valid menurut skema asli (dimasukkan lewat SQL agar tidak bergantung pada
 * mass assignment model). Dipakai bersama RefreshDatabase: semua dibatalkan di akhir tiap tes.
 */
trait Fixtures
{
    protected function category(string $code = 'cafe'): int
    {
        $names = ['cafe' => 'Cafe', 'kuliner' => 'Kuliner', 'wisata' => 'Wisata', 'nongkrong' => 'Tempat Nongkrong'];

        return (int) (DB::table('categories')->where('code', $code)->value('id')
            ?? DB::table('categories')->insertGetId(['code' => $code, 'name' => $names[$code] ?? ucfirst($code)]));
    }

    /** Kecamatan uji berupa kotak besar yang mencakup pusat Kota Bandung; $west/$east dapat dipakai untuk kecamatan kedua. */
    protected function district(string $name = 'Coblong', string $bps = '3273230', float $west = 107.55, float $east = 107.70): int
    {
        $existing = DB::table('districts')->where('bps_code', $bps)->value('id');
        if ($existing) {
            return (int) $existing;
        }

        $north = -6.85;
        $south = -7.00;
        $cx = ($west + $east) / 2;

        return (int) DB::selectOne(
            'INSERT INTO districts (bps_code, name, center, boundary) VALUES (?, ?, ST_GeogFromText(?), ST_GeogFromText(?)) RETURNING id',
            [
                $bps, $name,
                "POINT($cx -6.92)",
                "MULTIPOLYGON((($west $south, $east $south, $east $north, $west $north, $west $south)))",
            ],
        )->id;
    }

    protected function facilities(): void
    {
        $rows = [
            ['parkir', 'Parkir', 'UMUM'], ['wifi', 'Wi-Fi', 'UMUM'], ['toilet', 'Toilet', 'UMUM'], ['mushola', 'Mushola', 'UMUM'],
            ['parkir_mobil', 'Parkir mobil', 'AKSES'], ['jalan_menanjak', 'Jalan menanjak / sempit', 'AKSES'],
            ['dekat_angkot', 'Dekat jalur angkot', 'AKSES'], ['dekat_tmb', 'Dekat halte Trans Metro Bandung', 'AKSES'],
            ['colokan', 'Colokan / stopkontak', 'UMUM'],
        ];
        foreach ($rows as [$code, $name, $group]) {
            DB::table('facilities')->insertOrIgnore(['code' => $code, 'name' => $name, 'group' => $group]);
        }
    }

    /** @param array<string, mixed> $o status, name, slug, lat, lng, category, source, address */
    protected function place(array $o = []): Place
    {
        $name = $o['name'] ?? 'Kopi Uji '.Str::random(4);
        $lat = $o['lat'] ?? -6.8915;
        $lng = $o['lng'] ?? 107.6107;

        $id = DB::selectOne(
            'INSERT INTO places (slug, name, category_id, district_id, address, location, source, status)
             VALUES (?, ?, ?, ?, ?, ST_GeogFromText(?), ?, ?) RETURNING id',
            [
                $o['slug'] ?? Str::slug($name).'-'.Str::lower(Str::random(5)),
                $name,
                $this->category($o['category'] ?? 'cafe'),
                $this->district(),
                $o['address'] ?? 'Jl. Contoh No. 1, Bandung',
                "POINT($lng $lat)",
                $o['source'] ?? 'ADMIN',
                $o['status'] ?? 'ACTIVE',
            ],
        )->id;

        return Place::findOrFail($id);
    }

    /** @param array<string, mixed> $o status, body, helpful_count, published_at, public_id */
    protected function review(User $user, Place $place, int $rating = 5, array $o = []): Review
    {
        $id = DB::table('reviews')->insertGetId([
            'public_id' => $o['public_id'] ?? (string) Str::uuid(),
            'user_id' => $user->id,
            'place_id' => $place->id,
            'rating' => $rating,
            'body' => $o['body'] ?? null,
            'status' => $o['status'] ?? 'PUBLISHED',
            'helpful_count' => $o['helpful_count'] ?? 0,
            'submission_key' => (string) Str::uuid(),
            'published_at' => $o['published_at'] ?? now(),
        ]);

        if (($o['status'] ?? 'PUBLISHED') === 'PUBLISHED') {
            app(PlaceAggregateService::class)->refresh($place->id);
        }

        return Review::findOrFail($id);
    }
}
