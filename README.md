# UlinKaBandung

Platform ulasan tempat main di Kota Bandung: cari kafe, kuliner, dan wisata; lihat harga, jam buka, foto, dan review;
usulkan tempat baru. Proyek kuliah Pemrograman Web Lanjut, Universitas Widyatama (Harun Mubarok, 231121003).

Seluruh tumpukan teknologi bersifat sumber terbuka dan berjalan gratis di komputer sendiri:
**Laravel 13 · PHP 8.5 · PostgreSQL 18 + PostGIS + pg_trgm · Leaflet + OpenStreetMap · Tailwind CSS 4 · Alpine.js**.

Tampilan mengikuti project Stitch "UlinKaBandung Design System": token warna, huruf (Plus Jakarta Sans untuk judul, Inter untuk teks), dan sudut ada di `resources/css/app.css` (`@theme`), fontnya diatur di `vite.config.js`. Pakai kelas token (`bg-surface`, `text-ink`, `border-line/40`, `bg-brand`) dan bukan warna `stone`/`amber` langsung.

Sampul kartu tempat memakai ilustrasi generik per kategori di `public/images/stitch/{code}.jpg` (dibuat di Stitch, tanpa papan nama usaha; `Category::coverUrl()`), bertanda "Ilustrasi kategori" dan bukan foto tempat tertentu. Foto asli berasal dari review pengunjung. Bila berkasnya dihapus, kartu kembali memakai warna kategori dan huruf awal nama.

**Koleksi pribadi** (`collections`, `collection_places`; maks. 20 koleksi per pengguna): di halaman Tersimpan & koleksi, pengguna mengelompokkan tempat; hanya pemilik koleksi yang dapat melihat dan mengubahnya.

**Pop-up preferensi** (Beranda: muncul sendiri di awal setiap sesi browser, termasuk saat beranda dimuat ulang, sampai pengunjung membuka menu lain; penanda sesi di `sessionStorage` `ulin.pref.session`; halaman hasil, Bantuan: tombol "Atur preferensi"/"Bantu pilihkan tempat"): kategori, cocok untuk, dan kebutuhan penting (Wi-Fi, stopkontak, parkir, buka sekarang; pilihan tanpa data ditandai "belum ada data" dan tidak bisa dipilih) dengan jumlah tempat cocok secara langsung dari `GET /cari/pratinjau` (kriteria dan urutan sama dengan `/cari`). Preferensi yang diingat disimpan di `localStorage` perangkat, bukan di server. Filter kebutuhan juga tersedia di `/cari` sebagai `needs[]=wifi|stopkontak|parkir`: Wi-Fi = fasilitas AVAILABLE atau Wi-Fi dari review; stopkontak = jawaban review "Ada stopkontak?" (suara terbanyak, `places.socket_available`) atau fasilitas stopkontak AVAILABLE; parkir = fasilitas parkir/parkir mobil AVAILABLE. Formulir cari tidak lagi menampilkan chip kebutuhan; setiap kartu hasil menampilkan info singkat Wi-Fi, stopkontak, dan parkir (hijau = ada, coret = tidak ada, garis putus "?" = belum ada info) dengan aturan yang sama, lewat relasi `Place::quickFacilities` dan `Place::amenities()`.

**Bantuan & FAQ** (`/bantuan`): panduan singkat 5 langkah dan FAQ untuk tamu dan pengguna baru; angka aturan (poin, batas usulan) diambil dari config.

**Pencarian kawasan**: kata kunci cocok dengan nama tempat, alamat, atau nama kecamatan ("Dago", "Coblong"); kecocokan nama tampil lebih dulu.

**Pemberitahuan usulan**: keputusan Admin atas usulan setelah `users.submissions_seen_at` tampil sebagai titik di tombol akun dan menu Akun (navigasi bawah), angka di menu "Usulan saya", serta label "Baru"; membuka "Usulan saya" menandainya sudah dibaca.

**Kebijakan Privasi** (`/privasi`) dan **Syarat Penggunaan** (`/syarat`) ditautkan di footer dan formulir daftar. Navigasi bawah HP berisi 5 menu (Beranda, Jelajah, Komunitas, Tersimpan, Akun); Usulkan tempat ada di menu akun, pintasan Akun, Beranda, dan kolom samping Postingan Komunitas; Terdekat ada di Jelajah, Beranda, dan pintasan Akun. Navbar desktop (≥ 1024 px): Beranda, Jelajah, Postingan Komunitas, Usulkan tempat (label dipersingkat di 1024–1279 px agar tidak terlipat), dan khusus ADMIN "Panel admin" (menyala di halaman admin dan moderasi); tautan Pemilik Tempat tampil di navbar mulai 1280 px (di bawahnya lewat menu akun). Nomor halaman memakai `resources/views/vendor/pagination/tailwind.blade.php`.

