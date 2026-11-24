<?php

namespace App\Services;

use App\Enums\CaseStatus;
use App\Enums\PlaceStatus;
use App\Enums\PostReportDecision;
use App\Enums\PostStatus;
use App\Enums\ReportReason;
use App\Exceptions\DomainRuleException;
use App\Jobs\PurgeUserFilesJob;
use App\Models\Category;
use App\Models\Place;
use App\Models\Post;
use App\Models\PostComment;
use App\Models\PostReport;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Kabar Wargi: membuat dan menghapus postingan, suka, komentar, laporan, serta keputusan Admin.
 * Setiap perubahan berjalan dalam transaksi; berkas foto dihapus setelah commit lewat PurgeUserFilesJob.
 */
class PostService
{
    public function __construct(private PhotoService $photos, private AuditLogger $audit) {}

    /**
     * Postingan langsung tayang. Bila menautkan tempat aktif, kategorinya mengikuti kategori tempat itu sehingga
     * filter kategori di linimasa selalu konsisten dengan data tempat.
     *
     * @param  list<string>  $photoTokens
     */
    public function create(User $user, string $body, ?string $categoryCode, ?string $placeSlug, array $photoTokens): Post
    {
        if (count($photoTokens) > Post::MAX_PHOTOS) {
            throw new DomainRuleException('Maksimal '.Post::MAX_PHOTOS.' foto per postingan.');
        }

        return DB::transaction(function () use ($user, $body, $categoryCode, $placeSlug, $photoTokens): Post {
            $place = $placeSlug === null ? null
                : Place::where('slug', $placeSlug)->where('status', PlaceStatus::ACTIVE->value)->first()
                    ?? throw new DomainRuleException('Tempat yang ditautkan tidak ditemukan atau sudah tidak aktif.');

            $categoryId = $place?->category_id
                ?? Category::where('code', (string) $categoryCode)->value('id')
                ?? throw new DomainRuleException('Pilih kategori postingan.');

            $post = Post::create([
                'public_id' => (string) Str::uuid7(),
                'user_id' => $user->id,
                'category_id' => $categoryId,
                'place_id' => $place?->id,
                'body' => trim($body),
                'status' => PostStatus::PUBLISHED,
            ]);

            $this->photos->attachToPost($post, $user, array_values(array_unique($photoTokens)));

            return $post;
        });
    }

    /** Penulis menghapus postingannya sendiri, atau Admin menghapus postingan siapa pun (tercatat di audit log). */
    public function delete(Post $post, User $actor): void
    {
        $paths = DB::transaction(function () use ($post, $actor): array {
            $post = Post::lockForUpdate()->findOrFail($post->id);
            $paths = $post->photos()->pluck('storage_path')->all();

            // post_photos, post_likes, post_comments, dan post_reports ikut terhapus (ON DELETE CASCADE).
            $post->delete();
            if (! $post->isOwnedBy($actor)) {
                $this->audit->log('post.deleted', $post, ['author_id' => $post->user_id, 'body' => Str::limit($post->body, 120)], $actor);
            }

            return $paths;
        });

        if ($paths !== []) {
            PurgeUserFilesJob::dispatch($paths, []);
        }
    }

    /**
     * Suka/batal suka. Mengembalikan status terbaru dan jumlah suka yang dihitung ulang dari tabel.
     *
     * @return array{liked: bool, likes: int}
     */
    public function toggleLike(Post $post, User $user): array
    {
        $this->ensurePublished($post);

        return DB::transaction(function () use ($post, $user): array {
            $deleted = DB::table('post_likes')->where('post_id', $post->id)->where('user_id', $user->id)->delete();
            if ($deleted === 0) {
                DB::table('post_likes')->insertOrIgnore(['post_id' => $post->id, 'user_id' => $user->id]);
            }

            return ['liked' => $deleted === 0, 'likes' => DB::table('post_likes')->where('post_id', $post->id)->count()];
        });
    }

    public function comment(Post $post, User $user, string $body): PostComment
    {
        $this->ensurePublished($post);

        return PostComment::create([
            'post_id' => $post->id,
            'user_id' => $user->id,
            'body' => trim($body),
            'status' => PostStatus::PUBLISHED,
        ]);
    }

