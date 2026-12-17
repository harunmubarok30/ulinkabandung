# Memasang UlinKaBandung di server

Ubuntu 24.04, sudah terpasang Docker, swap, dan UFW (hanya SSH, 80, 443). Semua perintah dijalankan di server sebagai
pengguna biasa yang punya `sudo`, kecuali disebut lain. Kata sandi dan isi `.env` tidak boleh dikirim ke siapa pun.

| Berkas | Fungsi |
|---|---|
| `docker-compose.prod.yml`, `db-init-app-role.sh` | Database PostGIS (hanya lokal) dan akun aplikasi berhak terbatas |
| `env.production.example` | Contoh `.env` produksi |
| `nginx.conf`, `php.ini` | Web server dan pengaturan PHP |
| `ulinkabandung-queue.service`, `cron` | Tugas latar belakang dan terjadwal |
| `backup.sh`, `deploy.sh` | Backup harian dan pembaruan aplikasi |

## 1. PHP 8.5, Nginx, Composer

```bash
sudo add-apt-repository -y ppa:ondrej/php
sudo apt update
sudo apt install -y nginx git unzip certbot python3-certbot-nginx \
  php8.5-cli php8.5-fpm php8.5-pgsql php8.5-mbstring php8.5-xml php8.5-curl php8.5-zip php8.5-gd php8.5-intl php8.5-bcmath

curl -sS https://getcomposer.org/installer -o /tmp/composer-setup.php
echo "$(curl -sS https://composer.github.io/installer.sig)  /tmp/composer-setup.php" | sha384sum -c -
sudo php8.5 /tmp/composer-setup.php --install-dir=/usr/local/bin --filename=composer
```

Lanjutkan hanya bila `sha384sum` menjawab `OK`.

## 2. Deploy key (server membaca repo privat, hanya baca)

```bash
ssh-keygen -t ed25519 -f ~/.ssh/github_deploy -N "" -C "server-ulinkabandung"
printf 'Host github.com\n  IdentityFile ~/.ssh/github_deploy\n  IdentitiesOnly yes\n' >> ~/.ssh/config
cat ~/.ssh/github_deploy.pub
```

Salin baris `.pub` itu ke GitHub: repo → **Settings → Deploy keys → Add deploy key**. Jangan centang *Allow write access*.

## 3. Ambil kode

```bash
sudo mkdir -p /var/www/ulinkabandung
sudo chown "$USER": /var/www/ulinkabandung
git clone git@github.com:harunmubarok30/ulinkabandung.git /var/www/ulinkabandung
cd /var/www/ulinkabandung
```

Kalau server tidak bisa keluar lewat port 22 (`Connection timed out`), pakai jalur port 443:

```bash
printf '  HostName ssh.github.com\n  Port 443\n' >> ~/.ssh/config
```

Saat pertama terhubung, cocokkan sidik jari GitHub dengan yang tercantum di dokumentasi GitHub sebelum menjawab `yes`.

## 4. Database

Kata sandi dibuat acak di server dan disimpan di luar folder proyek:

```bash
sudo install -d -m 700 /etc/ulinkabandung
printf 'DB_OWNER_PASSWORD=%s\nDB_APP_PASSWORD=%s\n' "$(openssl rand -hex 24)" "$(openssl rand -hex 24)" \
  | sudo tee /etc/ulinkabandung/db.env > /dev/null
sudo chmod 600 /etc/ulinkabandung/db.env
sudo docker compose --env-file /etc/ulinkabandung/db.env -f deploy/docker-compose.prod.yml up -d --wait
```

Jalankan pembuatan kata sandi **sekali saja**: database menyimpan kata sandi saat pertama dibuat.

## 5. File .env dan hak akses

```bash
sudo usermod -aG www-data "$USER"      # keluar dari SSH lalu masuk lagi setelah ini
```

Setelah masuk lagi:

```bash
cd /var/www/ulinkabandung
cp deploy/env.production.example .env
sudo chgrp www-data .env && chmod 640 .env
sudo cat /etc/ulinkabandung/db.env     # salin nilai DB_APP_PASSWORD ke DB_PASSWORD di .env
nano .env                              # isi DB_PASSWORD, MAIL_*, GOOGLE_*, CONTACT_EMAIL

sudo chown -R www-data:www-data storage bootstrap/cache
sudo find storage bootstrap/cache -type d -exec chmod 2775 {} +
sudo find storage bootstrap/cache -type f -exec chmod 664 {} +

composer install --no-dev --prefer-dist --optimize-autoloader
php8.5 artisan key:generate
```

`APP_KEY` cukup dibuat sekali. Simpan salinannya di tempat aman.

## 6. PHP dan migrasi

```bash
sudo cp deploy/php.ini /etc/php/8.5/fpm/conf.d/99-ulinkabandung.ini
sudo systemctl restart php8.5-fpm
bash deploy/deploy.sh
```

Isi data master (sekali saja):

```bash
sudo -u www-data php8.5 artisan db:seed --force
sudo -u www-data php8.5 artisan places:import-osm    # tempat dari OpenStreetMap
```

## 7. Nginx dan HTTPS

```bash
sudo cp deploy/nginx.conf /etc/nginx/sites-available/ulinkabandung
sudo ln -s /etc/nginx/sites-available/ulinkabandung /etc/nginx/sites-enabled/
sudo rm /etc/nginx/sites-enabled/default
sudo nginx -t && sudo systemctl reload nginx
sudo certbot --nginx -d ulinkabandung.harunmubarok.id --redirect
```

## 8. Cron dan backup

Layanan `ulinkabandung-queue.service` hanya diperlukan bila `QUEUE_CONNECTION=database`, dan itu butuh migrasi tabel
antrean yang belum ada di proyek. Dengan `sync`, tugas latar langsung dijalankan tanpa layanan itu.

```bash

sudo install -m 755 deploy/backup.sh /usr/local/sbin/ulinkabandung-backup
sudo install -m 644 deploy/cron /etc/cron.d/ulinkabandung
sudo ulinkabandung-backup                             # uji sekali
```

Backup ada di `/var/backups/ulinkabandung` (14 hari). Backup di server yang sama ikut hilang kalau server rusak, jadi
salin berkala ke komputer lain.

## 9. Admin pertama

Daftar lewat situs, lalu:

```bash
sudo -u www-data php8.5 artisan user:role email@contoh.com ADMIN
```

## Memperbarui aplikasi

```bash
bash /var/www/ulinkabandung/deploy/deploy.sh
```

## Memulihkan backup

Menimpa data yang ada sekarang. Buat backup baru dulu.

```bash
cd /var/www/ulinkabandung
sudo ulinkabandung-backup
sudo -u www-data php8.5 artisan down
sudo sh -c 'docker exec -i ulinkabandung-db pg_restore -U ulinka -d ulinkabandung --clean --if-exists --single-transaction < /var/backups/ulinkabandung/db-TANGGAL.dump'
sudo tar -xzf /var/backups/ulinkabandung/files-TANGGAL.tar.gz -C storage
sudo chown -R www-data:www-data storage
sudo -u www-data php8.5 artisan up
```
