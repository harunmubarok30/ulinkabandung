<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Verifikasi dua langkah (MFA) untuk login email + kata sandi: kode 6 digit dari aplikasi authenticator (TOTP), plus kode
 * cadangan sekali pakai bila ponsel hilang. Rahasia TOTP disimpan terenkripsi oleh aplikasi (APP_KEY); kode cadangan hanya
 * disimpan sebagai hash SHA-256. Akun yang sudah ada tidak berubah: semua kolom baru NULL (MFA belum aktif).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE users ADD COLUMN IF NOT EXISTS two_factor_secret text;
ALTER TABLE users ADD COLUMN IF NOT EXISTS two_factor_confirmed_at timestamptz;
ALTER TABLE users ADD COLUMN IF NOT EXISTS two_factor_last_step bigint;
DO $$ BEGIN
    ALTER TABLE users ADD CONSTRAINT users_two_factor_confirmed_has_secret
        CHECK (two_factor_confirmed_at IS NULL OR two_factor_secret IS NOT NULL);
EXCEPTION WHEN duplicate_object THEN NULL;
END $$;
COMMENT ON COLUMN users.two_factor_secret IS 'Rahasia TOTP terenkripsi (APP_KEY); NULL = MFA belum dipasang.';
COMMENT ON COLUMN users.two_factor_confirmed_at IS 'Kapan MFA diaktifkan (kode pertama benar); NULL = MFA tidak aktif.';
COMMENT ON COLUMN users.two_factor_last_step IS 'Langkah waktu TOTP terakhir yang diterima, agar kode yang sama tidak bisa dipakai dua kali.';

CREATE TABLE IF NOT EXISTS two_factor_recovery_codes (
    id bigserial PRIMARY KEY,
    user_id bigint NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    code_hash char(64) NOT NULL,
    used_at timestamptz,
    created_at timestamptz NOT NULL DEFAULT now(),
    UNIQUE (user_id, code_hash)
);
COMMENT ON TABLE two_factor_recovery_codes IS 'Kode cadangan MFA sekali pakai (hash SHA-256); diganti seluruhnya saat dibuat ulang, terhapus bersama akun.';
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TABLE IF EXISTS two_factor_recovery_codes;
ALTER TABLE users DROP CONSTRAINT IF EXISTS users_two_factor_confirmed_has_secret;
ALTER TABLE users DROP COLUMN IF EXISTS two_factor_last_step;
ALTER TABLE users DROP COLUMN IF EXISTS two_factor_confirmed_at;
ALTER TABLE users DROP COLUMN IF EXISTS two_factor_secret;
SQL);
    }
};