    /** Komentar boleh dihapus penulisnya, penulis postingan, atau Admin (yang terakhir tercatat di audit log). */
    public function deleteComment(PostComment $comment, User $actor): void
    {
        DB::transaction(function () use ($comment, $actor): void {
            $comment->delete();
            if ($actor->id !== $comment->user_id && $actor->id !== $comment->post?->user_id) {
                $this->audit->log('post_comment.deleted', $comment, ['post_id' => $comment->post_id, 'author_id' => $comment->user_id], $actor);
            }
        });
    }

    /** Laporan atas postingan (comment = null) atau satu komentarnya. Satu pelapor hanya sekali per sasaran. */
    public function report(Post $post, ?PostComment $comment, User $reporter, ReportReason $reason, ?string $note): PostReport
    {
        if ($comment !== null && $comment->post_id !== $post->id) {
            throw new DomainRuleException('Komentar tidak ditemukan pada postingan ini.');
        }
        $target = $comment ?? $post;
        if ($target->user_id === $reporter->id) {
            throw new DomainRuleException('Anda tidak dapat melaporkan tulisan sendiri.');
        }
        if ($target->status !== PostStatus::PUBLISHED) {
            throw new DomainRuleException('Tulisan ini sudah disembunyikan.');
        }

        $duplicate = 'Anda sudah melaporkan tulisan ini. Terima kasih, laporan sedang ditinjau Admin.';
        $already = PostReport::where('post_id', $post->id)->where('reporter_id', $reporter->id)
            ->when($comment === null, fn ($q) => $q->whereNull('comment_id'), fn ($q) => $q->where('comment_id', $comment->id))
            ->exists();
        if ($already) {
            throw new DomainRuleException($duplicate);
        }

        try {
            // Savepoint: bila dua kiriman bersamaan lolos pemeriksaan di atas, indeks unik menolak salah satunya
            // tanpa membatalkan transaksi luar.
            return DB::transaction(fn () => PostReport::create([
                'post_id' => $post->id,
                'comment_id' => $comment?->id,
                'reporter_id' => $reporter->id,
                'reason' => $reason,
                'note' => $note !== null && trim($note) !== '' ? trim($note) : null,
                'status' => CaseStatus::OPEN,
            ]));
        } catch (UniqueConstraintViolationException) {
            throw new DomainRuleException($duplicate);
        }
    }

    /**
     * Pemilik Tempat terverifikasi melaporkan postingan yang menautkan tempatnya ke Admin. Postingan tetap tayang
     * sampai Admin menyetujui take down. Bila pemilik pernah melaporkannya sebagai pengguna biasa dan laporan itu masih
     * terbuka, laporan itu dinaikkan menjadi laporan pemilik (indeks unik hanya mengizinkan satu laporan per pelapor).
     */
    public function reportAsOwner(Post $post, User $owner, ReportReason $reason, string $note): PostReport
    {
        if ($post->place === null || ! $post->place->isManagedBy($owner)) {
            throw new DomainRuleException('Hanya pemilik terverifikasi tempat yang ditautkan postingan ini yang dapat melaporkannya ke Admin.');
        }
        if ($post->user_id === $owner->id) {
            throw new DomainRuleException('Anda tidak dapat melaporkan postingan sendiri.');
        }
        if ($post->status !== PostStatus::PUBLISHED) {
            throw new DomainRuleException('Postingan ini sudah diturunkan.');
        }

        return DB::transaction(function () use ($post, $owner, $reason, $note): PostReport {
            $existing = PostReport::where('post_id', $post->id)->whereNull('comment_id')->where('reporter_id', $owner->id)->lockForUpdate()->first();
            if ($existing?->status === CaseStatus::RESOLVED) {
                throw new DomainRuleException('Laporan Anda atas postingan ini sudah diputus Admin.');
            }
            if ($existing?->from_owner) {
                throw new DomainRuleException('Postingan ini sudah Anda laporkan dan sedang menunggu keputusan Admin.');
            }

            $values = ['reason' => $reason, 'note' => trim($note), 'from_owner' => true];
            $report = $existing
                ? tap($existing)->update($values)
                : PostReport::create($values + ['post_id' => $post->id, 'reporter_id' => $owner->id, 'status' => CaseStatus::OPEN]);
            $this->audit->log('post.owner_reported', $post, ['reason' => $reason->value, 'place_id' => $post->place_id], $owner);

            return $report;
        });
    }

