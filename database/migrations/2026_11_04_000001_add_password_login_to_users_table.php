<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Login email + kata sandi di samping Google (FC-6 diperluas).
 *
 * - `password` baru (NULL = akun hanya-Google).
 * - google_sub tidak lagi wajib: akun kata sandi tidak punya ID Google.
 * - email kini unik (tanpa membedakan huruf besar/kecil) di antara akun aktif, karena menjadi kunci login kata sandi.
 */
return new class extends Migration
{
    public function up(): void
    {
        $duplicates = DB::table('users')
            ->whereNull('anonymized_at')
            ->selectRaw('lower(email) as email, count(*) as total')
            ->groupByRaw('lower(email)')
            ->havingRaw('count(*) > 1')
            ->pluck('email');

        if ($duplicates->isNotEmpty()) {
            throw new RuntimeException('Email ganda pada akun aktif, rapikan dulu sebelum migrasi: '.$duplicates->implode(', '));
        }

        DB::unprepared(<<<'SQL'
ALTER TABLE users ADD COLUMN password varchar(255);
COMMENT ON COLUMN users.password IS 'Hash bcrypt/argon. NULL = akun hanya login Google. Dikosongkan saat akun dihapus (FC-13).';

ALTER TABLE users DROP CONSTRAINT users_google_sub_anonymized_check;
ALTER TABLE users ADD CONSTRAINT users_credentials_check CHECK (
  (anonymized_at IS NULL AND (google_sub IS NOT NULL OR password IS NOT NULL))
  OR (anonymized_at IS NOT NULL AND google_sub IS NULL AND password IS NULL)
);

CREATE UNIQUE INDEX users_email_active_unique ON users (lower(email)) WHERE anonymized_at IS NULL;
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP INDEX IF EXISTS users_email_active_unique;
ALTER TABLE users DROP CONSTRAINT IF EXISTS users_credentials_check;
ALTER TABLE users ADD CONSTRAINT users_google_sub_anonymized_check CHECK ((anonymized_at IS NULL) = (google_sub IS NOT NULL));
ALTER TABLE users DROP COLUMN password;
SQL);
    }
};
