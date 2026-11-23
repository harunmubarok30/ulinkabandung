<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Kapan pengguna terakhir membuka "Usulan saya". Keputusan Admin (disetujui/ditolak) yang lebih baru dari waktu ini
 * ditandai sebagai pemberitahuan di header dan navigasi. Pengguna lama diisi now() agar keputusan lama tidak tiba-tiba
 * muncul sebagai pemberitahuan baru.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE users ADD COLUMN IF NOT EXISTS submissions_seen_at timestamptz;
UPDATE users SET submissions_seen_at = now() WHERE submissions_seen_at IS NULL;
COMMENT ON COLUMN users.submissions_seen_at IS 'Terakhir membuka Usulan saya; keputusan usulan setelah waktu ini = pemberitahuan baru.';
SQL);
    }

    public function down(): void
    {
        DB::unprepared('ALTER TABLE users DROP COLUMN IF EXISTS submissions_seen_at');
    }
};
