<?php

namespace App\Policies;

use App\Models\PostComment;
use App\Models\User;

class PostCommentPolicy
{
    /** Penulis komentar, penulis postingan (merapikan kolom komentarnya), atau Admin. */
    public function delete(User $user, PostComment $comment): bool
    {
        return $user->id === $comment->user_id || $user->id === $comment->post?->user_id || $user->isAdmin();
    }
}
