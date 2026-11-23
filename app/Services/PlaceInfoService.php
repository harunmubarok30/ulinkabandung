<?php

namespace App\Services;

use App\Data\PlaceInfoData;
use App\Enums\OwnershipStatus;
use App\Enums\PlaceReportStatus;
use App\Enums\UserRole;
use App\Exceptions\DomainRuleException;
use App\Models\Place;
use App\Models\PlaceOwnership;
use App\Models\PlaceReport;
use App\Models\PlaceSubmission;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** FC-8 · satu editor informasi tempat untuk pemilik dan Admin (termasuk perbaikan laporan); plus klaim kepemilikan. */
class PlaceInfoService
{
    public function __construct(private GeoService $geo, private AuditLogger $audit) {}

    /** Mengajukan klaim PENDING dengan bukti di storage privat; klaim REJECTED boleh diajukan ulang (keputusan 31). */
    public function claim(Place $place, User $user, UploadedFile $evidence, ?PlaceSubmission $from = null): PlaceOwnership
    {
        $path = $evidence->storeAs(
            'evidence/'.$place->id,
            Str::uuid().'.'.strtolower($evidence->getClientOriginalExtension() ?: $evidence->extension()),
            config('ulinkabandung.evidence_disk'),
        );

        try {
            return DB::transaction(function () use ($place, $user, $path, $from): PlaceOwnership {
                $ownership = PlaceOwnership::create([
                    'place_id' => $place->id,
                    'user_id' => $user->id,
                    'submission_id' => $from?->id,
                    'status' => OwnershipStatus::PENDING,
                    'evidence_path' => $path,
                ]);
                $this->audit->log('ownership.claimed', $ownership, ['place_id' => $place->id], $user);

                return $ownership;
            });
        } catch (UniqueConstraintViolationException) {
            Storage::disk(config('ulinkabandung.evidence_disk'))->delete($path);
            throw new DomainRuleException('Klaim Anda untuk tempat ini sudah ada dan sedang ditinjau.');
        }
    }

    /** FC-10C · bukti sah → VERIFIED, tidak → REJECTED; reviewed_by dan reviewed_at selalu terisi. */
    public function verifyClaim(PlaceOwnership $ownership, User $by, bool $valid): PlaceOwnership
    {
        return DB::transaction(function () use ($ownership, $by, $valid): PlaceOwnership {
            $ownership = PlaceOwnership::lockForUpdate()->findOrFail($ownership->id);
            if ($ownership->status !== OwnershipStatus::PENDING) {
                throw new DomainRuleException('Klaim ini sudah diputus.');
            }

            $ownership->forceFill([
                'status' => $valid ? OwnershipStatus::VERIFIED : OwnershipStatus::REJECTED,
                'reviewed_by' => $by->id,
                'reviewed_at' => now(),
            ])->save();

            // Klaim sah menjadikan pengguna biasa Pemilik Tempat. Admin tetap Admin.
            $promoted = false;
            $claimant = User::lockForUpdate()->find($ownership->user_id);
            if ($valid && $claimant !== null && $claimant->role === UserRole::USER && $claimant->anonymized_at === null) {
                $claimant->forceFill(['role' => UserRole::OWNER])->save();
                $promoted = true;
            }
            $this->audit->log($valid ? 'ownership.verified' : 'ownership.rejected', $ownership, ['place_id' => $ownership->place_id, 'role_owner' => $promoted], $by);

            return $ownership;
        });
    }

