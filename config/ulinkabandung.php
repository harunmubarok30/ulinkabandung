<?php

return [

    /*
    | Penyimpanan berkas (Perancangan 5.x). Lokal memakai disk Laravel; produksi cukup mengganti ke disk S3-compatible
    | di wilayah Indonesia (K18) lewat .env tanpa mengubah kode.
    */
    // Server dapat mengirim email (SMTP terbuka dan diatur). Isi EMAIL_DELIVERY=false bila penyedia server memblokir port
    // email: Lupa kata sandi menampilkan jalan lain (Masuk dengan Google atau tautan dari Admin) dan verifikasi email mati.
    'email_delivery' => (bool) env('EMAIL_DELIVERY', true),

    // Wajib verifikasi email bagi akun email + kata sandi. Bawaan true. Isi REQUIRE_EMAIL_VERIFICATION=false di .env
    // hanya untuk demo: pendaftar langsung terverifikasi dan masuk. Wajib true bila memakai email sungguhan.
    // Tanpa pengiriman email (EMAIL_DELIVERY=false) verifikasi tidak mungkin, jadi ikut mati.
    'require_email_verification' => (bool) env('EMAIL_DELIVERY', true) && (bool) env('REQUIRE_EMAIL_VERIFICATION', true),

    // Email pengelola untuk pertanyaan dan permintaan data pribadi (UU PDP), tampil di Kebijakan Privasi dan Syarat Penggunaan.
    'contact_email' => env('CONTACT_EMAIL') ?: null,

    'photo_disk' => env('PHOTO_DISK', 'public'),
    'evidence_disk' => env('EVIDENCE_DISK', 'local'),

    // Berkas unggahan sementara yang tidak ditautkan ke review dibersihkan setelah ini (FC-5).
    'staged_photo_ttl_hours' => 24,

    // Moderasi review (FC-7A/7B): laporan unik yang membuka kasus, dan batas waktu tinjauan (SLA).
    'moderation' => [
        'report_threshold' => 3,
        'sla_hours' => 24,
        // Review yang dihapus moderasi tampil berstatus "Dihapus" di menu pemilik selama sekian jam, lalu dihapus permanen.
        'deleted_notice_hours' => 3,
    ],

    // Overpass API untuk impor OSM (FC-11). Gratis; patuhi fair use (impor paling sering seminggu sekali).
    'overpass_url' => env('OVERPASS_URL', 'https://overpass-api.de/api/interpreter'),
    // Jeda bertahap (ms) antar percobaan; setelah 3 kali gagal impor dihentikan dan data lama tidak berubah.
    'overpass_retry_ms' => [3000, 10000, 30000],

    // Batas kontribusi (FC-9)
    'max_pending_submissions' => 5,

    // Masa simpan catatan audit (hari); yang lebih tua dihapus harian oleh audit:prune.
    'audit_retention_days' => 90,

    // Jumlah koleksi pribadi maksimal per pengguna.
    'max_collections' => 20,

    // Foto resmi tempat (sampul + galeri) per tempat
    'max_place_photos' => 8,

    // Poin kontribusi, dihitung dari data yang ada (tidak disimpan terpisah): usulan DISETUJUI dan review yang sedang tayang.
    'contribution' => [
        'points' => ['submission_approved' => 50, 'review_published' => 10],
        // [batas poin minimum, nama level]; level 1 selalu mulai dari 0.
        'levels' => [[0, 'Warga Baru'], [100, 'Warga Lokal'], [500, 'Penjelajah Aktif']],
        // Lencana: kode => [nama, kunci hitungan (approved|reviews), minimum]
        'badges' => [
            'penyumbang-pertama' => ['Penyumbang Pertama', 'approved', 1],
            'kurator-lokal' => ['Kurator Lokal', 'approved', 3],
            'kritikus-aktif' => ['Kritikus Aktif', 'reviews', 5],
        ],
    ],

    // Zona sekitar: tempat di luar semua kecamatan terdaftar tetapi masih dalam jarak ini dari batas kecamatan terdekat
    // (mis. Lembang, Banjaran, Soreang, Padalarang) boleh diusulkan dengan peringatan. Lebih jauh (mis. Garut) ditolak.
    // Zona disimpan sebagai satu baris `districts` (kode di bawah) yang dihitung ulang otomatis; tidak pernah tumpang tindih.
    'nearby_zone_km' => 12,
    // Wilayah luas yang boleh diusulkan seluruhnya (mis. Kabupaten Bandung, kode BPS 3204) tetapi tidak dipakai sebagai
    // sumber cincin 12 km, supaya daerah tetangganya yang jauh (mis. Garut) tetap ditolak.
    'wide_area_codes' => ['3204'],
    // Area tambahan yang lebih jauh dari cincin di atas tetapi tetap boleh: lingkaran di sekitar titik pusat.
    'extra_zones' => [
        ['name' => 'Lembang', 'lat' => -6.8120, 'lng' => 107.6180, 'radius_km' => 12],
        ['name' => 'Subang', 'lat' => -6.5693, 'lng' => 107.7608, 'radius_km' => 10],
    ],
    // Impor OSM hanya untuk kecamatan dengan kode BPS berawalan ini (Kota Bandung), bukan Cimahi, Kab. Bandung, atau zona sekitar.
    'osm_import_bps_prefix' => '3273',
    // Impor OSM melewati elemen baru yang namanya sama dengan tempat lain dalam jarak ini (OSM sering memetakan satu
    // tempat dua kali: sebagai titik dan sebagai bangunan), juga elemen yang pernah digabung (places.osm_aliases).
    'osm_duplicate_radius_m' => 30,
    'nearby_zone_code' => 'ZONA00001',
    'nearby_zone_name' => 'Sekitar Bandung Raya',

    // Titik acuan pusat Kota Bandung dan radius saran terdekat (FC-2).
    'city_center' => ['lat' => -6.9175, 'lng' => 107.6191],
    'nearby_radius_m' => 5000,

    // Halaman "Terdekat" (butuh izin lokasi): pilihan jangkauan dalam meter dan bawaannya.
    'nearby_page_radii_m' => [1000, 3000, 5000, 10000],
    'nearby_page_default_radius_m' => 3000,
    // Cek duplikat saat mengusulkan: nama mirip (≥ similarity) dalam radius ini menjadi peringatan.
    'duplicate_radius_m' => 100,
    'duplicate_similarity' => 0.4,
    // Nama (hampir) sama persis: dalam radius di atas usulan ditolak (tempatnya sudah ada); di lokasi lain hanya
    // peringatan "pastikan pin benar, atau ini cabang lain".
    'duplicate_same_name_similarity' => 0.9,

    // Chip "Cocok untuk" tampil bila dipilih minimal sekian review PUBLISHED (FC-3B).
    'suitability_min_votes' => 3,

    // Filter "Cocok untuk" juga menyertakan tempat dari kategori ini (kode kategori), supaya hasilnya
    // masuk akal sejak awal: pasangan → cafe, nugas → taman, keluarga → rumah makan, rombongan → rumah makan & wisata.
    // Tempat di luar kategori ini tetap muncul bila pengunjung memberi suara minimal `suitability_min_votes`.
    'suitability_categories' => [
        'PASANGAN' => ['cafe'],
        'NUGAS' => ['nongkrong'],
        'KELUARGA' => ['kuliner'],
        'ROMBONGAN' => ['kuliner', 'wisata'],
    ],

    // Label "Perlu diperbarui" pada harga yang lebih tua dari sekian hari (FC-3A).
    'price_stale_days' => 90,
];
