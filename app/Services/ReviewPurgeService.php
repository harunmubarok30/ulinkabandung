<?php

namespace App\Services;

use App\Enums\ModerationDecision;
use App\Enums\ReviewStatus;
use App\Models\Review;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Review yang dihapus lewat keputusan TAKEDOWN langsung hilang dari publik, lalu tetap tercatat berstatus "Dihapus"
 * selama `moderation.deleted_notice_hours` (bawaan 3 jam) di menu pemilik. Setelah itu review dihapus permanen
 * beserta foto, versi, chip, suara "membantu", laporan, dan kasusnya (FK CASCADE), termasuk berkas fotonya.
 */
class ReviewPurgeService
{
    public function __construct(private PlaceAggregateService $aggregates, private AuditLogger $audit) {}

    /** Batas waktu: review yang dihapus sebelum titik ini sudah melewati masa informasi dan siap dihapus permanen. */
    public static function noticeCutoff(): CarbonInterface
    {
        return now()->subHours((int) config('ulinkabandung.moderation.deleted_notice_hours'));
    }

    /** @return int jumlah review yang dihapus permanen */
    public function purgeExpired(): int
    {
        $ids = Review::query()
            ->where('status', ReviewStatus::HIDDEN->value)
            ->whereHas('moderationCases', fn ($q) => $q->where('decision', ModerationDecision::TAKEDOWN->value))
            ->whereDoesntHave('moderationCases', fn ($q) => $q->where('decision', ModerationDecision::TAKEDOWN->value)->where('resolved_at', '>=', self::noticeCutoff()))
            ->pluck('id');

        $purged = 0;
        foreach ($ids as $id) {
            $files = DB::transaction(function () use ($id): ?array {
                $review = Review::lockForUpdate()->find($id);
                if ($review === null || $review->status !== ReviewStatus::HIDDEN) {
                    return null; // sudah dihapus proses lain atau dipulihkan
                }

                $paths = DB::table('review_photos')->where('review_id', $id)->pluck('storage_path')->all();
                foreach (DB::table('review_versions')->where('review_id', $id)->pluck('photo_paths') as $json) {
                    $paths = array_merge($paths, json_decode((string) $json, true) ?: []);
                }

                $this->audit->log('review.purged', $review, [
                    'place_id' => $review->place_id, 'user_id' => $review->user_id, 'rating' => $review->rating,
                ], null);
                $review->delete();
                $this->aggregates->refresh($review->place_id);

                return array_values(array_unique($paths));
            });

            if ($files === null) {
                continue;
            }
            $purged++;

            // Berkas dihapus setelah transaksi berhasil, supaya tidak hilang bila penghapusan baris dibatalkan.
            $disk = Storage::disk(config('ulinkabandung.photo_disk'));
            foreach ($files as $path) {
                $disk->delete([$path, $path.'.thumb.jpg']);
            }
        }

        return $purged;
    }
}
