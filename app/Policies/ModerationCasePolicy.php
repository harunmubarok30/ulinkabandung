<?php

namespace App\Policies;

use App\Models\ModerationCase;
use App\Models\User;

/**
 * Daftar kasus terbuka untuk Admin (semua) dan Pemilik Tempat (tempatnya sendiri); keputusan atas review dicek
 * ReviewPolicy::moderate. Kasus yang dilaporkan Pemilik Tempat ke Admin hanya diputus Admin.
 */
class ModerationCasePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin() || $user->isPlaceOwner();
    }

    public function resolve(User $user, ModerationCase $case): bool
    {
        return $user->isAdmin() || ($user->isPlaceOwner() && ! $case->isOwnerReport());
    }
}
