<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;

class UserPolicy
{
    /** FC-12B: aktor ADMIN, target bukan dirinya, dan target belum dihapus. */
    public function changeRole(User $actor, User $target): bool
    {
        return $actor->isAdmin() && ! $actor->is($target) && ! $target->isAnonymized();
    }

    /** FC-12B (perluasan): Admin menghapus (menganonimkan) akun orang lain; dirinya sendiri lewat halaman Akun. */
    public function anonymize(User $actor, User $target): bool
    {
        return $actor->isAdmin() && ! $actor->is($target) && ! $target->isAnonymized();
    }

    /** Admin mematikan MFA orang lain yang kehilangan ponsel dan kode cadangan. MFA dirinya sendiri lewat Keamanan akun. */
    public function resetTwoFactor(User $actor, User $target): bool
    {
        return $actor->isAdmin() && ! $actor->is($target) && ! $target->isAnonymized() && $target->hasTwoFactorEnabled();
    }

    /**
     * Admin membuat tautan atur ulang kata sandi bagi pengguna yang lupa (saat server tidak bisa mengirim email).
     * Target ADMIN ditolak agar satu Admin tidak bisa mengambil alih akun Admin lain.
     */
    public function createPasswordResetLink(User $actor, User $target): bool
    {
        return $actor->isAdmin() && ! $actor->is($target) && ! $target->isAnonymized() && ! $target->isAdmin();
    }

    /** FC-13: pemilik akun itu sendiri dan bukan ADMIN terakhir. */
    public function deleteAccount(User $actor, User $target): bool
    {
        if (! $actor->is($target) || $target->isAnonymized()) {
            return false;
        }

        return ! ($target->isAdmin() && User::where('role', UserRole::ADMIN->value)->count() <= 1);
    }
}
