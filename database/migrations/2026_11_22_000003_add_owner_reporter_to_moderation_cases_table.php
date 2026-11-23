<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Pemilik Tempat dapat melaporkan review di tempatnya langsung ke Admin. Kasus seperti itu dicatat siapa
 * pemilik pelapornya; hanya Admin yang memutus, dan review tetap tayang selama ditinjau.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE moderation_cases ADD COLUMN IF NOT EXISTS owner_reporter_id bigint;
ALTER TABLE moderation_cases DROP CONSTRAINT IF EXISTS moderation_cases_owner_reporter_id_foreign;
ALTER TABLE moderation_cases ADD CONSTRAINT moderation_cases_owner_reporter_id_foreign
  FOREIGN KEY (owner_reporter_id) REFERENCES users (id) ON DELETE SET NULL;
-- Indeks butuh hak CREATE di skema public (PostgreSQL 15+ tidak memberikannya ke pengguna biasa). Tanpa hak itu
-- indeks dilewati; fiturnya tetap jalan karena tabel kasus kecil. Lihat jalankan-sebagai-postgres-4-hak-skema.sql.
DO $$
BEGIN
  IF has_schema_privilege(current_user, 'public', 'CREATE') THEN
    CREATE INDEX IF NOT EXISTS moderation_cases_owner_reporter_id_index ON moderation_cases (owner_reporter_id);
  END IF;
END $$;
COMMENT ON COLUMN moderation_cases.owner_reporter_id IS 'Pemilik Tempat yang melaporkan review ini ke Admin. NULL = kasus dari laporan pengunjung. Terisi = hanya Admin yang memutus, review tetap tayang selama ditinjau.';
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP INDEX IF EXISTS moderation_cases_owner_reporter_id_index;
ALTER TABLE moderation_cases DROP CONSTRAINT IF EXISTS moderation_cases_owner_reporter_id_foreign;
ALTER TABLE moderation_cases DROP COLUMN IF EXISTS owner_reporter_id;
SQL);
    }
};
