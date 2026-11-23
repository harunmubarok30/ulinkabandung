<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Verifikasi email dari server, untuk pengembangan lokal selama SMTP belum diatur: php artisan user:verify {email} */
#[Signature('user:verify {email : Email akun yang akan ditandai terverifikasi}')]
#[Description('Menandai email akun sebagai terverifikasi tanpa membuka tautan di email')]
class VerifyUserEmailCommand extends Command
{
    public function handle(): int
    {
        $user = User::whereNull('anonymized_at')
            ->whereRaw('lower(email) = ?', [mb_strtolower((string) $this->argument('email'))])
            ->first();

        if ($user === null) {
            $this->error('Akun dengan email itu tidak ditemukan.');

            return self::FAILURE;
        }

        if ($user->hasVerifiedEmail()) {
            $this->info("{$user->email} sudah terverifikasi.");

            return self::SUCCESS;
        }

        $user->markEmailAsVerified();
        $this->info("{$user->email} ditandai terverifikasi. Akun ini sekarang bisa masuk.");

        return self::SUCCESS;
    }
}
