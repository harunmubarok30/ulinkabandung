<?php

namespace App\Services;

use App\Exceptions\DomainRuleException;
use App\Http\Controllers\PlaceMapController;
use App\Jobs\PurgeUserFilesJob;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Memangkas jumlah tempat per kategori ke target tertentu.
 *
 * Urutan yang dipertahankan per kategori:
 *  0. tempat dengan data pengguna (review, favorit, pemilik, usulan, laporan, harga, menu) atau bukan dari OSM — selalu dipertahankan;
 *  1. punya jam buka dan alamat; 2. punya salah satunya; 3. tanpa keduanya.
 * Di dalam tingkat yang sama tempat diambil bergiliran per kecamatan (yang fasilitasnya paling banyak diketahui lebih dulu),
 * supaya sebaran di peta tetap merata. Titik OSM yang dihapus dicatat di osm_exclusions agar impor ulang tidak memasukkannya lagi.
 */
class PlaceTrimService
{
    /**
     * Rencana tanpa mengubah data.
     *
     * @param  array<string, int>  $targets  kode kategori => jumlah tempat yang dipertahankan
     * @return array<string, array{total: int, keep: int, delete: int, protected: int, keep_ids: list<int>, delete_ids: list<int>, districts_before: int, districts_after: int}>
     */
    public function plan(array $targets): array
    {
        $this->validateTargets($targets);

        $rows = DB::select(<<<'SQL'
            WITH s AS (
                SELECT p.id, c.code, p.district_id,
                    CASE
                        WHEN p.source <> 'OSM'
                          OR EXISTS (SELECT 1 FROM reviews r WHERE r.place_id = p.id)
                          OR EXISTS (SELECT 1 FROM favorites f WHERE f.place_id = p.id)
                          OR EXISTS (SELECT 1 FROM collection_places cp WHERE cp.place_id = p.id)
                          OR EXISTS (SELECT 1 FROM posts po WHERE po.place_id = p.id)
                          OR EXISTS (SELECT 1 FROM place_ownerships o WHERE o.place_id = p.id)
                          OR EXISTS (SELECT 1 FROM place_submissions x WHERE x.place_id = p.id)
                          OR EXISTS (SELECT 1 FROM place_reports y WHERE y.place_id = p.id)
                          OR EXISTS (SELECT 1 FROM place_prices z WHERE z.place_id = p.id)
                          OR EXISTS (SELECT 1 FROM menu_items m WHERE m.place_id = p.id)
                          OR EXISTS (SELECT 1 FROM place_photos pp WHERE pp.place_id = p.id) THEN 0
                        WHEN EXISTS (SELECT 1 FROM opening_hours h WHERE h.place_id = p.id) AND coalesce(p.address, '') <> '' THEN 1
                        WHEN EXISTS (SELECT 1 FROM opening_hours h WHERE h.place_id = p.id) OR coalesce(p.address, '') <> '' THEN 2
                        ELSE 3
                    END AS tier,
                    (SELECT count(*) FROM place_facilities pf WHERE pf.place_id = p.id AND pf.status <> 'UNKNOWN') AS known
                FROM places p
                JOIN categories c ON c.id = p.category_id
                WHERE c.code = ANY (?::text[])
            ), r AS (
                SELECT s.*, row_number() OVER (PARTITION BY code, tier, district_id ORDER BY known DESC, id) AS turn FROM s
            )
            SELECT id, code, district_id, tier, row_number() OVER (PARTITION BY code ORDER BY tier, turn, known DESC, id) AS pos
            FROM r
            SQL, ['{'.implode(',', array_keys($targets)).'}']);

        $plan = [];
        foreach ($targets as $code => $target) {
            $plan[$code] = ['total' => 0, 'keep' => 0, 'delete' => 0, 'protected' => 0, 'keep_ids' => [], 'delete_ids' => [], 'districts_before' => 0, 'districts_after' => 0];
        }

        $before = $after = [];
        foreach ($rows as $row) {
            $p = &$plan[$row->code];
            $p['total']++;
            $before[$row->code][$row->district_id] = true;
            $keep = (int) $row->tier === 0 || (int) $row->pos <= $targets[$row->code];
            if ((int) $row->tier === 0) {
                $p['protected']++;
            }
            if ($keep) {
                $p['keep_ids'][] = (int) $row->id;
                $after[$row->code][$row->district_id] = true;
            } else {
                $p['delete_ids'][] = (int) $row->id;
            }
            unset($p);
        }

        foreach ($plan as $code => &$p) {
            $p['keep'] = count($p['keep_ids']);
            $p['delete'] = count($p['delete_ids']);
            $p['districts_before'] = count($before[$code] ?? []);
            $p['districts_after'] = count($after[$code] ?? []);
        }
        unset($p);

        return $plan;
    }

