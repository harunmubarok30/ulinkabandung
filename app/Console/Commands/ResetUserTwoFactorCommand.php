<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\TwoFactorService;
use Illuminate\Console\Command;

/** Jalan darurat dari server bila Admin satu-satunya kehilangan ponsel dan kode cadangan: php artisan user:mfa-reset {email} */
class ResetUserTwoFactorCommand extends Command
{
    protected $signature = 'user:mfa-reset {email : Email akun yang MFA-nya dimatikan}';

    protected $description = 'Mematikan verifikasi dua langkah (MFA) sebuah akun; tercatat di audit log';

    public function handle(TwoFactorService $twoFactor): int
    {
        $user = User::whereNull('anonymized_at')->whereRaw('lower(email) = ?', [mb_strtolower($this->argument('email'))])->first();
        if ($user === null) {
            $this->error('Pengguna tidak ditemukan.');

            return self::FAILURE;
        }

        if (! $user->hasTwoFactorEnabled()) {
            $this->info("MFA {$user->email} memang belum aktif.");

            return self::SUCCESS;
        }

        $twoFactor->disable($user, null);
        $this->info("MFA {$user->email} dimatikan. Minta pemilik akun memasangnya lagi setelah masuk.");

        return self::SUCCESS;
    }
}
