<?php

namespace App\Services;

use App\Data\PlaceInfoData;
use App\Enums\PlaceStatus;
use App\Exceptions\DomainRuleException;
use App\Jobs\PurgeUserFilesJob;
use App\Models\Place;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** FC-12A · Admin menambah tempat (DRAFT) dan mengatur siklus hidupnya; keduanya dalam transaksi beserta audit. */
class PlaceAdminService
{
    /** Hanya transisi sah (Perancangan 3.6): DRAFT → ACTIVE, ACTIVE → CLOSED, CLOSED → ACTIVE. */
    private const TRANSITIONS = [
        'DRAFT' => ['ACTIVE'],
        'ACTIVE' => ['CLOSED'],
        'CLOSED' => ['ACTIVE'],
    ];

    public function __construct(
        private GeoService $geo,
        private PlaceInfoService $info,
        private AuditLogger $audit,
    ) {}

    public function create(PlaceInfoData $d, User $admin): Place
    {
        return DB::transaction(function () use ($d, $admin): Place {
            $districtId = $this->geo->districtIdAt($d->lat, $d->lng)
                ?? throw new DomainRuleException($this->geo->outsideMessage($d->lat, $d->lng));

            $id = DB::selectOne(
                "INSERT INTO places (slug, name, category_id, district_id, address, location, source, status)
                 VALUES (?, ?, ?, ?, ?, ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography, 'ADMIN', 'DRAFT') RETURNING id",
                [$this->geo->uniqueSlug($d->name), $d->name, $d->categoryId, $districtId, $d->address, $d->lng, $d->lat],
            )->id;

            // 8 baris place_facilities (UNKNOWN kecuali diisi), jam buka, harga, dan menu.
            DB::statement("INSERT INTO place_facilities (place_id, facility_id, status) SELECT ?, id, 'UNKNOWN' FROM facilities", [$id]);
            $this->info->syncFacilities($id, $d->facilities);
            $this->info->syncOpeningHours($id, $d->openingHours);

            $place = Place::findOrFail($id);
            $this->audit->log('place.created', $place, ['source' => 'ADMIN'], $admin);

            return $place;
        });
    }

    /**
     * Hapus permanen hanya untuk tempat yang belum punya review atau usulan terkait (relasi ON DELETE RESTRICT).
     * Selebihnya cukup ditutup (CLOSED) agar riwayatnya terjaga.
     */
    public function delete(Place $place, User $admin): void
    {
        DB::transaction(function () use ($place, $admin): void {
            $place = Place::lockForUpdate()->findOrFail($place->id);

            $reviews = DB::table('reviews')->where('place_id', $place->id)->count();
            $submissions = DB::table('place_submissions')->where('place_id', $place->id)->count();
            if ($reviews > 0 || $submissions > 0) {
                throw new DomainRuleException("Tempat ini punya {$reviews} review dan {$submissions} usulan terkait, jadi tidak dapat dihapus. Ubah statusnya menjadi CLOSED.");
            }

            $evidence = DB::table('place_ownerships')->where('place_id', $place->id)->whereNotNull('evidence_path')->pluck('evidence_path')->all();
            $photoPaths = PlacePhotoService::pathsOf($place->id);

            $this->audit->log('place.deleted', $place, ['name' => $place->name, 'slug' => $place->slug, 'status' => $place->status->value], $admin);

            // Titik OSM-nya (dan kembaran yang pernah digabung) tidak dimasukkan lagi oleh impor ulang.
            $refs = array_merge($place->osm_type ? ["{$place->osm_type}/{$place->osm_id}"] : [], $place->osm_aliases ?? []);
            foreach ($refs as $ref) {
                [$type, $id] = explode('/', $ref, 2);
                DB::table('osm_exclusions')->insertOrIgnore(['osm_type' => $type, 'osm_id' => (int) $id, 'reason' => 'DELETED', 'name' => mb_substr($place->name, 0, 255)]);
            }

            $place->delete();

            if ($evidence !== [] || $photoPaths !== []) {
                PurgeUserFilesJob::dispatch($photoPaths, $evidence)->afterCommit();
            }
        });
    }

    public function changeStatus(Place $place, PlaceStatus $to, User $admin): Place
    {
        return DB::transaction(function () use ($place, $to, $admin): Place {
            $place = Place::lockForUpdate()->findOrFail($place->id);
            $from = $place->status;

            if (! in_array($to->value, self::TRANSITIONS[$from->value] ?? [], true)) {
                throw new DomainRuleException("Perubahan status {$from->value} → {$to->value} tidak diizinkan.");
            }

            $place->forceFill(['status' => $to])->save();
            $this->audit->log('place.status_changed', $place, ['from' => $from->value, 'to' => $to->value], $admin);

            return $place;
        });
    }
}