**Tombol Kembali** (`<x-back-link>`, tujuan dihitung `App\Support\BackLink`) tampil otomatis dari layout di setiap halaman kecuali Beranda; di peta Jelajah berupa tombol ikon di samping kotak cari. Tujuannya halaman sebelumnya di situs ini (lengkap dengan filternya). Halaman formulir/aksi (tulis postingan, usulkan, ubah, tambah, masuk, daftar) dilewati sehingga setelah aksi tombol menuju menu sebelum aksi. A → B lalu Kembali ke A tidak memantul ke B lagi, dan tujuan yang diingat di sesi (`back_links`, 40 halaman terakhir) tetap dipakai saat halaman dimuat ulang atau sesudah aksi di halaman yang sama. Tanpa riwayat (tautan langsung, datang dari situs lain) tombol menuju halaman induk: detail tempat ke `/cari`, postingan ke Postingan Komunitas, menu admin ke Panel admin (Laporan Penilaian Tempat bagi Pemilik Tempat ke "Tempat saya"), formulir admin ke daftarnya, halaman lain ke Beranda. Halaman berkolom tengah menyelaraskan tombol lewat `@section('backWidth', 'max-w-…')`.

**Postingan Komunitas** (nama di kode: Kabar Wargi; `/kabar`; menu bawah HP "Komunitas", navbar "Komunitas" di 1024–1279 px dan "Postingan Komunitas" mulai 1280 px; tabel `posts`, `post_photos`, `post_likes`, `post_comments`, `post_reports`, rincian di `ERD.md` bagian 4): linimasa cerita dan foto pengunjung. Pengguna terdaftar menulis kabar (`/kabar/tulis`) dengan 0–5 foto (diunggah satu per satu lewat `POST /foto`, diperkecil di perangkat bila besar, lalu diproses `PhotoService`), cerita ≤ 1.000 karakter dengan tagar, kategori master wajib (Cafe, Kuliner, Wisata, Tempat Nongkrong), dan tautan tempat opsional (kategori lalu mengikuti tempat). Kabar langsung tayang; kartu bisa disukai (termasuk ketuk dua kali pada foto), dikomentari langsung dari linimasa, dibagikan, dan tempatnya disimpan ke Tersimpan. **Tamu hanya membaca**: suka, komentar, laporan, dan menulis terkunci dengan ajakan masuk; di halaman detail tamu hanya melihat 1 komentar terbaru. Filter topik (`?kategori=`), tempat (`?tempat=`), dan "Kabar saya" (`?saya=1`, termasuk yang disembunyikan); muat lanjutan otomatis (cursor). Halaman tempat menampilkan 3 kabar terbaru tentangnya. Postingan Admin bertanda "Warta Resmi". **Pemilik Tempat** terverifikasi dapat melaporkan postingan yang menautkan tempatnya ke Admin (menu kartu "Laporkan ke Admin" atau dasbor Tempat saya; alasan + penjelasan ≥ 10 karakter; `post_reports.from_owner`): postingan tetap tayang sampai Admin menyetujui take down, laporannya tampil paling atas di antrean Admin, dan statusnya (menunggu / disetujui / ditolak) terlihat di dasbor Tempat saya. Laporan (sekali per pengguna per tulisan) diputus Admin di **Laporan Postingan Komunitas** (`/moderasi/kabar`): sembunyikan atau abaikan, sekali untuk semua laporan atas tulisan yang sama, bisa ditayangkan kembali, dan tercatat di audit log. Data demo: `php artisan db:seed --class=KabarDemoSeeder`, hapus dengan `php artisan kabar:hapus-demo`.

**Data dummy presentasi** (`database/seeders/PresentasiDemoSeeder.php`): `php artisan db:seed --class=PresentasiDemoSeeder` mengisi data yang masih kosong untuk keperluan demo: ±220 review dari 8 akun `ulasan-demo-*@example.test` di 56 tempat (lewat `ReviewService`, sehingga rating, Wi-Fi, stopkontak, harga, dan "cocok untuk" diringkas dengan aturan yang sama seperti review asli; minimal 3 suara per tempat), status fasilitas yang masih "belum diketahui", jam buka untuk tempat yang belum punya (filter "Buka sekarang"), dan satu kasus moderasi (review spam dilaporkan 3×). Data asli tidak ditimpa, dan Kopi Progo sengaja dibiarkan untuk demo review langsung. Semua perubahan dicatat di `storage/app/private/presentasi-demo.json`; `php artisan presentasi:hapus-demo` mengembalikannya persis seperti sebelum diisi.

**Jelajah peta** (`/jelajah`): peta penuh dengan pencarian, penyaring kategori, dan kartu tempat terpilih. Hasil pencarian (`/cari`) memakai ubin kategori, kartu hasil, dan peta samping.

**Retensi audit log**: `audit:prune` (terjadwal harian 02.30) menghapus catatan lebih tua dari `audit_retention_days` (90 hari, sekitar 3 bulan); `--dry-run` hanya menghitung.

**Foto resmi tempat** (`place_photos`, maks. 8 per tempat; posisi 1 = sampul) diunggah pemilik terverifikasi atau Admin di editor tempat (bagian "Foto tempat"; `PlacePolicy::managePhotos`). Fotonya melewati pemeriksaan isi berkas, penghapusan EXIF/GPS, kompresi, dan thumbnail yang sama dengan foto review (`PhotoService`), lalu tampil sebagai galeri di halaman tempat, sampul kartu (menggantikan ilustrasi kategori), dan foto pertama di jendela peta. Foto ikut pindah saat `places:merge`, berkasnya dihapus saat foto atau tempat dihapus, dan `places:trim` tidak pernah menghapus tempat yang punya foto resmi.

