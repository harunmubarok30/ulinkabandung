<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Review boleh menyertakan dua info tambahan (opsional): koneksi Wi-Fi (Kencang/Baik/Lambat) dan harga mulai dari
 * (Rp per orang). Ringkasannya disimpan di places dan dihitung ulang dari review PUBLISHED oleh PlaceAggregateService:
 * Wi-Fi = pilihan terbanyak, harga = median, supaya satu angka asal-asalan tidak merusak ringkasan.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE reviews
  ADD COLUMN IF NOT EXISTS wifi_speed varchar(10),
  ADD COLUMN IF NOT EXISTS price_from integer;
ALTER TABLE reviews DROP CONSTRAINT IF EXISTS reviews_wifi_speed_check;
ALTER TABLE reviews ADD CONSTRAINT reviews_wifi_speed_check CHECK (wifi_speed IS NULL OR wifi_speed IN ('FAST', 'GOOD', 'SLOW'));
ALTER TABLE reviews DROP CONSTRAINT IF EXISTS reviews_price_from_check;
ALTER TABLE reviews ADD CONSTRAINT reviews_price_from_check CHECK (price_from IS NULL OR price_from BETWEEN 1000 AND 10000000);
COMMENT ON COLUMN reviews.wifi_speed IS 'Koneksi Wi-Fi menurut penulis: FAST (kencang), GOOD (baik), SLOW (lambat); NULL = tidak diisi.';
COMMENT ON COLUMN reviews.price_from IS 'Harga mulai dari (Rp per orang) menurut penulis; NULL = tidak diisi.';

ALTER TABLE review_versions
  ADD COLUMN IF NOT EXISTS wifi_speed varchar(10),
  ADD COLUMN IF NOT EXISTS price_from integer;

ALTER TABLE place_submissions
  ADD COLUMN IF NOT EXISTS review_wifi_speed varchar(10),
  ADD COLUMN IF NOT EXISTS review_price_from integer;
ALTER TABLE place_submissions DROP CONSTRAINT IF EXISTS place_submissions_review_wifi_speed_check;
ALTER TABLE place_submissions ADD CONSTRAINT place_submissions_review_wifi_speed_check
  CHECK (review_wifi_speed IS NULL OR (review_rating IS NOT NULL AND review_wifi_speed IN ('FAST', 'GOOD', 'SLOW')));
ALTER TABLE place_submissions DROP CONSTRAINT IF EXISTS place_submissions_review_price_from_check;
ALTER TABLE place_submissions ADD CONSTRAINT place_submissions_review_price_from_check
  CHECK (review_price_from IS NULL OR (review_rating IS NOT NULL AND review_price_from BETWEEN 1000 AND 10000000));

ALTER TABLE places
  ADD COLUMN IF NOT EXISTS wifi_speed varchar(10),
  ADD COLUMN IF NOT EXISTS wifi_votes integer NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS price_from integer,
  ADD COLUMN IF NOT EXISTS price_votes integer NOT NULL DEFAULT 0;
ALTER TABLE places DROP CONSTRAINT IF EXISTS places_wifi_speed_check;
ALTER TABLE places ADD CONSTRAINT places_wifi_speed_check CHECK (wifi_speed IS NULL OR wifi_speed IN ('FAST', 'GOOD', 'SLOW'));
ALTER TABLE places DROP CONSTRAINT IF EXISTS places_wifi_price_votes_check;
ALTER TABLE places ADD CONSTRAINT places_wifi_price_votes_check CHECK (
  wifi_votes >= 0 AND price_votes >= 0
  AND (wifi_speed IS NULL) = (wifi_votes = 0)
  AND (price_from IS NULL) = (price_votes = 0));
COMMENT ON COLUMN places.wifi_speed IS 'Ringkasan Wi-Fi dari review PUBLISHED (pilihan terbanyak; seri = yang terbaru).';
COMMENT ON COLUMN places.price_from IS 'Ringkasan harga mulai dari (median review PUBLISHED, dibulatkan ke Rp500). Harga resmi di place_prices diutamakan saat tampil.';
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE places
  DROP CONSTRAINT IF EXISTS places_wifi_price_votes_check,
  DROP CONSTRAINT IF EXISTS places_wifi_speed_check,
  DROP COLUMN IF EXISTS price_votes,
  DROP COLUMN IF EXISTS price_from,
  DROP COLUMN IF EXISTS wifi_votes,
  DROP COLUMN IF EXISTS wifi_speed;
ALTER TABLE place_submissions
  DROP CONSTRAINT IF EXISTS place_submissions_review_price_from_check,
  DROP CONSTRAINT IF EXISTS place_submissions_review_wifi_speed_check,
  DROP COLUMN IF EXISTS review_price_from,
  DROP COLUMN IF EXISTS review_wifi_speed;
ALTER TABLE review_versions
  DROP COLUMN IF EXISTS price_from,
  DROP COLUMN IF EXISTS wifi_speed;
ALTER TABLE reviews
  DROP CONSTRAINT IF EXISTS reviews_price_from_check,
  DROP CONSTRAINT IF EXISTS reviews_wifi_speed_check,
  DROP COLUMN IF EXISTS price_from,
  DROP COLUMN IF EXISTS wifi_speed;
SQL);
    }
};
