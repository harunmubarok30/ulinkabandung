<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Exceptions\DomainRuleException;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** FC-12B · mengubah peran pengguna; minimal satu ADMIN harus tetap ada (invarian 33). */
class UserRoleService
{
    public function __construct(private AuditLogger $audit) {}

    /** @param User|null $by null = dijalankan dari server (php artisan user:role) */
    public function changeRole(User $target, UserRole $role, ?User $by = null): User
    {
        return DB::transaction(function () use ($target, $role, $by): User {
            // Kunci semua baris ADMIN lalu hitung ulang, agar dua perubahan serentak tidak menghabiskan ADMIN.
            $admins = User::where('role', UserRole::ADMIN->value)->lockForUpdate()->pluck('id');
            $target = User::lockForUpdate()->findOrFail($target->getKey());

            if ($target->isAnonymized()) {
                throw new DomainRuleException('Akun yang sudah dihapus tidak dapat diberi peran.');
            }
            if ($target->role === $role) {
                return $target;
            }
            if ($target->role === UserRole::ADMIN && $admins->count() <= 1) {
                throw new DomainRuleException('Tidak dapat mencabut ADMIN terakhir. Tunjuk Admin lain lebih dulu.');
            }

            $from = $target->role;
            $target->role = $role;
            $target->save();

            $this->audit->log('user.role_changed', $target, ['from' => $from->value, 'to' => $role->value], $by);

            return $target;
        });
    }
}