**Poin, level, dan lencana kontribusi** dihitung dari data yang ada (`ContributionService`, aturan di `config/ulinkabandung.php` bagian `contribution`): usulan DISETUJUI 50 poin, review tayang 10 poin; level Warga Baru (0), Warga Lokal (100), Penjelajah Aktif (500); lencana Penyumbang Pertama, Kurator Lokal, dan Kritikus Aktif. Tampil di halaman Akun dan di halaman konfirmasi usulan terkirim (`/usulan-saya/{id}/terkirim`). Tidak ada tabel poin terpisah, jadi angkanya selalu sama dengan data aslinya.

Aplikasi ini mengikuti dokumen rancangan **PRD / Perancangan / ERD V.4** (31 kebutuhan, 24 flowchart, 22 tabel). Nomor FC-x di
komentar kode merujuk ke flowchart pada dokumen Perancangan.

## Fitur

| Area | Isi | FC |
|---|---|---|
| Cari | kata kunci (ILIKE + trigram), kategori, kecamatan, chip "Cocok untuk" (pasangan → Cafe, nugas → Tempat Nongkrong/taman, keluarga → Kuliner, rombongan → Kuliner dan Wisata; diatur `suitability_categories`, ditambah tempat yang dipilih ≥ 3 pengunjung), "Buka sekarang" (WIB), tampilan daftar atau peta, saran terdekat PostGIS bila kosong | FC-2 |
| Detail tempat | harga (+ label "Perlu diperbarui"), jam buka per hari, galeri foto, fasilitas, info akses Bandung, sumber data, petunjuk arah (Google Maps URLs, tanpa API key) | FC-3 |
| Review | rating satu ketukan, chip, koneksi Wi-Fi (Ngebut/Cukup/Lemot) dan harga mulai dari (opsional; diringkas per tempat dan tampil berikon di kartu, halaman tempat, dan peta), teks, foto (≤ 5), perbarui (versi lama diarsipkan), "Membantu", laporkan, moderasi 3 laporan → kasus 24 jam | FC-4, 5, 7 |
| Akun | login Google (state + PKCE) atau email + kata sandi (daftar mandiri, wajib verifikasi email), pasang/ganti kata sandi, hapus akun (anonimisasi), peran Pengguna (USER), Pemilik Tempat (OWNER), Admin (ADMIN); ikon mata untuk menampilkan/menyembunyikan kata sandi di semua kolom kata sandi | FC-6, 12B, 13 |
| Kontribusi | usulkan tempat (pin peta, cek duplikat: nama sama ≤ 100 m ditolak dan diarahkan ke halaman tempatnya, nama mirip atau nama sama di lokasi lain diberi peringatan), laporan info, klaim pemilik, editor informasi tempat, favorit | FC-8, 9, 10, 3D |
| Admin | panel `/admin` (sidebar + dashboard), CRUD tempat, kategori, kecamatan, fasilitas, pengguna (tambah akun, peran, hapus/anonimkan), audit log, antrean tempat. Hanya Admin yang menyetujui usulan tempat baru, laporan info, dan klaim pemilik | FC-10, 12A, 12B |
| Pemilik Tempat | peran OWNER diberikan otomatis saat Admin menyetujui klaim kepemilikan (Admin tetap Admin). Menu **Tempat saya** (`/pemilik`): ringkasan tempat yang dikelola, semua review tempat itu (saring per tempat dan bintang), dan reviewer teraktif. Review tetap tayang langsung; pemilik memutus laporan review (**Laporan review**) hanya di tempatnya sendiri dan tidak bisa menyetujui usulan tempat. Tombol **Laporkan ke Admin** di tiap review membuka kasus yang hanya diputus Admin (tayang lagi atau disembunyikan); review tetap tayang selama ditinjau agar pemilik tidak bisa menyembunyikan review hanya dengan melapor | FC-7B, 8 |
| Review dihapus | keputusan "Melanggar — hapus review" langsung menghilangkan review dari publik. Di **Tempat saya** review itu tampil berstatus **Dihapus** (tanpa isi) beserta jam info hilang selama 3 jam (`moderation.deleted_notice_hours`), lalu `reviews:purge-deleted` (terjadwal tiap 5 menit) menghapusnya permanen beserta foto, versi, chip, suara, laporan, dan kasusnya. Penjadwal harus berjalan: `php artisan schedule:work` (pengembangan) atau cron `* * * * * php artisan schedule:run` | FC-7B |
| Peninjauan milik sendiri | Admin tidak dapat memutus usulan, laporan, klaim, atau kasus review miliknya sendiri selama ada Admin lain (aturan empat mata). Bila ia satu-satunya peninjau aktif, aturan itu dilonggarkan agar tidak ada yang menggantung selamanya (`User::isSoleReviewer()`). Dashboard admin menghitung persis isi antrean; item milik sendiri yang menunggu peninjau lain ditampilkan terpisah | FC-10 |
| Review saat usul tempat | formulir usulan punya bagian "Review Anda (opsional)": rating, chip "Cocok untuk", koneksi Wi-Fi, harga mulai dari, dan teks. Disimpan di usulan dan baru menjadi review PUBLISHED saat Admin menyetujui usulan; bila ditolak tidak pernah tayang. Pemilik tidak bisa mereview tempatnya sendiri | FC-9 |
| Terdekat (Near Me) | halaman `/terdekat` baru menampilkan tempat setelah pengguna mengizinkan lokasi peramban; tanpa izin hanya ada penjelasan dan tombol "Aktifkan lokasi saya" (pesan khusus bila ditolak, habis waktu, tidak didukung, atau bukan https). Diurutkan jarak PostGIS (`<->` + `ST_DWithin`), jangkauan 1/3/5/10 km, filter kategori dan "Buka sekarang", catatan bila pengguna di luar area layanan. Koordinat hanya lewat query dan tidak disimpan | FC-2 |
| Animasi loading | bar di atas dan spinner muncul saat pindah halaman atau mengirim formulir (`resources/js/loader.js`) | UI |
| Wilayah layanan | usulan tempat boleh di Kota Bandung, Kota Cimahi, seluruh Kabupaten Bandung, dan zona sekitar (≤ 12 km dari batas kota, plus Lembang dan Subang) dengan peringatan kuning; lebih jauh (mis. Garut) ditolak beserta jaraknya | FC-9 |
| Beranda | hero terang dengan pencarian ringkas; baris geser "Populer"; jalan pintas kategori dan kecamatan; peta sebaran di tengah halaman selebar kontainer (judul dan penyaring kategori sejajar tengah); daftar "Rekomendasi" 1/2/3 kolom menurut lebar layar. Kartu memakai warna kategori yang sama dengan titik peta (belum ada foto tempat). Urutan populer: review, rating, kelengkapan data, lalu berputar harian | FC-2 |
| Navigasi HP | bilah navigasi bawah (Jelajah, Peta, Usulkan, Favorit, Akun/Masuk) di layar < 1024 px pada halaman publik; tidak tampil di panel admin | FC-1 |
| Tampilan seluler | responsif untuk HP Android/iPhone dan tablet (diuji pada lebar 360, 390, 430, 768 px: tanpa geser horizontal); menu admin dilipat di layar sempit, tabel admin menyesuaikan kolom, target sentuh minimal 44 px pada layar sentuh, teks antarmuka berbahasa Indonesia | FC-1 |
| Peta beranda | peta sebaran seluruh tempat ACTIVE: titik berdekatan dikelompokkan menjadi gelembung berangka (di browser, tanpa pustaka tambahan), warna per kategori, tombol kategori di atas peta menyaring titik (ketukan pertama = hanya kategori itu, "Semua" mengembalikan), titik diambil dari `/peta/titik` (JSON ringkas, di-cache 5 menit) | FC-2 |
| Data awal | impor OpenStreetMap lewat `php artisan places:import-osm` (idempoten) | FC-11 |

