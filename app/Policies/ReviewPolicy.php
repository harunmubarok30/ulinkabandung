<?php

namespace App\Policies;

use App\Enums\ReviewStatus;
use App\Models\Place;
use App\Models\Review;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class ReviewPolicy
{
    /** Alasan pemilik tempat tidak bisa menandai "Membantu"; juga ditampilkan di halaman tempat sebagai pengganti tombol. */
    public const OWNER_CANNOT_MARK_HELPFUL = 'Pemilik tempat tidak dapat menandai review tempatnya.';

    /** FC-4A: belum punya review di tempat itu dan bukan pemiliknya (keputusan desain 10). */
    public function create(User $user, Place $place): Response
    {
        if ($place->isManagedBy($user)) {
            return Response::deny('Pemilik terverifikasi tidak dapat menulis review untuk tempatnya sendiri.');
        }
        if ($place->reviews()->where('user_id', $user->id)->exists()) {
            return Response::deny('Anda sudah menulis review untuk tempat ini. Perbarui review Anda.');
        }

        return Response::allow();
    }

    /** Penulis review dan statusnya PUBLISHED; review yang sedang dimoderasi atau disembunyikan tidak dapat diubah. */
    public function update(User $user, Review $review): Response
    {
        if ($user->id !== $review->user_id) {
            return Response::deny('Anda hanya dapat memperbarui review Anda sendiri.');
        }
        if ($review->status !== ReviewStatus::PUBLISHED) {
            return Response::deny('Review Anda sedang ditinjau atau disembunyikan sehingga tidak dapat diperbarui.');
        }

        return Response::allow();
    }

    /** FC-7A: bukan review sendiri. */
    public function report(User $user, Review $review): Response
    {
        return $user->id === $review->user_id
            ? Response::deny('Anda tidak dapat melaporkan review Anda sendiri.')
            : Response::allow();
    }

    /** FC-3C: bukan review sendiri dan bukan pemilik terverifikasi tempat itu. */
    public function markHelpful(User $user, Review $review): Response
    {
        if ($user->id === $review->user_id) {
            return Response::deny('Anda tidak dapat menandai review sendiri.');
        }
        if ($review->place->isManagedBy($user)) {
            return Response::deny(self::OWNER_CANNOT_MARK_HELPFUL);
        }

        return Response::allow();
    }

    /** Pemilik Tempat melaporkan review di tempat yang ia kelola ke Admin (bukan review tulisannya sendiri). */
    public function reportToAdmin(User $user, Review $review): Response
    {
        if (! $user->isPlaceOwner() || ! $review->place?->isManagedBy($user)) {
            return Response::deny('Hanya pemilik tempat ini yang dapat melaporkan review ke Admin.');
        }

        return $review->user_id === $user->id
            ? Response::deny('Anda tidak dapat melaporkan review Anda sendiri.')
            : Response::allow();
    }

    /**
     * FC-7B: Admin memutus semua kasus; Pemilik Tempat hanya kasus atas review di tempat yang ia kelola.
     * Tidak ada yang memutus kasus atas review yang ditulisnya sendiri (V.3), kecuali Admin tunggal.
     */
    public function moderate(User $user, Review $review): Response
    {
        if (! $user->isAdmin() && ! ($user->isPlaceOwner() && $review->place?->isManagedBy($user))) {
            return Response::deny('Hanya Admin atau pemilik tempat ini yang dapat memutus kasus.');
        }

        return $user->id === $review->user_id && ! $user->isSoleReviewer()
            ? Response::deny('Anda tidak dapat memutus kasus atas review Anda sendiri.')
            : Response::allow();
    }
}
