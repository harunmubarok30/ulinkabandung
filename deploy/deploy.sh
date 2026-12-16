#!/usr/bin/env bash
# Memasang atau memperbarui aplikasi. Jalankan di server sebagai hrn (bukan root):
#   bash /var/www/ulinkabandung/deploy/deploy.sh
set -euo pipefail

APP_DIR=/var/www/ulinkabandung
DB_ENV=/etc/ulinkabandung/db.env
PHP=/usr/bin/php8.5

cd "$APP_DIR"
artisan() { sudo -u www-data "$PHP" artisan "$@"; }

git pull --ff-only
composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader

# Build tampilan memakai kontainer Node, jadi Node tidak perlu dipasang di server.
sudo docker run --rm --user "$(id -u):$(id -g)" -e HOME=/tmp -v "$APP_DIR":/app -w /app node:22-slim \
    sh -c "npm ci --no-audit --no-fund && npm run build"

# Selama proses ini pengunjung melihat halaman "sedang diperbaiki". Kalau ada langkah yang gagal,
# situs sengaja tetap tertutup; setelah diperbaiki jalankan skrip ini lagi.
artisan down
artisan config:clear

# Migrasi memakai akun pemilik database. Kata sandinya lewat variabel lingkungan, tidak lewat argumen perintah.
DB_USERNAME=ulinka
DB_PASSWORD=$(sudo sed -n 's/^DB_OWNER_PASSWORD=//p' "$DB_ENV")
export DB_USERNAME DB_PASSWORD
sudo --preserve-env=DB_USERNAME,DB_PASSWORD -u www-data "$PHP" artisan migrate --force
unset DB_USERNAME DB_PASSWORD

artisan config:cache
artisan route:cache
artisan view:cache
artisan queue:restart
sudo systemctl reload php8.5-fpm
artisan up
echo "Selesai."
