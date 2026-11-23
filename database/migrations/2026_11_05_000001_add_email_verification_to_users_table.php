<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Verifikasi email untuk akun email + kata sandi.
 *
 * - `email_verified_at` NULL = email belum terbukti milik pendaftar; akun seperti itu tidak boleh masuk.
 * - Akun yang sudah ada dianggap terverifikasi: akun Google sudah diverifikasi Google, akun buatan Admin dijamin Admin.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE users ADD COLUMN IF NOT EXISTS email_verified_at timestamptz;
COMMENT ON COLUMN users.email_verified_at IS 'Waktu email terbukti milik pemilik akun (Google, tautan verifikasi, atau dibuat Admin). NULL = belum; akun kata sandi belum boleh masuk.';
UPDATE users SET email_verified_at = now() WHERE anonymized_at IS NULL AND email IS NOT NULL;
SQL);
    }

    public function down(): void
    {
        DB::unprepared('ALTER TABLE users DROP COLUMN IF EXISTS email_verified_at;');
    }
};
