<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Review yang ditulis pengusul bersamaan dengan usulan tempat.
 *
 * Review disimpan di usulan (tempat belum ada) dan baru menjadi Review PUBLISHED saat Moderator/Admin
 * menyetujui usulan. Bila usulan ditolak, review tidak pernah tayang.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE place_submissions
  ADD COLUMN IF NOT EXISTS review_rating smallint,
  ADD COLUMN IF NOT EXISTS review_body text,
  ADD COLUMN IF NOT EXISTS review_suitability jsonb NOT NULL DEFAULT '[]'::jsonb;
ALTER TABLE place_submissions
  ADD CONSTRAINT place_submissions_review_rating_check CHECK (review_rating IS NULL OR review_rating BETWEEN 1 AND 5),
  ADD CONSTRAINT place_submissions_review_body_check CHECK (review_body IS NULL OR (review_rating IS NOT NULL AND char_length(review_body) >= 20));
COMMENT ON COLUMN place_submissions.review_rating IS 'Rating 1–5 dari pengusul; NULL = tidak menulis review. Menjadi Review PUBLISHED saat usulan disetujui.';
COMMENT ON COLUMN place_submissions.review_body IS 'Teks review pengusul (≥ 20 karakter) atau NULL.';
COMMENT ON COLUMN place_submissions.review_suitability IS 'Chip "Cocok untuk" dari pengusul, mis. ["NUGAS"].';
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE place_submissions
  DROP CONSTRAINT IF EXISTS place_submissions_review_body_check,
  DROP CONSTRAINT IF EXISTS place_submissions_review_rating_check,
  DROP COLUMN IF EXISTS review_suitability,
  DROP COLUMN IF EXISTS review_body,
  DROP COLUMN IF EXISTS review_rating;
SQL);
    }
};
