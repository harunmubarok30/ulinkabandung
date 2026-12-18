# UlinkaBandung — Ringkasan Schema (dari backup PostgreSQL)

Sumber: `dump-ulinkabandung-202610151856.sql` (256.151 bytes, `pg_dump -Fc`, PG 18.6, custom-format)
Dokumen ERD: `dokumen.drawio.pdf` (ERD-0 s/d ERD-3, 22 tabel, 35 relasi)
ERD terbaru (25-11-2026, dibuat dari skema PostgreSQL): `erd-ulinkabandung.drawio` (buka/ubah di app.diagrams.net) dan `erd-ulinkabandung.pdf` — 31 tabel aplikasi, 240 kolom, 55 relasi; halaman ERD-0 lengkap, ERD-1 Tempat & Data Master, ERD-2 Kontribusi Tempat, ERD-3 Pengguna/Review/Moderasi/Audit, ERD-4 Tersimpan & Koleksi, ERD-5 Postingan Komunitas. Tabel internal Laravel `migrations` dan `password_reset_tokens` (sejak 15-12-2026) tidak digambar.

Ekstensi wajib: `pg_trgm` (pencarian fuzzy), `postgis` (geografi).

## 1. Tempat & Master (ERD-1)

| Tabel | Kunci | Keterangan |
|---|---|---|
| `categories` | PK id, UQ code | 4 baris: `cafe, kuliner, wisata, nongkrong` |
| `districts` | PK id, UQ bps_code | 30 kecamatan Kota Bandung ditambah Kota Cimahi (3277), Kabupaten Bandung (3204), 3 kecamatan OSM (kode `O<relasi>`), dan 1 zona otomatis `ZONA00001` (Sekitar Bandung Raya); `center Point`, `boundary MultiPolygon` (acuan saran terdekat + validasi pin). Poligon tidak boleh tumpang tindih. |
| `places` | PK id, UQ slug, UQ (osm_type,osm_id) | `slug` untuk `/tempat/{slug}`; `source OSM/KOMUNITAS/ADMIN`; `rating_sum/review_count` dari review PUBLISHED; `status DRAFT/ACTIVE/CLOSED`; `location Point`; `osm_aliases jsonb` = referensi OSM kembaran yang sudah digabung (`places:merge`), dilewati saat impor OSM; `wifi_speed/wifi_votes` (pilihan Wi-Fi terbanyak) dan `price_from/price_votes` (median harga mulai dari, dibulatkan Rp500) diringkas dari review PUBLISHED; harga resmi `place_prices` diutamakan saat tampil |
| `place_prices` | PK/FK place_id | 0..1 per tempat; `min_price<=max_price`; label "Perlu diperbarui" jika `updated_at > 90 hari` |
| `menu_items` | PK id, UQ (place_id,name) | `price>=0`, `is_signature` andalan |
| `facilities` + `place_facilities` | master UQ code + pivot (place_id,facility_id) | `group UMUM/AKSES`; status `AVAILABLE/UNAVAILABLE/UNKNOWN`; 9 fasilitas termasuk `colokan` (migrasi 2026_11_24_000002), tiap tempat punya 1 baris per fasilitas |
| `opening_hours` | PK id, UQ (place_id,weekday,opens_at) | `weekday` ISO 1=Senin..7=Minggu; `closes_at<opens_at` = lewat tengah malam |
| `place_suitabilities` | PK (place_id,tag) | `tag KELUARGA/NUGAS/ROMBONGAN/PASANGAN`, `vote_count` dihitung ulang dari review PUBLISHED |
| `favorites` | PK (user_id,place_id) | favorit pribadi, terbaru di atas |
| `place_photos` | PK id, UQ (place_id,position) | foto resmi tempat (sampul + galeri) dari pemilik terverifikasi/Admin; `position>=1`, 1 = sampul; maks. 8 per tempat (config `max_place_photos`); `mime jpg/png/webp`, `size 1..5MB`; `uploaded_by` SET NULL; CASCADE dari places. Berkas di `photos/places/{id}/`. |
| `collections` | PK id, FK user_id (CASCADE), UQ (user_id, lower(name)) | koleksi tempat pribadi pengguna; nama 1–60 karakter |
| `collection_places` | PK (collection_id, place_id), FK keduanya CASCADE | isi koleksi; `added_at` default now() |
| `osm_exclusions` | PK (osm_type,osm_id) | titik OSM yang sengaja dihapus (`reason DELETED` oleh Admin / `TRIMMED` oleh `places:trim`); impor OSM melewatinya. Tanpa FK ke `places`. |

