<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Klaim yang disetujui sebelum peran OWNER ada: pemiliknya masih USER sehingga tidak bisa membuka
 * "Tempat saya" dan "Laporan review". Disamakan dengan aturan sekarang (klaim sah → Pemilik Tempat).
 * Admin tetap Admin; akun yang sudah dihapus tetap USER (invarian 33).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
UPDATE users SET role = 'OWNER', updated_at = now()
WHERE role = 'USER'
  AND anonymized_at IS NULL
  AND EXISTS (SELECT 1 FROM place_ownerships o WHERE o.user_id = users.id AND o.status = 'VERIFIED')
SQL);
    }

    /** Tidak dikembalikan: tidak ada catatan siapa yang naik peran lewat migrasi ini dan siapa lewat klaim biasa. */
    public function down(): void {}
};
