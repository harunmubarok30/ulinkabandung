<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Daftar titik OSM yang sengaja dihapus (oleh Admin atau `places:trim`). Impor OSM melewati titik ini
 * supaya tempat yang sudah dibuang tidak muncul kembali saat impor ulang.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE IF NOT EXISTS osm_exclusions (
    osm_type varchar(10) NOT NULL CHECK (osm_type IN ('node', 'way', 'relation')),
    osm_id bigint NOT NULL CHECK (osm_id > 0),
    reason varchar(20) NOT NULL CHECK (reason IN ('DELETED', 'TRIMMED')),
    name varchar(255) NOT NULL,
    created_at timestamptz NOT NULL DEFAULT now(),
    PRIMARY KEY (osm_type, osm_id)
);
COMMENT ON TABLE osm_exclusions IS 'Titik OSM yang sengaja dihapus; impor OSM tidak memasukkannya lagi. Hapus barisnya untuk mengizinkan impor ulang.';
SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TABLE IF EXISTS osm_exclusions');
    }
};
