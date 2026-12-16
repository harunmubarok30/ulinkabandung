<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Postingan Komunitas: Pemilik Tempat terverifikasi dapat melaporkan postingan yang menautkan tempatnya ke Admin.
 * Postingan tetap tayang sampai Admin menyetujui take down (keputusan HIDDEN) atau menolaknya (DISMISSED).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE post_reports ADD COLUMN IF NOT EXISTS from_owner boolean NOT NULL DEFAULT false;
COMMENT ON COLUMN post_reports.from_owner IS 'TRUE = laporan Pemilik Tempat terverifikasi atas postingan yang menautkan tempatnya; tampil lebih dulu di antrean Admin dan dipantau pemilik di menu Tempat saya.';
SQL);
    }

    public function down(): void
    {
        DB::unprepared('ALTER TABLE post_reports DROP COLUMN IF EXISTS from_owner;');
    }
};