## 2. Kontribusi Tempat (ERD-2)

| Tabel | Alur |
|---|---|
| `place_submissions` | Add Spot. `submission_key UUID` idempoten; `status PENDING/APPROVED/REJECTED`; `place_id` wajib saat APPROVED; `evidence_path` wajib jika `is_owner`; `review_note` wajib saat REJECTED. Tempat baru dibuat hanya saat APPROVED (FC-10B). `review_rating/review_body/review_suitability/review_wifi_speed/review_price_from` menyimpan review pengusul (opsional) yang menjadi review PUBLISHED saat APPROVED. |
| `place_ownerships` | Klaim pemilik. 1 aktif (PENDING/VERIFIED) per user×place; `submission_id` unik; NULL = via editor tempat. |
| `place_reports` | Laporan info salah/tutup. 1 OPEN per user×place; `kind CLOSED/WRONG_INFO/DUPLICATE/OTHER`; `note` wajib untuk WRONG_INFO/OTHER. Tidak pernah mengubah data otomatis. |

## 3. Review, Moderasi & Audit (ERD-3)

| Tabel | Aturan |
|---|---|
| `users` | Login Google (`google_sub` UQ, boleh NULL) dan/atau email + kata sandi (`password` hash, NULL = hanya Google); email UNIQUE `lower(email)` di antara akun aktif; akun aktif wajib punya salah satu kredensial. `email_verified_at` NULL = email belum diverifikasi (akun kata sandi belum boleh masuk). Dihapus = dianonimkan (`anonymized_at`, email/google_sub/password NULL, role paksa USER). Role `USER/MODERATOR/ADMIN`. ; `submissions_seen_at` (pemberitahuan keputusan usulan, migrasi 2026_11_24_000004) |
| `reviews` | 1 user×1 place UQ; `has_socket boolean NULL` (Ada stopkontak? opsional, migrasi 2026_11_24_000003; ringkasan di `places.socket_available` + `socket_votes`, suara terbanyak, CHECK konsisten); `public_id UUIDv7`, `submission_key` idempoten; `rating 1-5` wajib; `body>=20` atau NULL (rating saja); `status PUBLISHED/UNDER_MODERATION/HIDDEN`; `helpful_count` cache; `version_no` increment; opsional `wifi_speed FAST/GOOD/SLOW` (Ngebut/Cukup/Lemot) dan `price_from` (Rp1.000–Rp10.000.000 per orang). Index `reviews_published_order (place_id, helpful_count DESC, published_at DESC) WHERE PUBLISHED`. |
| `review_photos` | Maks 5 per review, UQ (review_id,position 1..5); `mime jpg/png/webp`, `size 1..5MB`. |
| `review_versions` | Arsip sebelum update, UQ (review_id,version_no); ikut menyimpan `wifi_speed`, `price_from`, dan `has_socket` versi lama. |
| `review_suitabilities` | 0..4 chip per review, PK (review_id,tag). |
| `helpful_votes` | PK (review_id,user_id). Bukan penulis & bukan pemilik tempat (Policy). |
| `review_reports` | 1 user×1 review UQ; `reason SPAM/SARA/FAKE/OTHER` (+note wajib OTHER); `case_id` NULL = belum dihimpun. |
| `moderation_cases` | Max 1 OPEN per review (partial unique). Dibuka saat laporan ke-3 tanpa case; `due_at=opened_at+24jam`; `decision RESTORE/TAKEDOWN`. |
| `audit_logs` | Append-only, tanpa update. `actor_id` NULL = sistem; `action` mis. `review.created, case.resolved, osm.imported`; `subject_type/id` polimorfik tanpa FK; `payload` jsonb old→new tanpa identitas. |

## 4. Postingan Komunitas / Kabar Wargi (migrasi 2026_11_24_000005, 2026_11_24_000006)

Linimasa postingan berfoto dari pengguna terdaftar. Postingan langsung tayang; laporan diputus Admin. Jumlah suka/komentar dihitung langsung dari tabelnya (tanpa kolom penghitung).

