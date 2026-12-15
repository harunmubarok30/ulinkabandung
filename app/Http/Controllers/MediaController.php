<?php

namespace App\Http\Controllers;

use App\Enums\ReviewStatus;
use App\Models\Post;
use App\Models\Review;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Menyajikan foto dari disk foto tanpa perlu symlink storage:link. Hanya folder photos/ yang dapat diakses;
 * berkas bukti kepemilikan berada di disk privat dan tidak pernah lewat sini.
 *
 * Setiap foto diperiksa haknya, sehingga foto yang diturunkan atau disembunyikan tidak bisa dibuka lewat alamat
 * yang tersimpan:
 * - photos/places/{tempat}/…   foto resmi tempat: publik.
 * - photos/posts/{postingan}/… publik selama postingan tayang; sesudah diturunkan hanya penulis, Admin,
 *                              dan Pemilik tempat yang dibahas.
 * - photos/reviews/{review}/…  publik bila foto aktif dari review yang tayang; selain itu (disembunyikan,
 *                              dimoderasi, versi lama) hanya penulis, Admin, dan Pemilik tempat itu.
 * - photos/staging/{akun}/…    foto sementara saat mengunggah: hanya pengunggahnya.
 * Yang tidak berhak mendapat 404 agar keberadaan berkas tidak terungkap.
 */
class MediaController extends Controller
{
    private const PUBLIC_IMMUTABLE = 'public, max-age=31536000, immutable';

    /** Konten yang bisa diturunkan moderasi: cache pendek agar take down cepat berlaku. */
    private const PUBLIC_MODERATED = 'public, max-age=3600';

    private const PRIVATE = 'private, no-store';

    public function show(Request $request, string $path): Response
    {
        abort_unless(preg_match('#^photos/[A-Za-z0-9/_.-]+$#', $path) === 1 && ! str_contains($path, '..'), 404);

        $cacheControl = $this->cacheControlFor($request->user(), $path);
        abort_if($cacheControl === null, 404);

        $disk = Storage::disk(config('ulinkabandung.photo_disk'));
        abort_unless($disk->exists($path), 404);

        return $disk->response($path, null, [
            'Cache-Control' => $cacheControl,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Header Cache-Control bila pengunjung boleh melihat foto ini, atau null bila tidak. */
    private function cacheControlFor(?User $user, string $path): ?string
    {
        [, $kind, $ownerId] = array_pad(explode('/', $path, 4), 3, '');
        if (! ctype_digit($ownerId)) {
            return null;
        }

        return match ($kind) {
            'places' => self::PUBLIC_IMMUTABLE,
            'staging' => $user !== null && $user->id === (int) $ownerId ? self::PRIVATE : null,
            'posts' => $this->postPhoto($user, (int) $ownerId),
            'reviews' => $this->reviewPhoto($user, (int) $ownerId, $path),
            default => null,
        };
    }

    private function postPhoto(?User $user, int $postId): ?string
    {
        $post = Post::with('place')->find($postId);
        if ($post === null) {
            return null;
        }
        if ($post->isPublished()) {
            return self::PUBLIC_MODERATED;
        }

        $mayView = $user !== null && ($post->isOwnedBy($user) || $user->isAdmin() || (bool) $post->place?->isManagedBy($user));

        return $mayView ? self::PRIVATE : null;
    }

    private function reviewPhoto(?User $user, int $reviewId, string $path): ?string
    {
        $review = Review::with(['photos', 'place'])->find($reviewId);
        if ($review === null) {
            return null;
        }

        $original = str_ends_with($path, '.thumb.jpg') ? substr($path, 0, -strlen('.thumb.jpg')) : $path;
        $isCurrentPhoto = $review->photos->contains('storage_path', $original);
        if ($isCurrentPhoto && $review->status === ReviewStatus::PUBLISHED) {
            return self::PUBLIC_MODERATED;
        }

        $mayView = $user !== null && ($review->user_id === $user->id || Gate::forUser($user)->allows('moderate', $review));

        return $mayView ? self::PRIVATE : null;
    }
}
