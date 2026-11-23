<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Exceptions\DomainRuleException;
use App\Models\User;
use App\Services\UserRoleService;
use Illuminate\Console\Command;

/** FC-12B · menetapkan ADMIN pertama dari server: php artisan user:role {email} {role} */
class SetUserRoleCommand extends Command
{
    protected $signature = 'user:role {email : Email akun Google pengguna} {role : USER, OWNER (Pemilik Tempat), atau ADMIN}';

    protected $description = 'Menetapkan peran pengguna (tanpa aktor; minimal satu ADMIN tetap terjaga)';

    public function handle(UserRoleService $roles): int
    {
        $role = UserRole::tryFrom(strtoupper($this->argument('role')));
        if ($role === null) {
            $this->error('Peran tidak dikenal. Pilih: USER, OWNER, ADMIN.');

            return self::INVALID;
        }

        $user = User::whereNull('anonymized_at')->where('email', $this->argument('email'))->first();
        if ($user === null) {
            $this->error('Pengguna tidak ditemukan. Pengguna harus sudah pernah login dengan Google.');

            return self::FAILURE;
        }

        try {
            $roles->changeRole($user, $role, null);
        } catch (DomainRuleException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("{$user->email} sekarang {$role->value}.");

        return self::SUCCESS;
    }
}