| Tabel | Kunci | Aturan |
|---|---|---|
| `posts` | PK id, UQ public_id (UUIDv7, URL `/kabar/{public_id}`) | `user_id` → users CASCADE; `category_id` → categories **RESTRICT** (wajib, kategori master); `place_id` → places **SET NULL** (opsional; bila diisi, kategori mengikuti kategori tempat); `body` 1–1.000 karakter; `status PUBLISHED/HIDDEN`, CHECK `HIDDEN ⇔ hidden_at terisi`; `hidden_by` → users SET NULL. Indeks parsial linimasa `(created_at DESC, id DESC) WHERE PUBLISHED` dan per kategori. |
| `post_photos` | PK id, UQ (post_id, position), UQ storage_path | `position 1..5`, `size_bytes > 0`; CASCADE dari posts. Berkas `photos/posts/{post_id}/<uuid>.jpg` + `.thumb.jpg` (EXIF/GPS dibuang lewat PhotoService). |
| `post_likes` | PK (post_id, user_id) | satu suka per pengguna per postingan; keduanya CASCADE. |
| `post_comments` | PK id, UQ (id, post_id) | `body` 1–500 karakter; `status PUBLISHED/HIDDEN` + CHECK `hidden_at`; `post_id`, `user_id` CASCADE; `hidden_by` SET NULL. UQ (id, post_id) menjadi sasaran FK komposit laporan. |
| `post_reports` | PK id, UQ (reporter_id, post_id, COALESCE(comment_id,0)) | `reason SPAM/SARA/FAKE/OTHER` (+note wajib OTHER, ≤300); `from_owner boolean` (migrasi 2026_11_24_000006) = laporan Pemilik Tempat terverifikasi atas postingan yang menautkan tempatnya (catatan wajib ≥10 karakter, postingan tetap tayang sampai Admin menyetujui take down); `status OPEN/RESOLVED`, `decision HIDDEN/DISMISSED`, CHECK `RESOLVED ⇔ decision & resolved_at terisi`; FK komposit `(comment_id, post_id) → post_comments(id, post_id)` CASCADE menjamin komentar yang dilaporkan milik postingan yang sama; `resolved_by` SET NULL. |

Sinkronisasi dengan tabel lain:

* **Tempat digabung** (`places:merge`): `posts.place_id` dan isi `collection_places` dipindah ke tempat tujuan (sebelumnya isi koleksi ikut terhapus bersama kembarannya).
* **Tempat dihapus**: postingan tetap ada, tautan tempatnya menjadi NULL.
* **`places:trim`**: tempat yang ditautkan postingan atau ada di koleksi tidak pernah dipangkas.
* **Kategori**: tidak bisa dihapus selama masih dipakai postingan.
* **Akun dihapus (anonim)**: postingan (beserta foto, suka, komentar, dan laporan atasnya), komentar, suka, dan laporan milik akun itu dihapus; berkas foto dibersihkan `PurgeUserFilesJob`.

Data demo: `php artisan db:seed --class=KabarDemoSeeder` (4 akun `kabar-demo-*@example.test` dengan kata sandi acak, 10 postingan, 11 foto dari desain Stitch di `database/seeders/kabar/`); hapus dengan `php artisan kabar:hapus-demo`.

Audit relasi (24 Nov 2026): 30 dari 32 tabel punya FK. Dua yang sengaja tanpa FK: `migrations` (catatan internal Laravel) dan `osm_exclusions` (ID titik OSM dari tempat yang sudah dihapus, jadi baris `places`-nya memang tidak ada). `audit_logs.subject_type/subject_id` polimorfik tanpa FK agar catatan tetap ada setelah datanya dihapus. Sejak 15 Des 2026 ada tabel ke-33, `password_reset_tokens`, yang juga sengaja tanpa FK (lihat bagian lupa kata sandi di bawah).

## Relasi penting (ON DELETE)

* CASCADE (garis biru ERD): favorites, helpful_votes, menu_items, opening_hours, place_facilities, place_suitabilities, place_ownerships(place), review_photos, review_versions, review_suitabilities, review_reports(review), moderation_cases(review), place_reports(place), collections(user), collection_places, posts(user), post_photos, post_likes, post_comments, post_reports.
* RESTRICT: places→reviews, submissions→places/categories/districts, facilities, posts→categories.
* SET NULL: audit actor, moderation moderator, ownership reviewed_by, report handled_by/case, posts.place_id, posts/post_comments.hidden_by, post_reports.resolved_by.