    /**
     * Menyimpan semua perubahan dalam satu transaksi. Bila dibuka dari laporan info, laporan itu ikut RESOLVED.
     * Slug tidak pernah berubah walau nama diubah.
     */
    public function update(Place $place, PlaceInfoData $d, User $by, ?PlaceReport $report = null): Place
    {
        return DB::transaction(function () use ($place, $d, $by, $report): Place {
            $place = Place::lockForUpdate()->findOrFail($place->id);

            $districtId = $this->geo->districtIdAt($d->lat, $d->lng)
                ?? throw new DomainRuleException($this->geo->outsideMessage($d->lat, $d->lng));

            DB::update(
                'UPDATE places SET name = ?, category_id = ?, district_id = ?, address = ?,
                    location = ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography, updated_at = now() WHERE id = ?',
                [$d->name, $d->categoryId, $districtId, $d->address, $d->lng, $d->lat, $place->id],
            );

            $this->syncPrice($place->id, $d);
            $this->syncMenu($place->id, $d->menu);
            $this->syncOpeningHours($place->id, $d->openingHours);
            $this->syncFacilities($place->id, $d->facilities);

            if ($report !== null) {
                DB::table('place_reports')->where('id', $report->id)->where('status', PlaceReportStatus::OPEN->value)
                    ->update(['status' => PlaceReportStatus::RESOLVED->value, 'handled_by' => $by->id, 'handled_at' => now()]);
            }

            $this->audit->log('place.updated', $place, ['report_id' => $report?->id], $by);

            return $place->refresh();
        });
    }

    /** Stempel waktu harga hanya maju bila angkanya benar-benar berubah, agar label "Perlu diperbarui" tetap jujur. */
    private function syncPrice(int $placeId, PlaceInfoData $d): void
    {
        $current = DB::table('place_prices')->where('place_id', $placeId)->first();

        if ($d->minPrice === null) {
            if ($current) {
                DB::table('place_prices')->where('place_id', $placeId)->delete();
            }

            return;
        }

        if ($current === null) {
            DB::table('place_prices')->insert(['place_id' => $placeId, 'min_price' => $d->minPrice, 'max_price' => $d->maxPrice, 'updated_at' => now()]);
        } elseif ((int) $current->min_price !== $d->minPrice || (int) $current->max_price !== $d->maxPrice) {
            DB::table('place_prices')->where('place_id', $placeId)->update(['min_price' => $d->minPrice, 'max_price' => $d->maxPrice, 'updated_at' => now()]);
        }
    }

    /** @param list<array{name: string, price: int, is_signature: bool}> $menu */
    private function syncMenu(int $placeId, array $menu): void
    {
        $names = array_column($menu, 'name');
        DB::table('menu_items')->where('place_id', $placeId)->whereNotIn('name', $names ?: [''])->delete();

        foreach ($menu as $item) {
            $existing = DB::table('menu_items')->where('place_id', $placeId)->where('name', $item['name'])->first();
            if ($existing === null) {
                DB::table('menu_items')->insert(['place_id' => $placeId, 'name' => $item['name'], 'price' => $item['price'], 'is_signature' => $item['is_signature']]);
            } elseif ((int) $existing->price !== $item['price'] || (bool) $existing->is_signature !== $item['is_signature']) {
                DB::table('menu_items')->where('id', $existing->id)->update(['price' => $item['price'], 'is_signature' => $item['is_signature'], 'updated_at' => now()]);
            }
        }
    }

    /** @param list<array{weekday: int, opens_at: string, closes_at: string}> $hours */
    public function syncOpeningHours(int $placeId, array $hours): void
    {
        DB::table('opening_hours')->where('place_id', $placeId)->delete();
        foreach ($hours as $h) {
            DB::table('opening_hours')->insertOrIgnore(['place_id' => $placeId, 'weekday' => $h['weekday'], 'opens_at' => $h['opens_at'], 'closes_at' => $h['closes_at']]);
        }
    }

    /** @param array<string, string> $facilities kode → status */
    public function syncFacilities(int $placeId, array $facilities): void
    {
        $ids = DB::table('facilities')->whereIn('code', array_keys($facilities))->pluck('id', 'code');
        foreach ($facilities as $code => $status) {
            if (! isset($ids[$code])) {
                continue;
            }
            DB::statement(
                'INSERT INTO place_facilities (place_id, facility_id, status, updated_at) VALUES (?, ?, ?, now())
                 ON CONFLICT (place_id, facility_id) DO UPDATE SET status = EXCLUDED.status, updated_at = now()
                 WHERE place_facilities.status <> EXCLUDED.status',
                [$placeId, $ids[$code], $status],
            );
        }
    }
}