## Pasang di komputer sendiri

Prasyarat: PHP 8.3+ dengan ekstensi `pdo_pgsql`, `gd`, `intl`, `mbstring`, `exif`; Composer; Node.js; PostgreSQL 16+ dengan PostGIS.

```bash
composer install
npm install
cp .env.example .env        # lalu isi DB_* (basis data, pengguna, kata sandi)
php artisan key:generate
npm run build
```

### Basis data

Basis data `ulinkabandung` boleh dibuat dengan salah satu cara:

1. **Migrasi Laravel** (basis data kosong yang sudah punya ekstensi PostGIS dan pg_trgm):
   `php artisan migrate && php artisan db:seed`
2. **Skema SQL dari proyek dokumen** (`database/sql/01_schema.sql`, lalu `02_seed_master.sql`), yang dipakai saat membangun lewat
   DBeaver. Hasilnya identik dengan migrasi (sudah dibandingkan baris per baris dengan `pg_dump`). Bila memilih cara ini dan
   ingin riwayat migrasi Laravel konsisten, jalankan `database/sql/05_baseline_migrations.sql` sekali sebagai pemilik basis data.

Peran aplikasi sebaiknya hanya punya hak DML (`SELECT/INSERT/UPDATE/DELETE`), bukan pemilik tabel.

### Data tempat awal

```bash
php artisan places:import-osm            # ±2.100 tempat dari OpenStreetMap; aman diulang
php artisan places:import-osm --endpoint=https://overpass.kumi.systems/api/interpreter   # mirror bila server utama sibuk
php artisan places:merge 1131 518        # gabungkan tempat ganda #518 ke #1131 (review, favorit, pemilik, jam buka ikut pindah)
php artisan places:trim cafe=200 kuliner=100   # pratinjau pemangkasan per kategori; tambah --force untuk menghapus
```

### Batas unggah foto (php.ini)

