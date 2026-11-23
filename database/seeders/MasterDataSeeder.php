<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Data master (migrasi 2): 4 kategori, 8 fasilitas, 30 kecamatan Kota Bandung beserta batas wilayahnya.
 * Sumber: sql/02_seed_master.sql (dibangkitkan dari proyek dokumen; batas wilayah dari OpenStreetMap, ODbL).
 * Aman dijalankan ulang: setiap INSERT memakai ON CONFLICT DO NOTHING.
 */
class MasterDataSeeder extends Seeder
{
    public function run(): void
    {
        DB::unprepared(file_get_contents(__DIR__.'/sql/02_seed_master.sql'));
    }
}
