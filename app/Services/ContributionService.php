<?php

namespace App\Services;

use App\Enums\ReviewStatus;
use App\Enums\SubmissionStatus;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Poin, level, dan lencana kontribusi pengguna. Semuanya dihitung dari data yang sudah ada (usulan DISETUJUI dan
 * review PUBLISHED), jadi tidak ada angka terpisah yang bisa tidak sinkron dengan data aslinya.
 */
class ContributionService
{
    /**
     * @return array{points: int, approved: int, reviews: int, pending: int, level: array{number: int, name: string}, next: array{name: string, at: int, left: int}|null, progress: int, badges: list<array{code: string, name: string}>, nextBadge: array{name: string, left: int, unit: string}|null}
     */
    public function summary(User $user): array
    {
        $counts = DB::selectOne(
            'SELECT (SELECT count(*) FROM place_submissions WHERE submitted_by = ? AND status = ?) AS approved,
                    (SELECT count(*) FROM place_submissions WHERE submitted_by = ? AND status = ?) AS pending,
                    (SELECT count(*) FROM reviews WHERE user_id = ? AND status = ?) AS reviews',
            [$user->id, SubmissionStatus::APPROVED->value, $user->id, SubmissionStatus::PENDING->value, $user->id, ReviewStatus::PUBLISHED->value],
        );
        $approved = (int) $counts->approved;
        $reviews = (int) $counts->reviews;

        $points = $approved * (int) config('ulinkabandung.contribution.points.submission_approved')
            + $reviews * (int) config('ulinkabandung.contribution.points.review_published');

        $levels = config('ulinkabandung.contribution.levels');
        $index = 0;
        foreach ($levels as $i => [$min]) {
            if ($points >= $min) {
                $index = $i;
            }
        }
        $next = $levels[$index + 1] ?? null;
        $floor = $levels[$index][0];

        $badges = [];
        $nextBadge = null;
        foreach (config('ulinkabandung.contribution.badges') as $code => [$name, $key, $min]) {
            $have = $key === 'approved' ? $approved : $reviews;
            if ($have >= $min) {
                $badges[] = ['code' => $code, 'name' => $name];
            } elseif ($nextBadge === null || ($min - $have) < $nextBadge['left']) {
                $nextBadge = ['name' => $name, 'left' => $min - $have, 'unit' => $key === 'approved' ? 'usulan disetujui' : 'review'];
            }
        }

        return [
            'points' => $points,
            'approved' => $approved,
            'reviews' => $reviews,
            'pending' => (int) $counts->pending,
            'level' => ['number' => $index + 1, 'name' => $levels[$index][1]],
            'next' => $next ? ['name' => $next[1], 'at' => $next[0], 'left' => $next[0] - $points] : null,
            'progress' => $next ? (int) min(100, round(($points - $floor) / max(1, $next[0] - $floor) * 100)) : 100,
            'badges' => $badges,
            'nextBadge' => $nextBadge,
        ];
    }
}