Foto HP umumnya 2–12 MB (iPhone 48 MP bisa lebih). Formulir review, Postingan Komunitas, dan foto resmi tempat memperkecil foto di perangkat lebih dulu (sisi terpanjang 2000 px, JPEG 0,86; `resources/js/image-shrink.js`), sehingga yang terkirim biasanya 300 KB–1 MB, lalu server memeriksa dan memperkecilnya lagi ke 1600 px. Sebagai cadangan (peramban lama) dan untuk 8 foto resmi sekaligus, atur PHP di komputer dan server:

```ini
upload_max_filesize = 8M
post_max_size = 40M
memory_limit = 256M   ; memproses foto sampai 40 MP butuh ±160 MB
```

Aturan aplikasi tetap: tiap foto paling besar 5 MB setelah diperkecil.

### Menjalankan

```bash
php artisan serve          # buka http://localhost:8000 (bukan 127.0.0.1, agar login Google cocok)
php artisan schedule:work  # tugas terjadwal: kasus moderasi lewat tenggat (15 menit), bersihkan foto sementara (1 jam)
```

## Login: email + kata sandi dan Google

Ada dua cara masuk: **email + kata sandi** (`/masuk`; daftar mandiri di `/daftar`; kata sandi di-hash; aturan: minimal 10 karakter, huruf besar dan kecil, angka, simbol, tidak sama dengan email; didefinisikan di `Password::defaults()` pada `AppServiceProvider`)
dan **Google**. Satu akun boleh memakai keduanya: email unik, dan akun Google dapat memasang kata sandi di halaman Akun.

**Verifikasi email.** Akun email + kata sandi baru bisa masuk setelah membuka tautan bertanda tangan yang dikirim ke emailnya (berlaku 60 menit; di halaman `/masuk` ada tombol kirim ulang, dibatasi 3 kali per jam per email). Ini mencegah orang mendaftar dengan email milik orang lain. Akun yang belum terverifikasi tidak punya data dan boleh digantikan pendaftar berikutnya dengan email yang sama. Akun Google, akun buatan Admin, dan akun lama otomatis terverifikasi.

**Lupa kata sandi.** Tautan "Lupa kata sandi?" di `/masuk` membuka `/lupa-kata-sandi`. Pengguna mengisi email, lalu menerima tautan `/atur-ulang-kata-sandi/{token}`: berlaku 60 menit, sekali pakai, dan tokennya disimpan sebagai hash di tabel `password_reset_tokens`. Jawabannya selalu sama, baik email terdaftar maupun tidak, supaya orang tidak bisa menebak email mana yang punya akun. Permintaan dibatasi 5 kali per 10 menit. Tautan di email selalu dibangun dari `APP_URL`, bukan dari header Host pengunjung (mencegah *password reset poisoning*); di produksi, `trustHosts` juga menolak Host asing. Membuka tautan membuktikan email milik pengguna, jadi email ikut ditandai terverifikasi. Akun yang sudah dihapus tidak dilayani. Fitur ini butuh SMTP sungguhan; dengan `MAIL_MAILER=log` tautannya hanya tertulis di log.

**Server tanpa email (`EMAIL_DELIVERY=false`).** Sebagian penyedia VPS (termasuk server produksi saat ini) memblokir port email keluar (25, 465, 587, 2525). Isi `EMAIL_DELIVERY=false` di `.env`, lalu jalankan `config:cache`. Akibatnya:
- Halaman Lupa kata sandi tidak menampilkan formulir email. Sebagai gantinya ada **Masuk dengan Google** memakai email yang sama (akun otomatis tertaut, lalu kata sandi baru dibuat di halaman Akun).
- Bila pengguna meminta bantuan langsung, Admin dapat membuat tautan lewat **Panel admin → Pengguna → Buat tautan atur ulang kata sandi**. Tautannya sama dengan tautan email: berlaku 60 menit, sekali pakai, dan token disimpan sebagai hash. Tautan hanya tampil sekali dan diberikan langsung ke pemilik akun (mis. lewat WhatsApp) setelah identitasnya dipastikan. Pembuatan tautan tercatat di audit log (`user.password_reset_link_created`). Tautan tidak bisa dibuat untuk akun ADMIN, supaya satu Admin tidak bisa mengambil alih akun Admin lain. Akun ber-MFA tetap diminta kode setelah kata sandi diganti.
- **Daftar mandiri hanya lewat Google.** Halaman `/daftar` menampilkan tombol Daftar dengan Google saja, dan kiriman formulir daftar email + kata sandi ditolak (403, `RegisterRequest::authorize`). Tanpa email, kepemilikan alamat email tidak bisa dibuktikan; Google sudah memastikannya. Akun email + kata sandi yang sudah ada tetap bisa masuk, dan Admin tetap bisa membuat akun dari Panel admin.

Pengiriman email memakai `MAIL_*` di `.env`. Bawaannya `MAIL_MAILER=log`: email tidak benar-benar terkirim, tautannya hanya tertulis di `storage/logs/laravel.log`. Untuk mengirim sungguhan, isi misalnya (Mailtrap untuk uji, atau SMTP Gmail dengan *App Password*):

