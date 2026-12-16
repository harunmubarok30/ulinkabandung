<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Pertanyaan singkat "Ada colokan?" di review (opsional: ya / tidak / tidak dijawab). Ringkasannya di places dihitung
 * ulang dari review PUBLISHED oleh PlaceAggregateService: suara terbanyak (seri = jawaban terbaru), sama seperti Wi-Fi.
 * Pencarian "Ada colokan" memakai ringkasan ini ATAU fasilitas colokan berstatus AVAILABLE.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE reviews ADD COLUMN IF NOT EXISTS has_socket boolean;
COMMENT ON COLUMN reviews.has_socket IS 'Ada colokan/stopkontak untuk pengunjung menurut penulis; NULL = tidak dijawab.';

ALTER TABLE review_versions ADD COLUMN IF NOT EXISTS has_socket boolean;

ALTER TABLE places
  ADD COLUMN IF NOT EXISTS socket_available boolean,
  ADD COLUMN IF NOT EXISTS socket_votes integer NOT NULL DEFAULT 0;
ALTER TABLE places DROP CONSTRAINT IF EXISTS places_socket_votes_check;
ALTER TABLE places ADD CONSTRAINT places_socket_votes_check CHECK (socket_votes >= 0 AND (socket_available IS NULL) = (socket_votes = 0));
COMMENT ON COLUMN places.socket_available IS 'Ringkasan colokan dari review PUBLISHED (jawaban terbanyak; seri = yang terbaru); NULL = belum ada jawaban.';
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE places
  DROP CONSTRAINT IF EXISTS places_socket_votes_check,
  DROP COLUMN IF EXISTS socket_votes,
  DROP COLUMN IF EXISTS socket_available;
ALTER TABLE review_versions DROP COLUMN IF EXISTS has_socket;
ALTER TABLE reviews DROP COLUMN IF EXISTS has_socket;
SQL);
    }
};
