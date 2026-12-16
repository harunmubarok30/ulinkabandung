<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Lupa kata sandi: token atur ulang dari broker kata sandi Laravel (auth.passwords.users).
 * Token disimpan sebagai hash bcrypt, satu per email, berlaku 60 menit. Tabel berdiri sendiri (tanpa FK)
 * karena broker mencarinya lewat email; barisnya dihapus saat token dipakai, saat diminta ulang,
 * dan saat akun dihapus (AccountService::anonymize).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE IF NOT EXISTS password_reset_tokens (
    email varchar(255) PRIMARY KEY,
    token varchar(255) NOT NULL,
    created_at timestamptz NULL
);
COMMENT ON TABLE password_reset_tokens IS 'Token atur ulang kata sandi (hash bcrypt), satu per email, berlaku 60 menit. Tanpa FK: broker Laravel mencarinya lewat email; dihapus saat dipakai, diminta ulang, atau akun dihapus.';
SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TABLE IF EXISTS password_reset_tokens;');
    }
};