```
MAIL_MAILER=smtp
MAIL_HOST=sandbox.smtp.mailtrap.io   # Gmail: smtp.gmail.com
MAIL_PORT=2525                       # Gmail: 587
MAIL_USERNAME=...
MAIL_PASSWORD=...
MAIL_FROM_ADDRESS=noreply@ulinkabandung.test
```

**Mode demo (email dummy):** isi `REQUIRE_EMAIL_VERIFICATION=false` di `.env`. Pendaftar langsung terverifikasi dan masuk tanpa email, dan akun lama yang belum terverifikasi boleh masuk (ditandai terverifikasi). Bawaannya `true`; wajib `true` bila memakai email sungguhan, karena `false` membuat siapa pun dapat mendaftar dengan email milik orang lain.

Selama SMTP belum diatur (dan mode demo mati), akun dapat diverifikasi dari server: `php artisan user:verify email@contoh.com`.
Admin juga dapat membuat akun berperan apa pun dari **Panel admin → Pengguna**. Login Google memakai klien OAuth gratis:

1. Buka <https://console.cloud.google.com/> → buat proyek → **APIs & Services → OAuth consent screen** (External, mode Testing; tambahkan email Anda
   sebagai *Test user*).
2. **Credentials → Create credentials → OAuth client ID → Web application**.
   *Authorized redirect URIs*: `http://localhost:8000/auth/google/callback` (samakan dengan `GOOGLE_REDIRECT_URI`).
3. Salin *Client ID* dan *Client secret* ke `.env`:
   ```
   GOOGLE_CLIENT_ID=...
   GOOGLE_CLIENT_SECRET=...
   GOOGLE_REDIRECT_URI=http://localhost:8000/auth/google/callback
   ```
4. Buka `/masuk`, tekan **Masuk dengan Google**. Akun dibuat otomatis dengan peran USER. Buka aplikasi hanya lewat `http://localhost:8000` (host yang sama dengan `GOOGLE_REDIRECT_URI`); membukanya lewat `127.0.0.1` membuat sesi tidak cocok dan login Google gagal.
   Bila email Google sama dengan akun email + kata sandi yang sudah ada, akun itu otomatis ditautkan ke Google dan kata sandi lamanya dinonaktifkan (email belum diverifikasi saat daftar, sedangkan Google sudah); atur kata sandi baru di halaman Akun bila perlu.

### Verifikasi dua langkah (MFA)

Akun email + kata sandi dapat memasang verifikasi dua langkah di **Akun → Keamanan akun** (`/akun/keamanan`): pindai kode QR dengan aplikasi autentikator (Google Authenticator, Microsoft Authenticator, Authy, dan sejenisnya; gratis), lalu masukkan kode 6 angka. Setelah itu, masuk dengan kata sandi selalu diikuti halaman `/masuk/verifikasi` yang meminta kode dari aplikasi.

- **Wajib hanya untuk ADMIN yang masuk dengan kata sandi**; peran lain (USER, OWNER) boleh memasangnya sendiri. Selama belum dipasang, semua halaman yang butuh login mengarah ke Keamanan akun. Akun yang hanya memakai Google tidak diminta, karena verifikasi dua langkahnya diatur di akun Google.
- **8 kode cadangan** ditampilkan sekali saat MFA dipasang (dan saat dibuat ulang). Masing-masing sekali pakai, untuk masuk bila ponsel hilang. Disimpan sebagai hash.
- Kode yang sama tidak diterima dua kali. Setelah 5 kode salah, akun dikunci 15 menit dan harus mengulang dari kata sandi. Langkah kata sandi kedaluwarsa setelah 5 menit.
- Mematikan MFA atau membuat ulang kode cadangan meminta kata sandi saat ini. ADMIN/OWNER tidak dapat mematikannya.
- Ponsel dan kode cadangan hilang: Admin dapat menekan **Reset MFA** di **Panel admin → Pengguna**, atau dari server: `php artisan user:mfa-reset email@contoh.com`. Semua kejadian tercatat di log audit.
- Kunci MFA dienkripsi dengan `APP_KEY`. Bila `APP_KEY` diganti, isi kunci lama di `APP_PREVIOUS_KEYS`; tanpa itu semua pengguna MFA tidak bisa masuk sampai di-reset.

### ADMIN pertama

Daftar atau masuk sekali (lewat Google atau `/daftar`), lalu jadikan akun Anda ADMIN dari server (Admin berikutnya dibuat atau diatur lewat **Panel admin → Pengguna**):

```bash
php artisan user:role email-anda@gmail.com ADMIN
```

## Wilayah layanan

Pin tempat dinilai dari tabel `districts` (poligon batas), dalam tiga tingkat:

| Tingkat | Contoh | Perlakuan |
|---|---|---|
| `inside` | 30 kecamatan Kota Bandung, Kota Cimahi, Cileunyi, Dayeuhkolot, Bojongsoang, Kabupaten Bandung (kecamatan lainnya) | Diterima |
| `nearby` | Lembang, Subang, Banjaran, Padalarang (zona `Sekitar Bandung Raya`) | Diterima, dengan peringatan kuning |
| `far` | Garut, Cianjur, Jakarta | Ditolak, pesan menyebut jarak ke batas layanan |