    /**
     * Menjalankan rencana dalam satu transaksi.
     *
     * @param  array<string, int>  $targets
     * @return array<string, array{total: int, keep: int, delete: int, protected: int, districts_before: int, districts_after: int}>
     */
    public function trim(array $targets, ?User $actor = null): array
    {
        return DB::transaction(function () use ($targets, $actor): array {
            DB::statement('LOCK TABLE places IN SHARE ROW EXCLUSIVE MODE');
            $plan = $this->plan($targets);
            $ids = array_merge(...array_values(array_map(fn ($p) => $p['delete_ids'], $plan)));

            $excluded = 0;
            $evidence = [];
            foreach (array_chunk($ids, 1000) as $chunk) {
                $list = '{'.implode(',', $chunk).'}';

                // Titik OSM sendiri dan kembaran yang pernah digabung ke tempat ini (osm_aliases).
                $excluded += DB::affectingStatement(<<<'SQL'
                    INSERT INTO osm_exclusions (osm_type, osm_id, reason, name)
                    SELECT osm_type, osm_id, 'TRIMMED', left(name, 255) FROM places WHERE id = ANY (?::bigint[]) AND osm_type IS NOT NULL
                    UNION
                    SELECT split_part(a, '/', 1), split_part(a, '/', 2)::bigint, 'TRIMMED', left(name, 255)
                    FROM places, jsonb_array_elements_text(osm_aliases) a WHERE id = ANY (?::bigint[])
                    ON CONFLICT (osm_type, osm_id) DO NOTHING
                    SQL, [$list, $list]);

                $evidence = array_merge($evidence, DB::table('place_ownerships')->whereIn('place_id', $chunk)->whereNotNull('evidence_path')->pluck('evidence_path')->all());
                DB::table('places')->whereIn('id', $chunk)->delete();
            }

            $summary = array_map(fn ($p) => array_diff_key($p, ['keep_ids' => 1, 'delete_ids' => 1]), $plan);

            AuditLog::create([
                'actor_id' => $actor?->getKey(),
                'action' => 'place.trimmed',
                'subject_type' => 'Place',
                'subject_id' => 0,
                'payload' => ['target' => $targets, 'hasil' => $summary, 'osm_dikecualikan' => $excluded],
            ]);

            if ($evidence !== []) {
                PurgeUserFilesJob::dispatch([], $evidence)->afterCommit();
            }
            DB::afterCommit(fn () => Cache::forget(PlaceMapController::CACHE_KEY));

            return $summary;
        });
    }

    /** @param array<string, int> $targets */
    private function validateTargets(array $targets): void
    {
        if ($targets === []) {
            throw new DomainRuleException('Sebutkan minimal satu kategori, mis. cafe=200.');
        }

        $known = DB::table('categories')->pluck('code')->all();
        foreach ($targets as $code => $target) {
            if (! in_array($code, $known, true)) {
                throw new DomainRuleException("Kategori \"$code\" tidak dikenal. Pilihan: ".implode(', ', $known).'.');
            }
            if ($target < 0) {
                throw new DomainRuleException("Target $code tidak boleh negatif.");
            }
        }
    }
}
