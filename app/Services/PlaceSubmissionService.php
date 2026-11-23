<?php

namespace App\Services;

use App\Data\PlaceSubmissionData;
use App\Data\ReviewData;
use App\Enums\OwnershipStatus;
use App\Enums\SubmissionStatus;
use App\Exceptions\DomainRuleException;
use App\Models\Place;
use App\Models\PlaceOwnership;
use App\Models\PlaceSubmission;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * FC-9 · FC-10B · usulan tempat baru. Tabel places tidak berubah sama sekali saat mengusulkan;
 * tempat baru hanya dibuat oleh approve() setelah ditinjau Moderator/Admin.
 * Review pengusul (opsional) ikut tersimpan di usulan dan baru tayang saat usulan disetujui.
 */
class PlaceSubmissionService
{
    public function __construct(private GeoService $geo, private AuditLogger $audit, private ReviewService $reviews) {}

    /** @return list<array<string, mixed>> */
    public function findDuplicates(string $name, float $lat, float $lng): array
    {
        return $this->geo->findDuplicates($name, $lat, $lng);
    }

    /** FC-9C · idempoten lewat submission_key; batas 5 usulan PENDING diperiksa ulang di dalam transaksi. */
    public function submit(User $user, PlaceSubmissionData $d): PlaceSubmission
    {
        $evidencePath = $d->evidence?->storeAs(
            'evidence/submissions',
            Str::uuid().'.'.strtolower($d->evidence->getClientOriginalExtension() ?: $d->evidence->extension()),
            config('ulinkabandung.evidence_disk'),
        );

        try {
            return DB::transaction(function () use ($user, $d, $evidencePath): PlaceSubmission {
                // Kunci baris pengguna agar dua tab tidak dapat melampaui batas bersamaan.
                User::lockForUpdate()->findOrFail($user->id);

                $existing = PlaceSubmission::where('submission_key', $d->submissionKey)->first();
                if ($existing !== null) {
                    if ($existing->submitted_by !== $user->id) {
                        throw new DomainRuleException('Kunci pengiriman sudah dipakai. Muat ulang halaman lalu coba lagi.');
                    }
                    $this->discardFile($evidencePath);

                    return $existing; // pengiriman ulang karena gangguan jaringan: tidak membuat usulan ganda
                }

                $pending = PlaceSubmission::where('submitted_by', $user->id)->where('status', SubmissionStatus::PENDING->value)->count();
                if ($pending >= config('ulinkabandung.max_pending_submissions')) {
                    throw new DomainRuleException('Tunggu usulan sebelumnya ditinjau. Batas usulan yang menunggu adalah '.config('ulinkabandung.max_pending_submissions').' per akun.');
                }

                $districtId = $this->geo->districtIdAt($d->lat, $d->lng)
                    ?? throw new DomainRuleException($this->geo->outsideMessage($d->lat, $d->lng));

                $candidates = $this->geo->findDuplicates($d->name, $d->lat, $d->lng);
                foreach ($candidates as $candidate) {
                    if ($candidate['blocking']) {
                        throw new DomainRuleException($this->geo->duplicateMessage($candidate));
                    }
                }
                $duplicate = $candidates !== [];

                $id = DB::selectOne(
                    "INSERT INTO place_submissions
                        (submitted_by, name, category_id, district_id, location, address, opening_hours, facility_codes,
                         is_owner, evidence_path, possible_duplicate, status, submission_key,
                         review_rating, review_body, review_suitability, review_wifi_speed, review_price_from)
                     VALUES (?, ?, ?, ?, ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography, ?, ?::jsonb, ?::jsonb, ?, ?, ?, 'PENDING', ?, ?, ?, ?::jsonb, ?, ?)
                     ON CONFLICT (submission_key) DO NOTHING RETURNING id",
                    [
                        $user->id, $d->name, $d->categoryId, $districtId, $d->lng, $d->lat, $d->address,
                        json_encode($d->openingHours), json_encode($d->facilityCodes),
                        $d->isOwner, $evidencePath, $duplicate, $d->submissionKey,
                        $d->reviewRating, $d->reviewBody, json_encode($d->reviewSuitability),
                        $d->reviewWifiSpeed?->value, $d->reviewPriceFrom,
                    ],
                )?->id;

                $submission = PlaceSubmission::findOrFail($id);
                $this->audit->log('submission.created', $submission, ['possible_duplicate' => $duplicate, 'with_review' => $d->reviewRating !== null], $user);

                return $submission;
            });
        } catch (\Throwable $e) {
            $this->discardFile($evidencePath);
            throw $e;
        }
    }

