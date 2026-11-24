<?php

namespace App\Policies;

use App\Models\Post;
use App\Models\User;

/** Kabar Wargi: siapa pun boleh membaca yang tayang; penulis dan Admin melihat yang disembunyikan. */
class PostPolicy
{
    public function view(?User $user, Post $post): bool
    {
        return $post->isPublished() || $post->isOwnedBy($user) || (bool) $user?->isAdmin();
    }

    /** Akun yang dihapus (anonim) tidak dapat memposting; middleware not.anonymized juga menjaganya. */
    public function create(User $user): bool
    {
        return ! $user->isAnonymized();
    }

    public function delete(User $user, Post $post): bool
    {
        return $post->isOwnedBy($user) || $user->isAdmin();
    }

    public function moderate(User $user): bool
    {
        return $user->isAdmin();
    }
}
