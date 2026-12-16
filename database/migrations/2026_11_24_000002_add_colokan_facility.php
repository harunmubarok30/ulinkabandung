<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Fasilitas "Colokan / stopkontak" untuk pengunjung yang ingin bekerja atau mengisi daya. Setiap tempat mendapat satu
 * baris place_facilities berstatus UNKNOWN (aturan: tiap tempat punya satu baris per fasilitas) sampai diisi oleh
 * pengusul, pemilik terverifikasi, atau Admin. Aman dijalankan ulang.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
INSERT INTO facilities (code, name, "group") VALUES ('colokan', 'Colokan / stopkontak', 'UMUM')
ON CONFLICT (code) DO NOTHING;

INSERT INTO place_facilities (place_id, facility_id, status)
SELECT p.id, f.id, 'UNKNOWN' FROM places p CROSS JOIN facilities f
WHERE f.code = 'colokan'
ON CONFLICT DO NOTHING;
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DELETE FROM place_facilities WHERE facility_id = (SELECT id FROM facilities WHERE code = 'colokan');
DELETE FROM facilities WHERE code = 'colokan';
SQL);
    }
};