    /**
     * FC-10B · menyetujui: Place baru (KOMUNITAS, ACTIVE), 8 place_facilities, jam buka, dan klaim PENDING bila
     * pengusul mengaku pemilik — semuanya dalam satu transaksi.
     */
    public function approve(PlaceSubmission $submission, User $moderator): Place
    {
        return DB::transaction(function () use ($submission, $moderator): Place {
            $submission = $this->lockPending($submission);

            // Tempat yang sama bisa sudah tayang sejak usulan dikirim (mis. ditambahkan Admin): jangan buat kembarannya.
            $pin = DB::selectOne('SELECT ST_Y(location::geometry) AS lat, ST_X(location::geometry) AS lng FROM place_submissions WHERE id = ?', [$submission->id]);
            foreach ($this->geo->findDuplicates($submission->name, (float) $pin->lat, (float) $pin->lng, $submission->id) as $candidate) {
                if ($candidate['blocking'] && $candidate['type'] === 'place') {
                    throw new DomainRuleException("\"{$candidate['name']}\" sudah terdaftar di lokasi ini. Tolak usulan ini sebagai duplikat dari tempat tersebut.");
                }
            }

            $placeId = DB::selectOne(
                "INSERT INTO places (slug, name, category_id, district_id, address, location, source, status)
                 SELECT ?, name, category_id, district_id, address, location, 'KOMUNITAS', 'ACTIVE'
                 FROM place_submissions WHERE id = ? RETURNING id",
                [$this->geo->uniqueSlug($submission->name), $submission->id],
            )->id;

            DB::statement("INSERT INTO place_facilities (place_id, facility_id, status) SELECT ?, id, 'UNKNOWN' FROM facilities", [$placeId]);
            if (! empty($submission->facility_codes)) {
                DB::table('place_facilities')->where('place_id', $placeId)
                    ->whereIn('facility_id', DB::table('facilities')->whereIn('code', $submission->facility_codes)->select('id'))
                    ->update(['status' => 'AVAILABLE']);
            }
            foreach ($submission->opening_hours ?? [] as $h) {
                DB::table('opening_hours')->insertOrIgnore(['place_id' => $placeId, 'weekday' => $h['weekday'], 'opens_at' => $h['opens_at'], 'closes_at' => $h['closes_at']]);
            }

            if ($submission->is_owner) {
                PlaceOwnership::create([
                    'place_id' => $placeId,
                    'user_id' => $submission->submitted_by,
                    'submission_id' => $submission->id,
                    'status' => OwnershipStatus::PENDING,
                    'evidence_path' => $submission->evidence_path,
                ]);
            }

            $place = Place::findOrFail($placeId);
            $reviewPublished = $this->publishSubmitterReview($submission, $place);

            $submission->forceFill([
                'status' => SubmissionStatus::APPROVED,
                'place_id' => $placeId,
                'reviewed_by' => $moderator->id,
                'reviewed_at' => now(),
            ])->save();

            $this->audit->log('submission.approved', $submission, ['place_id' => $placeId, 'review_published' => $reviewPublished], $moderator);

            return $place;
        });
    }

    /** Review pengusul tayang bersama tempat barunya; dilewati bila tidak ada review atau akun pengusul sudah dihapus. */
    private function publishSubmitterReview(PlaceSubmission $submission, Place $place): bool
    {
        $submitter = User::find($submission->submitted_by);
        if ($submission->review_rating === null || $submitter === null || $submitter->anonymized_at !== null) {
            return false;
        }

        $this->reviews->submit($submitter, $place, new ReviewData(
            rating: (int) $submission->review_rating,
            body: $submission->review_body,
            suitability: array_values($submission->review_suitability ?? []),
            wifiSpeed: $submission->review_wifi_speed,
            priceFrom: $submission->review_price_from,
            photoTokens: [],
            keepPhotoIds: [],
            submissionKey: (string) $submission->submission_key,
        ));

        return true;
    }

    /** Menolak: catatan wajib; bila duplikat, place_id diisi tempat aslinya agar pengusul dapat diarahkan ke sana. */
    public function reject(PlaceSubmission $submission, User $moderator, string $note, ?int $duplicateOfPlaceId = null): PlaceSubmission
    {
        return DB::transaction(function () use ($submission, $moderator, $note, $duplicateOfPlaceId): PlaceSubmission {
            $submission = $this->lockPending($submission);

            $submission->forceFill([
                'status' => SubmissionStatus::REJECTED,
                'review_note' => $note,
                'place_id' => $duplicateOfPlaceId,
                'reviewed_by' => $moderator->id,
                'reviewed_at' => now(),
            ])->save();

            $this->audit->log('submission.rejected', $submission, ['duplicate_of' => $duplicateOfPlaceId], $moderator);

            return $submission;
        });
    }

    /** Baris usulan dikunci FOR UPDATE agar tidak diputus dua kali. */
    private function lockPending(PlaceSubmission $submission): PlaceSubmission
    {
        $submission = PlaceSubmission::lockForUpdate()->findOrFail($submission->id);
        if ($submission->status !== SubmissionStatus::PENDING) {
            throw new DomainRuleException('Usulan ini sudah diputus.');
        }

        return $submission;
    }

    private function discardFile(?string $path): void
    {
        if ($path !== null) {
            Storage::disk(config('ulinkabandung.evidence_disk'))->delete($path);
        }
    }
}
