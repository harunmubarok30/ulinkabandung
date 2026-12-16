<?php

namespace App\Services;

use App\Data\ReviewData;
use App\Enums\ReviewStatus;
use App\Exceptions\DomainRuleException;
use App\Models\Place;
use App\Models\Review;
use App\Models\ReviewPhoto;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * FC-4C · submit/revise berjalan dalam SATU transaksi: semuanya berhasil atau tidak ada yang berubah.
 * markHelpful menyisipkan suara secara idempoten (FC-3C).
 */
class ReviewService
{
    public function __construct(
        private PhotoService $photos,
        private PlaceAggregateService $aggregates,
        private AuditLogger $audit,
    ) {}

    public function submit(User $user, Place $place, ReviewData $data): Review
    {
        try {
            return DB::transaction(function () use ($user, $place, $data): Review {
                $row = DB::selectOne(
                    "INSERT INTO reviews (public_id, user_id, place_id, rating, body, wifi_speed, price_from, has_socket, status, version_no, submission_key, published_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'PUBLISHED', 1, ?, now())
                     ON CONFLICT (submission_key) DO NOTHING RETURNING id",
                    [(string) Str::uuid(), $user->id, $place->id, $data->rating, $data->body, $data->wifiSpeed?->value, $data->priceFrom, $data->hasSocket, $data->submissionKey],
                );

                if ($row === null) {
                    // Pengiriman ulang dengan kunci yang sama (klik ganda, jaringan putus): kembalikan yang sudah ada.
                    $existing = Review::where('submission_key', $data->submissionKey)->where('user_id', $user->id)->first();
                    if ($existing === null) {
                        throw new DomainRuleException('Kunci pengiriman sudah dipakai. Muat ulang halaman lalu coba lagi.');
                    }

                    return $existing;
                }

                $review = Review::findOrFail($row->id);
                $this->checkPhotoCount(count($data->photoTokens));
                $this->photos->attach($review, $user, $data->photoTokens);
                $this->syncSuitability($review, $data->suitability);
                $this->aggregates->refresh($place->id);
                $this->audit->log('review.created', $review, ['place_id' => $place->id, 'rating' => $data->rating, 'wifi_speed' => $data->wifiSpeed?->value, 'price_from' => $data->priceFrom, 'has_socket' => $data->hasSocket], $user);

                return $review;
            });
        } catch (UniqueConstraintViolationException) {
            // Satu pengguna maksimal satu review per tempat (UNIQUE user_id, place_id), juga pada permintaan paralel.
            throw new DomainRuleException('Anda sudah menulis review untuk tempat ini. Perbarui review Anda.');
        }
    }

    /** A3 · memperbarui review: versi lama diarsipkan ke review_versions dan version_no bertambah 1. */
    public function revise(Review $review, User $user, ReviewData $data): Review
    {
        return DB::transaction(function () use ($review, $user, $data): Review {
            $review = Review::lockForUpdate()->with('photos')->findOrFail($review->id);
            if ($review->status !== ReviewStatus::PUBLISHED) {
                throw new DomainRuleException('Review ini sedang ditinjau atau disembunyikan sehingga tidak dapat diperbarui.');
            }

            DB::table('review_versions')->insert([
                'review_id' => $review->id,
                'version_no' => $review->version_no,
                'rating' => $review->rating,
                'body' => $review->body,
                'wifi_speed' => $review->wifi_speed?->value,
                'price_from' => $review->price_from,
                'has_socket' => $review->has_socket,
                'photo_paths' => json_encode($review->photos->pluck('storage_path')->all()),
                'archived_at' => now(),
            ]);

            // Foto yang dipertahankan dinomori ulang; berkas foto yang dilepas tetap ada karena dirujuk arsip versi.
            $kept = $review->photos->whereIn('id', $data->keepPhotoIds)->values();
            $this->checkPhotoCount($kept->count() + count($data->photoTokens));
            DB::table('review_photos')->where('review_id', $review->id)->delete();
            foreach ($kept as $i => $photo) {
                ReviewPhoto::create([
                    'review_id' => $review->id,
                    'position' => $i + 1,
                    'storage_path' => $photo->storage_path,
                    'mime_type' => $photo->mime_type,
                    'size_bytes' => $photo->size_bytes,
                ]);
            }
            $this->photos->attach($review, $user, $data->photoTokens, $kept->count() + 1);

            $review->rating = $data->rating;
            $review->body = $data->body;
            $review->wifi_speed = $data->wifiSpeed;
            $review->price_from = $data->priceFrom;
            $review->has_socket = $data->hasSocket;
            $review->version_no = $review->version_no + 1;
            $review->save();

            $this->syncSuitability($review, $data->suitability);
            $this->aggregates->refresh($review->place_id);
            $this->audit->log('review.updated', $review, ['version_no' => $review->version_no], $user);

            return $review;
        });
    }

    /**
     * Suara "Membantu" idempoten: INSERT … ON CONFLICT DO NOTHING; helpful_count naik 1 hanya bila baris benar-benar baru.
     *
     * @return int helpful_count terbaru
     */
    public function markHelpful(Review $review, User $user): int
    {
        return DB::transaction(function () use ($review, $user): int {
            $inserted = DB::table('helpful_votes')->insertOrIgnore(['review_id' => $review->id, 'user_id' => $user->id]);
            if ($inserted > 0) {
                DB::table('reviews')->where('id', $review->id)->increment('helpful_count');
            }

            return (int) DB::table('reviews')->where('id', $review->id)->value('helpful_count');
        });
    }

    /** @param list<string> $tags */
    private function syncSuitability(Review $review, array $tags): void
    {
        DB::table('review_suitabilities')->where('review_id', $review->id)->delete();
        foreach (array_unique($tags) as $tag) {
            DB::table('review_suitabilities')->insert(['review_id' => $review->id, 'tag' => $tag]);
        }
    }

    private function checkPhotoCount(int $total): void
    {
        if ($total > PhotoService::MAX_PER_REVIEW) {
            throw new DomainRuleException('Maksimal '.PhotoService::MAX_PER_REVIEW.' foto per review.');
        }
    }
}
