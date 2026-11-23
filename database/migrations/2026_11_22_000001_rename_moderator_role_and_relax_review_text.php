<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * 1) Peran MODERATOR diganti OWNER (Pemilik Tempat). Akun MODERATOR yang ada ikut menjadi OWNER.
 * 2) Teks review boleh sependek 4 karakter (sebelumnya 20); batas 200 kata dijaga validasi aplikasi.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE users DROP CONSTRAINT IF EXISTS users_role_check;
UPDATE users SET role = 'OWNER' WHERE role = 'MODERATOR';
ALTER TABLE users ADD CONSTRAINT users_role_check CHECK (role IN ('USER', 'OWNER', 'ADMIN'));
COMMENT ON COLUMN users.role IS 'Enum UserRole: USER, OWNER (Pemilik Tempat, otomatis saat klaim disetujui), ADMIN. Kembali USER saat akun dihapus (invarian 33).';

ALTER TABLE reviews DROP CONSTRAINT IF EXISTS reviews_body_check;
ALTER TABLE reviews ADD CONSTRAINT reviews_body_check CHECK (body IS NULL OR char_length(body) >= 4);

ALTER TABLE place_submissions DROP CONSTRAINT IF EXISTS place_submissions_review_body_check;
ALTER TABLE place_submissions ADD CONSTRAINT place_submissions_review_body_check
  CHECK (review_body IS NULL OR (review_rating IS NOT NULL AND char_length(review_body) >= 4));
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE place_submissions DROP CONSTRAINT IF EXISTS place_submissions_review_body_check;
ALTER TABLE place_submissions ADD CONSTRAINT place_submissions_review_body_check
  CHECK (review_body IS NULL OR (review_rating IS NOT NULL AND char_length(review_body) >= 20)) NOT VALID;

ALTER TABLE reviews DROP CONSTRAINT IF EXISTS reviews_body_check;
ALTER TABLE reviews ADD CONSTRAINT reviews_body_check CHECK (body IS NULL OR char_length(body) >= 20) NOT VALID;

ALTER TABLE users DROP CONSTRAINT IF EXISTS users_role_check;
UPDATE users SET role = 'MODERATOR' WHERE role = 'OWNER';
ALTER TABLE users ADD CONSTRAINT users_role_check CHECK (role IN ('USER', 'MODERATOR', 'ADMIN'));
SQL);
    }
};
