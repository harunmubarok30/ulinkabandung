#!/bin/bash
# Dijalankan otomatis SEKALI saat volume database masih kosong.
# Membuat akun "ulinka_app" yang dipakai aplikasi: hanya boleh baca/tulis data, tidak boleh mengubah struktur tabel.
# Migrasi dijalankan oleh akun pemilik "ulinka" (lihat deploy.sh).
set -e

psql -v ON_ERROR_STOP=1 --username "$POSTGRES_USER" --dbname "$POSTGRES_DB" \
     -v app_password="$APP_DB_PASSWORD" -v owner="$POSTGRES_USER" -v db="$POSTGRES_DB" <<'SQL'
CREATE ROLE ulinka_app LOGIN PASSWORD :'app_password';
GRANT CONNECT, TEMPORARY ON DATABASE :"db" TO ulinka_app;
GRANT USAGE ON SCHEMA public TO ulinka_app;
ALTER DEFAULT PRIVILEGES FOR ROLE :"owner" IN SCHEMA public GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO ulinka_app;
ALTER DEFAULT PRIVILEGES FOR ROLE :"owner" IN SCHEMA public GRANT USAGE, SELECT, UPDATE ON SEQUENCES TO ulinka_app;
SQL
