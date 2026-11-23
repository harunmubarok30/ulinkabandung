<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Dibangkitkan oleh database\gen_migrations.ps1 dari sql\01_schema.sql (UlinKaBandung V.4); jangan disunting manual.
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
-- migrasi 0: ekstensi
CREATE EXTENSION IF NOT EXISTS postgis;
CREATE EXTENSION IF NOT EXISTS pg_trgm;
SQL);
    }

    public function down(): void
    {
        // Ekstensi dipakai bersama oleh basis data lain; sengaja tidak dihapus saat rollback.
    }
};