- Aturannya di `config/ulinkabandung.php`: `nearby_zone_km` (12), `extra_zones` (Lembang, Subang), `wide_area_codes` (3204).
- Zona `ZONA00001` dibangun otomatis oleh `GeoService::rebuildNearbyZone()` dari kecamatan asli, jadi tidak pernah tumpang tindih dan menyesuaikan diri saat kecamatan ditambah atau dihapus di Panel admin. Zona tidak dapat diubah manual.
- Admin tidak dapat membuat kecamatan yang tumpang tindih (> 5.000 m²) dengan kecamatan lain; sisa kecil dipotong otomatis.
- Batas kecamatan tambahan diambil dari OpenStreetMap (ODbL) dan disimpan di `database/seeders/data/districts_sekitar.json`. OSM tidak memuat batas per kecamatan untuk sebagian besar Kabupaten Bandung, jadi dipakai satu poligon kabupaten (kode BPS 3204). Pasang pada instalasi baru dengan `php artisan db:seed` (atau `--class=SurroundingDistrictSeeder` pada database yang sudah ada; aman diulang).
- Kode BPS `O…` pada Cileunyi, Dayeuhkolot, dan Bojongsoang adalah nomor relasi OSM karena OSM tidak menyimpan kode BPS.
- Pemetaan kategori impor OSM: `amenity=cafe` → Cafe; restoran, fast food, food court → Kuliner; atraksi, museum, viewpoint, kebun binatang, taman hiburan, galeri → Wisata; **taman (`leisure=park`) → Tempat Nongkrong**. Taman yang sudah terlanjur diimpor sebagai Wisata (259 tempat) dipindahkan ke Tempat Nongkrong; daftar id-nya disimpan untuk pengembalian bila perlu.
- `places:import-osm` hanya mengimpor tempat di kecamatan Kota Bandung (kode BPS berawalan `3273`, diatur `osm_import_bps_prefix` di `config/ulinkabandung.php`). Cimahi, Kabupaten Bandung, dan zona sekitar hanya terisi lewat usulan pengguna.
- Impor OSM melewati elemen yang namanya sama dengan tempat lain dalam 30 m (`osm_duplicate_radius_m`; OSM sering memetakan satu tempat sebagai titik dan bangunan) serta elemen yang pernah digabung lewat `places:merge` (`places.osm_aliases`), jadi tempat ganda yang sudah dibersihkan tidak muncul lagi.
- `places:trim` memangkas jumlah tempat per kategori. Tempat dengan data pengguna (review, favorit, koleksi, kabar, pemilik, usulan, laporan, harga, menu, foto resmi) atau bukan dari OSM selalu dipertahankan; sisanya diurutkan dari yang punya jam buka dan alamat, lalu bergiliran per kecamatan agar sebaran peta tetap merata. Titik OSM yang dihapus (lewat `places:trim` atau hapus tempat di panel Admin) dicatat di `osm_exclusions` dan dilewati impor ulang; hapus barisnya untuk mengizinkan titik itu masuk lagi. Pemangkasan 22 Nov 2026: 2.073 → 470 tempat (Cafe 200, Kuliner 100, Tempat Nongkrong 100, Wisata 70).

## Publikasi ke server

Panduan memasang di server Ubuntu (database di Docker, PHP 8.5 + Nginx, HTTPS, queue, cron, backup) beserta file konfigurasinya ada di [`deploy/README.md`](deploy/README.md). File `docker-compose.yml` di akar proyek hanya untuk pengembangan.

## Keamanan

