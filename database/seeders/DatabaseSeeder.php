<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Mengisi data master. Pengguna tidak di-seed: akun dibuat otomatis saat login Google pertama,
     * dan ADMIN pertama ditetapkan dengan `php artisan user:role {email} ADMIN`.
     */
    public function run(): void
    {
        $this->call(MasterDataSeeder::class);
        $this->call(SurroundingDistrictSeeder::class);
    }
}
