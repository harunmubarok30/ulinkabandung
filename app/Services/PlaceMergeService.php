<?php

namespace App\Services;

use App\Exceptions\DomainRuleException;
use App\Jobs\PurgeUserFilesJob;
use App\Models\Place;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Menggabungkan tempat ganda: semua data yang menempel pada kembaran (review, favorit, pemilik, jam buka, fasilitas,
 * harga, menu, laporan, usulan) dipindahkan ke tempat yang dipertahankan, lalu kembarannya dihapus. Referensi OSM
 * kembaran disimpan di places.osm_aliases agar impor OSM berikutnya tidak memasukkannya lagi.
 */
class PlaceMergeService
{
    public function __construct(private PlaceAggregateService $aggregates, private AuditLogger $audit, private PlacePhotoService $placePhotos) {}

    /**
     * Jumlah baris yang dipindahkan per jenis data. `facilities` = status fasilitas yang diisi dari kembaran;
     * `dropped` = baris kembaran yang tidak dipindahkan karena tempat tujuan sudah punya datanya.
     *
     * @return array{reviews: int, favorites: int, ownerships: int, opening_hours: int, facilities: int, price: int, menu_items: int, reports: int, submissions: int, collections: int, posts: int, dropped: int, photos: int}
     */
    public function merge(Place $keep, Place $duplicate, ?User $actor = null): array
    {
        if ($keep->id === $duplicate->id) {
            throw new DomainRuleException('Tempat tidak dapat digabung dengan dirinya sendiri.');
        }

        return DB::transaction(function () use ($keep, $duplicate, $actor): array {
            // Kunci keduanya dengan urutan id tetap agar dua penggabungan bersamaan tidak saling menunggu.
            $locked = Place::lockForUpdate()->whereIn('id', [$keep->id, $duplicate->id])->orderBy('id')->get()->keyBy('id');
            $keep = $locked[$keep->id] ?? throw new DomainRuleException("Tempat #{$keep->id} tidak ditemukan.");
            $dup = $locked[$duplicate->id] ?? throw new DomainRuleException("Tempat #{$duplicate->id} tidak ditemukan.");
            $k = $keep->id;
            $d = $dup->id;

            $sameReviewer = DB::table('reviews as a')->join('reviews as b', 'a.user_id', '=', 'b.user_id')
                ->where('a.place_id', $d)->where('b.place_id', $k)->count();
            if ($sameReviewer > 0) {
                throw new DomainRuleException("{$sameReviewer} pengguna sudah mereview kedua tempat. Hapus salah satu review mereka dulu, lalu gabungkan lagi.");
            }

            $before = $this->attachedRows($d);
            $moved = [
                'reviews' => DB::update('UPDATE reviews SET place_id = ? WHERE place_id = ?', [$k, $d]),
                'favorites' => DB::update('UPDATE favorites f SET place_id = ? WHERE f.place_id = ? AND NOT EXISTS (SELECT 1 FROM favorites x WHERE x.place_id = ? AND x.user_id = f.user_id)', [$k, $d, $k]),
                'ownerships' => DB::update("UPDATE place_ownerships o SET place_id = ? WHERE o.place_id = ? AND (o.status = 'REJECTED' OR NOT EXISTS (SELECT 1 FROM place_ownerships x WHERE x.place_id = ? AND x.user_id = o.user_id AND x.status <> 'REJECTED'))", [$k, $d, $k]),
                'opening_hours' => DB::update('UPDATE opening_hours SET place_id = ? WHERE place_id = ? AND NOT EXISTS (SELECT 1 FROM opening_hours x WHERE x.place_id = ?)', [$k, $d, $k]),
                'facilities' => DB::update("UPDATE place_facilities pf SET status = x.status FROM place_facilities x WHERE pf.place_id = ? AND x.place_id = ? AND x.facility_id = pf.facility_id AND pf.status = 'UNKNOWN' AND x.status <> 'UNKNOWN'", [$k, $d]),
                'price' => DB::update('UPDATE place_prices SET place_id = ? WHERE place_id = ? AND NOT EXISTS (SELECT 1 FROM place_prices x WHERE x.place_id = ?)', [$k, $d, $k]),
                'menu_items' => DB::update('UPDATE menu_items m SET place_id = ? WHERE m.place_id = ? AND NOT EXISTS (SELECT 1 FROM menu_items x WHERE x.place_id = ? AND lower(x.name) = lower(m.name))', [$k, $d, $k]),
                'reports' => DB::update("UPDATE place_reports r SET place_id = ? WHERE r.place_id = ? AND (r.status <> 'OPEN' OR NOT EXISTS (SELECT 1 FROM place_reports x WHERE x.place_id = ? AND x.reporter_id = r.reporter_id AND x.status = 'OPEN'))", [$k, $d, $k]),
                'submissions' => DB::update('UPDATE place_submissions SET place_id = ? WHERE place_id = ?', [$k, $d]),
                // Isi koleksi pindah ke tempat tujuan (kecuali koleksi yang sudah memuatnya); postingan Kabar ikut menaut tempat tujuan.
                'collections' => DB::update('UPDATE collection_places c SET place_id = ? WHERE c.place_id = ? AND NOT EXISTS (SELECT 1 FROM collection_places x WHERE x.place_id = ? AND x.collection_id = c.collection_id)', [$k, $d, $k]),
                'posts' => DB::update('UPDATE posts SET place_id = ?, updated_at = now() WHERE place_id = ?', [$k, $d]),
            ];

            // Foto resmi kembaran ikut pindah (yang melebihi batas dibuang bersama berkasnya) sebelum kembarannya dihapus.
            $photoMove = $this->placePhotos->transfer($dup, $keep);

            // Bukti klaim ganda yang ikut terhapus bersama kembaran tidak boleh tertinggal sebagai berkas yatim.
            $evidence = DB::table('place_ownerships')->where('place_id', $d)->whereNotNull('evidence_path')->pluck('evidence_path')->all();

            $aliases = collect($dup->osm_aliases ?? [])
                ->when($dup->osm_type !== null, fn ($c) => $c->push($dup->osm_type.'/'.$dup->osm_id))
                ->values()->all();
            DB::update(
                "UPDATE places SET osm_aliases = (SELECT COALESCE(jsonb_agg(DISTINCT v), '[]'::jsonb) FROM jsonb_array_elements(osm_aliases || ?::jsonb) v),
                    address = COALESCE(address, ?), updated_at = now() WHERE id = ?",
                [json_encode($aliases), $dup->address, $k],
            );

            $this->audit->log('place.merged', $keep, [
                'duplicate_id' => $d, 'duplicate_name' => $dup->name, 'duplicate_slug' => $dup->slug,
                'duplicate_osm' => $dup->osm_type !== null ? $dup->osm_type.'/'.$dup->osm_id : null, 'moved' => $moved,
            ], $actor);

            $dup->delete();
            $this->aggregates->refresh($k);

            if ($evidence !== []) {
                PurgeUserFilesJob::dispatch([], $evidence)->afterCommit();
            }

            $moved['dropped'] = $before - array_sum($moved) + $moved['facilities'];

            return $moved + ['photos' => $photoMove['moved']];
        });
    }

    /** Jumlah baris yang menempel pada satu tempat (kecuali fasilitas yang selalu 8 baris per tempat). */
    private function attachedRows(int $placeId): int
    {
        return (int) DB::selectOne(
            'SELECT (SELECT count(*) FROM reviews WHERE place_id = ?) + (SELECT count(*) FROM favorites WHERE place_id = ?)
                  + (SELECT count(*) FROM place_ownerships WHERE place_id = ?) + (SELECT count(*) FROM opening_hours WHERE place_id = ?)
                  + (SELECT count(*) FROM place_prices WHERE place_id = ?) + (SELECT count(*) FROM menu_items WHERE place_id = ?)
                  + (SELECT count(*) FROM place_reports WHERE place_id = ?) + (SELECT count(*) FROM place_submissions WHERE place_id = ?)
                  + (SELECT count(*) FROM collection_places WHERE place_id = ?) + (SELECT count(*) FROM posts WHERE place_id = ?) AS n',
            array_fill(0, 10, $placeId),
        )->n;
    }
}
