<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Tempat ganda yang digabung menyimpan referensi OSM kembarannya ("node/123", "way/456") di sini, supaya impor OSM
 * berikutnya tidak memasukkan kembarannya lagi walaupun barisnya sudah dihapus.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE places ADD COLUMN IF NOT EXISTS osm_aliases jsonb NOT NULL DEFAULT '[]'::jsonb;
ALTER TABLE places DROP CONSTRAINT IF EXISTS places_osm_aliases_array;
ALTER TABLE places ADD CONSTRAINT places_osm_aliases_array CHECK (jsonb_typeof(osm_aliases) = 'array');
COMMENT ON COLUMN places.osm_aliases IS 'Referensi OSM (osm_type/osm_id) tempat ganda yang sudah digabung ke tempat ini. Impor OSM melewati elemen ini.';
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE places DROP CONSTRAINT IF EXISTS places_osm_aliases_array;
ALTER TABLE places DROP COLUMN IF EXISTS osm_aliases;
SQL);
    }
};
