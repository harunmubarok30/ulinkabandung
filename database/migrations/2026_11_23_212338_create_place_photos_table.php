<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Foto resmi tempat (sampul dan galeri) yang diunggah pemilik terverifikasi atau Admin. Berbeda dari review_photos
 * (foto pengunjung). position 1 = foto sampul; batas jumlah per tempat dijaga PlacePhotoService (config max_place_photos).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE IF NOT EXISTS place_photos (
    id bigserial PRIMARY KEY,
    place_id bigint NOT NULL REFERENCES places(id) ON DELETE CASCADE,
    position integer NOT NULL CHECK (position >= 1),
    storage_path varchar(255) NOT NULL,
    mime_type varchar(20) NOT NULL CHECK (mime_type IN ('image/jpeg', 'image/png', 'image/webp')),
    size_bytes integer NOT NULL CHECK (size_bytes BETWEEN 1 AND 5242880),
    uploaded_by bigint REFERENCES users(id) ON DELETE SET NULL,
    created_at timestamptz NOT NULL DEFAULT now(),
    UNIQUE (place_id, position)
);
CREATE INDEX IF NOT EXISTS place_photos_uploaded_by_index ON place_photos (uploaded_by);
COMMENT ON TABLE place_photos IS 'Foto resmi tempat (sampul + galeri) dari pemilik terverifikasi atau Admin; position 1 = sampul.';
SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TABLE IF EXISTS place_photos');
    }
};
