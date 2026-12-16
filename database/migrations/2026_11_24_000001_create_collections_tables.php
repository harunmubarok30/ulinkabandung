<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Koleksi pribadi pengguna (mis. "Kopi nugas", "Liburan akhir pekan") untuk mengelompokkan tempat. Pemilik koleksi satu-satunya
 * yang dapat melihat dan mengubahnya. Nama unik per pengguna (tanpa membedakan huruf besar/kecil); batas jumlah koleksi dijaga aplikasi.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE IF NOT EXISTS collections (
    id bigserial PRIMARY KEY,
    user_id bigint NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    name varchar(60) NOT NULL CHECK (length(btrim(name)) >= 1),
    created_at timestamptz NOT NULL DEFAULT now()
);
CREATE UNIQUE INDEX IF NOT EXISTS collections_user_name_unique ON collections (user_id, lower(name));

CREATE TABLE IF NOT EXISTS collection_places (
    collection_id bigint NOT NULL REFERENCES collections(id) ON DELETE CASCADE,
    place_id bigint NOT NULL REFERENCES places(id) ON DELETE CASCADE,
    added_at timestamptz NOT NULL DEFAULT now(),
    PRIMARY KEY (collection_id, place_id)
);
CREATE INDEX IF NOT EXISTS collection_places_place_id_index ON collection_places (place_id);
COMMENT ON TABLE collections IS 'Koleksi tempat pribadi pengguna; terhapus bersama akun.';
COMMENT ON TABLE collection_places IS 'Isi koleksi (tabel asosiatif); terhapus bersama koleksi atau tempatnya.';
SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TABLE IF EXISTS collection_places; DROP TABLE IF EXISTS collections;');
    }
};
