<?php

namespace App\Services;

use App\Enums\SubmissionStatus;
use App\Enums\UserRole;
use App\Exceptions\DomainRuleException;
use App\Jobs\PurgeUserFilesJob;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** FC-13 · hapus akun = anonimisasi dalam satu transaksi (keputusan desain 32). */
class AccountService
{
    public function __construct(private AuditLogger $audit, private PlaceAggregateService $aggregates) {}

    public function anonymize(User $user, bool $deleteReviews = false, ?User $by = null): void
    {
        $files = DB::transaction(function () use ($user, $deleteReviews, $by): array {
            // Kunci seluruh ADMIN: ADMIN terakhir tidak boleh menghapus dirinya (FC-13 langkah 5).
            $admins = User::where('role', UserRole::ADMIN->value)->lockForUpdate()->pluck('id');
            $user = User::lockForUpdate()->findOrFail($user->getKey());

            if ($user->isAnonymized()) {
                throw new DomainRuleException('Akun ini sudah dihapus.');
            }
            if ($user->role === UserRole::ADMIN && $admins->count() <= 1) {
                throw new DomainRuleException('Anda ADMIN terakhir. Tunjuk Admin lain lebih dulu sebelum menghapus akun.');
            }

            // Path berkas dikumpulkan sebelum barisnya hilang; berkasnya dihapus setelah commit.
            $files = $this->collectFilePaths($user, $deleteReviews);

            DB::table('favorites')->where('user_id', $user->id)->delete();
            DB::table('collections')->where('user_id', $user->id)->delete();
            // Kabar Wargi: postingan (beserta foto, suka, komentar, dan laporannya lewat CASCADE), komentar, suka,
            // dan laporan pengguna ini selalu dihapus karena berisi cerita dan foto pribadi.
            DB::table('posts')->where('user_id', $user->id)->delete();
            DB::table('post_comments')->where('user_id', $user->id)->delete();
            DB::table('post_likes')->where('user_id', $user->id)->delete();
            DB::table('post_reports')->where('reporter_id', $user->id)->delete();
            DB::table('place_ownerships')->where('user_id', $user->id)->delete();
            DB::table('place_submissions')
                ->where('submitted_by', $user->id)
                ->where('status', SubmissionStatus::PENDING->value)
                ->delete();

            if ($deleteReviews) {
                $placeIds = DB::table('reviews')->where('user_id', $user->id)->pluck('place_id')->unique();
                // review_photos, review_versions, chip, suara, laporan, dan kasus ikut terhapus (ON DELETE CASCADE).
                DB::table('reviews')->where('user_id', $user->id)->delete();
                foreach ($placeIds as $placeId) {
                    $this->aggregates->refresh((int) $placeId);
                }
            }

            // Token atur ulang kata sandi milik email ini ikut dihapus (tabel tanpa FK, dicari lewat email).
            if ($user->email !== null) {
                DB::table('password_reset_tokens')->whereRaw('lower(email) = ?', [mb_strtolower($user->email)])->delete();
            }

            DB::table('users')->where('id', $user->id)->update([
                'google_sub' => null,
                'email' => null,
                'password' => null,
                'avatar_url' => null,
                'name' => 'Pengguna terhapus',
                'role' => UserRole::USER->value,
                'anonymized_at' => now(),
                'updated_at' => now(),
                'two_factor_secret' => null,
                'two_factor_confirmed_at' => null,
                'two_factor_last_step' => null,
            ]);
            DB::table('two_factor_recovery_codes')->where('user_id', $user->id)->delete();

            $this->audit->log('user.anonymized', $user, ['delete_reviews' => $deleteReviews], $by ?? $user);

            return $files;
        });

        // Setelah commit: berkas dihapus dengan percobaan ulang bila storage gagal (paling lambat 24 jam).
        PurgeUserFilesJob::dispatch($files['photos'], $files['evidence']);
    }

    /** @return array{photos: list<string>, evidence: list<string>} */
    public function collectFilePaths(User $user, bool $deleteReviews): array
    {
        $photos = DB::table('post_photos')->join('posts', 'posts.id', '=', 'post_photos.post_id')
            ->where('posts.user_id', $user->id)->pluck('post_photos.storage_path')->all();
        if ($deleteReviews) {
            $reviewIds = DB::table('reviews')->where('user_id', $user->id)->pluck('id');
            $photos = DB::table('review_photos')->whereIn('review_id', $reviewIds)->pluck('storage_path')->all();
            foreach (DB::table('review_versions')->whereIn('review_id', $reviewIds)->pluck('photo_paths') as $json) {
                $photos = array_merge($photos, json_decode((string) $json, true) ?: []);
            }
        }

        $evidence = DB::table('place_ownerships')->where('user_id', $user->id)->whereNotNull('evidence_path')->pluck('evidence_path')
            ->merge(
                DB::table('place_submissions')->where('submitted_by', $user->id)
                    ->where('status', SubmissionStatus::PENDING->value)->whereNotNull('evidence_path')->pluck('evidence_path'),
            )->unique()->values()->all();

        return ['photos' => array_values(array_unique($photos)), 'evidence' => $evidence];
    }
}