- **Header keamanan** (`App\Http\Middleware\SecurityHeaders`, semua respons): `X-Frame-Options: SAMEORIGIN` dan CSP `frame-ancestors 'self'; base-uri 'self'; form-action 'self'; object-src 'none'` (anti-clickjacking, anti-pembajakan formulir), `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy` (lokasi hanya untuk situs ini; kamera, mikrofon, pembayaran, USB dimatikan), `Cross-Origin-Opener-Policy: same-origin`, HSTS 1 tahun khusus lewat HTTPS, dan `X-Powered-By` (versi PHP) dihapus. CSP tidak membatasi script karena Alpine dan Leaflet membutuhkannya. Di server, set juga `expose_php = Off` di `php.ini`.
- **Hak akses foto** (`MediaController`): foto resmi tempat publik; foto postingan publik selama tayang, sesudah di-*take down* hanya penulis, Admin, dan Pemilik tempat yang dibahas; foto review publik bila foto aktif dari review yang tayang, selain itu (disembunyikan, dimoderasi, versi lama) hanya penulis, Admin, dan Pemilik tempat itu; foto sementara hanya pengunggahnya. Yang tidak berhak mendapat 404. Foto yang bisa diturunkan di-cache 1 jam (`public, max-age=3600`), foto privat `private, no-store`.
- **Jaring pengaman produksi** (`AppServiceProvider::hardenProduction`): `APP_ENV=production` selalu mematikan halaman debug walau `APP_DEBUG=true`; `migrate:fresh`, `db:wipe`, dan sejenisnya ditolak di produksi; bila `APP_URL` https, semua tautan dipaksa https dan cookie sesi otomatis `Secure`.
- **Cache tanpa objek**: `cache.serializable_classes = false` menolak membangkitkan objek dari cache (mencegah *object injection*), jadi data yang di-cache harus berupa array (lihat `PlaceMapController`).
- Data lain yang terkirim ke browser hanya info publik: tidak ada email, id akun, token, atau jalur berkas bukti di halaman maupun JSON; bukti kepemilikan hanya lewat `queue.evidence` (Admin). Rahasia `.env` tidak ikut ke berkas build (hanya `VITE_APP_NAME`), dan build tidak memuat *source map*.
- **Halaman error** (`resources/views/errors`: 403, 404, 419, 429, 500, 503, serta 4xx/5xx umum) berbahasa Indonesia dan berdiri sendiri, tanpa database, sesi, atau Vite, jadi tetap tampil walau database mati. Halaman ini tidak pernah menampilkan pesan exception atau jalur berkas.
- **Kontak pengelola**: isi `CONTACT_EMAIL` di `.env` sebelum publikasi. Alamatnya tampil di Kebijakan Privasi dan Syarat Penggunaan sebagai tempat pertanyaan dan permintaan hapus data (UU PDP). Bila kosong, teksnya kembali ke kalimat umum tanpa alamat.
- Pemeriksaan berkala: `composer audit` dan `npm audit` (keduanya 0 celah per 15 Des 2026). Tes: `SecurityHardeningTest`, `PasswordResetTest`, `LegalAndErrorPagesTest`, `TwoFactorAuthTest`.

## Pengujian

Tes memakai PostgreSQL (PostGIS tidak ada di SQLite) pada basis data khusus yang namanya **berakhiran `test`**; `TestCase` menolak
berjalan di basis data lain agar `migrate:fresh` tidak pernah menyentuh data asli. Buat sekali (sebagai `postgres`):

```sql
CREATE DATABASE ulinkabandung_test OWNER ulinka;
-- sambungkan ke ulinkabandung_test, lalu:
CREATE EXTENSION IF NOT EXISTS postgis;
CREATE EXTENSION IF NOT EXISTS pg_trgm;
```

Setelah memperbarui kode atau me-restore backup lama, jalankan `php artisan migrate` agar kolom kata sandi (migrasi 2026_11_04) dan `email_verified_at` (2026_11_05) ada. Bila `migrate` gagal dengan *must be owner of table users* (tabel `users` dibuat oleh superuser, bukan role aplikasi), jalankan perubahan itu sebagai pemilik tabel, lalu catat di tabel `migrations`.

```bash
php artisan test
```

## Struktur singkat

```
app/Http/Controllers   controller tipis: menerjemahkan HTTP
app/Http/Requests      validasi (FormRequest) dan DTO tervalidasi
app/Policies           otorisasi (ReviewPolicy, PlacePolicy, PlaceSubmissionPolicy, UserPolicy, PostPolicy, PostCommentPolicy)
app/Services           logika bisnis + transaksi (Review, Moderation, PlaceInfo, PlaceSubmission, PlaceReport, PlaceAdmin, Account, UserRole, UserAdmin, MasterDataAdmin, PhotoService, OsmImport, Post untuk Kabar Wargi)
app/Console/Commands   places:import-osm, places:merge, places:trim, user:role, user:verify, photos:purge-staged, audit:prune (+ kabar:hapus-demo di routes/console.php)
database/migrations    15 migrasi (13 dibangkitkan dari 01_schema.sql oleh gen_migrations.ps1 di proyek dokumen; 2026_11_04 menambah login kata sandi, 2026_11_05 verifikasi email)
resources/js           map.js (Leaflet), place.js (halaman tempat & review), editor.js (editor & usulan), kabar.js (Kabar Wargi & toast), preferences.js, drag-scroll.js
config/ulinkabandung.php  angka-angka rancangan (ambang laporan 3, SLA 24 jam, radius 100 m / 5 km, dst.)
```

## Atribusi dan lisensi data

Data tempat awal dan peta © [OpenStreetMap contributors](https://www.openstreetmap.org/copyright) (ODbL); atribusi tampil di peta,
halaman tempat, dan footer. Tile memakai server OSM standar (hanya untuk pemakaian ringan; pakai penyedia tile sendiri bila trafik naik). Tombol di pojok peta mengganti ke tampilan **Satelit** (citra Esri World Imagery, atribusi tampil di peta; pemakaian serius mengharuskan akun Esri), yang baru diunduh saat dipilih.

## Lisensi

Hak Cipta © 2026 Harun Mubarok. Seluruh hak dilindungi. Kode sumber boleh dilihat dan dijalankan untuk penilaian akademik di Universitas Widyatama; menyalin, mengubah, menyebarkan, atau memakainya tanpa izin tertulis tidak diperbolehkan. Lihat [LICENSE](LICENSE). Pustaka pihak ketiga dan data OpenStreetMap tetap mengikuti lisensinya masing-masing.