## Cara restore

Butuh Postgres 18 + PostGIS (dump memakai `geography`):

```powershell
# via Docker (daemon harus jalan)
docker compose up -d db
docker compose exec db pg_restore -U ulinka -d ulinkabandung -c /backup/dump-ulinkabandung-202610151856.sql
# atau: pg_restore -l dump-...sql  # daftar isi
```

File ini custom-format (`PGDMP` header), tidak bisa dibuka sebagai teks / `psql -f`.

## Perubahan skema sesudah backup (migrasi 2026_11_04_000001)

Backup `dump-ulinkabandung-202610151856.sql` dibuat **sebelum** login kata sandi, jadi tabel `users` di dalamnya belum punya kolom `password`. Jalankan `php artisan migrate` setelah restore. Migrasi:

* menambah `users.password varchar(255)` (NULL = akun hanya Google);
* mengganti constraint `users_google_sub_anonymized_check` dengan `users_credentials_check` (akun aktif punya `google_sub` atau `password`; akun anonim keduanya NULL);
* menambah indeks unik parsial `users_email_active_unique` pada `lower(email)` untuk akun aktif (menolak jika ada email ganda).

`users_email_anonymized_check` tidak berubah: email tetap wajib pada akun aktif.

## Perubahan skema: verifikasi email (migrasi 2026_11_05_000001)

* menambah `users.email_verified_at timestamptz` (NULL = email belum terbukti milik pendaftar).
* Akun kata sandi dengan `email_verified_at` NULL tidak boleh masuk. Akun Google (email diverifikasi Google), akun buatan Admin, dan akun yang sudah ada saat migrasi diberi nilai `now()`.
* Akun kata sandi yang belum terverifikasi tidak pernah punya data, jadi pendaftar berikutnya dengan email yang sama menggantikannya (baris lama dihapus); saat Google menautkan akun seperti itu, kata sandi lamanya dikosongkan.

## Perubahan skema: lupa kata sandi (migrasi 2026_12_15_205044)

* Tabel baru `password_reset_tokens` (`email varchar(255)` PRIMARY KEY, `token varchar(255)` NOT NULL, `created_at timestamptz`), tabel bawaan broker kata sandi Laravel.
* Token disimpan sebagai **hash bcrypt**, bukan token aslinya, jadi isi tabel tidak bisa dipakai untuk mengatur ulang kata sandi. Satu baris per email, berlaku 60 menit.
* **Tanpa FK ke `users`**: broker Laravel mencari token lewat email, bukan `users.id`. Baris dihapus saat token dipakai, saat tautan diminta ulang (diganti), dan saat akun dihapus (`AccountService::anonymize`). Tidak ada tabel lain yang berubah.

## Perubahan skema: verifikasi dua langkah / MFA (migrasi 2026_12_18_000001)

* Tiga kolom baru di `users`:
  * `two_factor_secret text`: kunci TOTP, **terenkripsi** dengan `APP_KEY` (cast `encrypted`), tidak pernah dikirim ke browser setelah aktif.
  * `two_factor_confirmed_at timestamptz`: NULL = MFA belum aktif.
  * `two_factor_last_step bigint`: langkah waktu (30 detik) kode terakhir yang diterima, supaya kode yang sama tidak bisa dipakai dua kali.
* Constraint `users_two_factor_confirmed_has_secret`: MFA yang aktif wajib punya kunci.
* Tabel baru `two_factor_recovery_codes` (tabel ke-34): `id bigserial` PK, `user_id` FK → `users` **ON DELETE CASCADE**, `code_hash char(64)` (hash SHA-256, kode aslinya hanya ditampilkan sekali), `used_at timestamptz` (sekali pakai), `created_at`; unik (`user_id`, `code_hash`). Relasi: satu pengguna punya banyak kode cadangan (8 per pembuatan).
* Saat akun dihapus (`AccountService::anonymize`) ketiga kolom dikosongkan dan kode cadangan dihapus.
* Rollback (`migrate:rollback`) menghapus tabel dan kolom itu; MFA semua pengguna ikut hilang.
