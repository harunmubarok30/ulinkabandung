#!/usr/bin/env bash
# Backup database dan berkas unggahan. Dipasang ke /usr/local/sbin/ulinkabandung-backup, dijalankan sebagai root.
set -euo pipefail
umask 077

APP_DIR=/var/www/ulinkabandung
BACKUP_DIR=/var/backups/ulinkabandung
KEEP_DAYS=14
STAMP=$(date +%Y%m%d-%H%M%S)

mkdir -p "$BACKUP_DIR"
chmod 700 "$BACKUP_DIR"

DB_FILE="$BACKUP_DIR/db-$STAMP.dump"
docker exec ulinkabandung-db pg_dump -U ulinka -d ulinkabandung -Fc > "$DB_FILE.part"
# Pastikan hasil dump bisa dibaca sebelum dianggap berhasil.
docker exec -i ulinkabandung-db pg_restore --list < "$DB_FILE.part" > /dev/null
mv "$DB_FILE.part" "$DB_FILE"

tar -czf "$BACKUP_DIR/files-$STAMP.tar.gz" -C "$APP_DIR/storage" app

find "$BACKUP_DIR" -type f -mtime +"$KEEP_DAYS" -delete
echo "$(date -Is) backup selesai: $STAMP"