    /**
     * Keputusan Admin. Semua laporan terbuka untuk sasaran yang sama (postingan atau komentar yang sama) ikut
     * diputus dengan keputusan yang sama, jadi Admin cukup memutus satu kali.
     */
    public function resolve(PostReport $report, PostReportDecision $decision, User $admin): int
    {
        return DB::transaction(function () use ($report, $decision, $admin): int {
            $report = PostReport::lockForUpdate()->findOrFail($report->id);
            if ($report->status !== CaseStatus::OPEN) {
                throw new DomainRuleException('Laporan ini sudah diputus.');
            }

            if ($decision === PostReportDecision::HIDDEN) {
                $report->comment_id !== null
                    ? $this->hideComment(PostComment::findOrFail($report->comment_id), $admin, false)
                    : $this->hidePost(Post::findOrFail($report->post_id), $admin, false);
            }

            $resolved = $this->closeReports($report->post_id, $report->comment_id, $decision, $admin);
            $this->audit->log('post_report.resolved', $report, [
                'decision' => $decision->value, 'post_id' => $report->post_id, 'comment_id' => $report->comment_id, 'reports' => $resolved,
            ], $admin);

            return $resolved;
        });
    }

    /** Admin menyembunyikan postingan langsung (tanpa menunggu laporan); laporan terbukanya ikut diputus. */
    public function hidePost(Post $post, User $admin, bool $standalone = true): void
    {
        DB::transaction(function () use ($post, $admin, $standalone): void {
            $updated = Post::whereKey($post->id)->where('status', PostStatus::PUBLISHED->value)
                ->update(['status' => PostStatus::HIDDEN->value, 'hidden_at' => now(), 'hidden_by' => $admin->id, 'updated_at' => now()]);
            if ($standalone) {
                if ($updated === 0) {
                    throw new DomainRuleException('Postingan ini sudah disembunyikan.');
                }
                $this->closeReports($post->id, null, PostReportDecision::HIDDEN, $admin);
                $this->audit->log('post.hidden', $post, ['author_id' => $post->user_id], $admin);
            }
        });
    }

    public function hideComment(PostComment $comment, User $admin, bool $standalone = true): void
    {
        DB::transaction(function () use ($comment, $admin, $standalone): void {
            $updated = PostComment::whereKey($comment->id)->where('status', PostStatus::PUBLISHED->value)
                ->update(['status' => PostStatus::HIDDEN->value, 'hidden_at' => now(), 'hidden_by' => $admin->id]);
            if ($standalone) {
                if ($updated === 0) {
                    throw new DomainRuleException('Komentar ini sudah disembunyikan.');
                }
                $this->closeReports($comment->post_id, $comment->id, PostReportDecision::HIDDEN, $admin);
                $this->audit->log('post_comment.hidden', $comment, ['post_id' => $comment->post_id], $admin);
            }
        });
    }

    /** Admin menayangkan kembali postingan atau komentar yang disembunyikan (mis. keputusan keliru). */
    public function restore(Post|PostComment $target, User $admin): void
    {
        DB::transaction(function () use ($target, $admin): void {
            $values = ['status' => PostStatus::PUBLISHED->value, 'hidden_at' => null, 'hidden_by' => null];
            $updated = $target::whereKey($target->id)->where('status', PostStatus::HIDDEN->value)
                ->update($target instanceof Post ? $values + ['updated_at' => now()] : $values);
            if ($updated === 0) {
                throw new DomainRuleException('Tulisan ini sudah tayang.');
            }
            $this->audit->log($target instanceof Post ? 'post.restored' : 'post_comment.restored', $target, [], $admin);
        });
    }

    private function closeReports(int $postId, ?int $commentId, PostReportDecision $decision, User $admin): int
    {
        return PostReport::where('post_id', $postId)
            ->when($commentId === null, fn ($q) => $q->whereNull('comment_id'), fn ($q) => $q->where('comment_id', $commentId))
            ->where('status', CaseStatus::OPEN->value)
            ->update(['status' => CaseStatus::RESOLVED->value, 'decision' => $decision->value, 'resolved_by' => $admin->id, 'resolved_at' => now()]);
    }

    private function ensurePublished(Post $post): void
    {
        if ($post->status !== PostStatus::PUBLISHED) {
            throw new DomainRuleException('Postingan ini sudah tidak tayang.');
        }
    }
}
