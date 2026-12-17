<?php

namespace Database\Seeders;

use App\Enums\PlaceStatus;
use App\Models\Category;
use App\Models\Place;
use App\Models\User;
use App\Services\PhotoService;
use App\Services\PostService;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Data demo Kabar Wargi: 4 akun demo (@example.test, kata sandi acak sehingga tidak bisa dipakai masuk) dan
 * 10 postingan berfoto dari desain Stitch (database/seeders/kabar/*.jpg) yang menautkan tempat dan kategori nyata,
 * lengkap dengan suka dan komentar. Aman dijalankan ulang: data demo lama dihapus lebih dulu.
 *
 * Pasang:  php artisan db:seed --class=KabarDemoSeeder
 * Hapus:   php artisan kabar:hapus-demo
 */
class KabarDemoSeeder extends Seeder
{
    public const EMAIL_PATTERN = 'kabar-demo-%@example.test';

    private const USERS = [
        'rina' => 'Rina Anggraeni',
        'dadan' => 'Dadan Permana',
        'sinta' => 'Sinta Maharani',
        'bagas' => 'Bagas Pratama',
    ];

    /** [penulis, slug tempat|null, kategori bila tanpa tempat, foto, jam yang lalu, cerita, penyuka, komentar [penulis, isi]] */
    private const POSTS = [
        ['rina', 'kopi-progo-n4320715786', null, ['progo-fasad', 'sourdough', 'papan-menu'], 3,
            "Pojok terbaik buat nugas pagi di kawasan Progo. Roti sourdough-nya masih hangat dari oven, kopi seduh manualnya pakai biji Gunung Puntang. Stopkontak ada di hampir setiap meja dan suasananya teduh di bawah pepohonan rindang.\n\nDatang sebelum jam 10 biar kebagian meja dekat jendela! #KopiBandung #NugasDiBandung",
            ['dadan', 'sinta', 'bagas'], [['dadan', 'Setuju, sourdough-nya juara! Parkir motor gampang juga.'], ['sinta', 'Masuk daftar akhir pekan ini, makasih infonya 🙌']]],
        ['dadan', 'kawasan-jalan-braga-w1381663440', null, ['braga'], 7,
            'Sore di Braga selalu punya cerita. Trotoarnya makin nyaman buat jalan kaki, lampu-lampu antiknya mulai menyala jam setengah enam. Banyak kafe baru di sepanjang jalan, tapi tetap ramah kantong kalau mau sekadar jalan-jalan. #WisataBandung',
            ['rina', 'sinta'], [['bagas', 'Jangan lupa mampir ke toko buku bekas di ujung jalan!']]],
        ['sinta', 'alun-alun-pinus-w413681134', null, ['taman-pinus', 'teh-hangat'], 20,
            'Piknik kecil di bawah pohon pinus, bawa teh hangat sendiri. Udaranya sejuk dan cocok buat keluarga, anak-anak bisa lari-lari bebas. Tempat sampah tersedia, jadi yuk sama-sama jaga kebersihannya. #NongkrongBandung',
            ['rina', 'dadan', 'bagas'], [['rina', 'Spot foto keluarga yang adem banget.'], ['dadan', 'Ada musala dekat pintu masuk?'], ['sinta', 'Ada, di sebelah kiri parkiran mobil.']]],
        ['bagas', null, 'wisata', ['kebun-teh-kabut'], 28,
            "Akhir pekan kabur sebentar ke kebun teh di Bandung Selatan. Kabut paginya turun tipis-tipis, suhu sekitar 16°C. Jalannya sudah mulus dari arah Banjaran.\n\nTips: berangkat sebelum subuh biar dapat matahari terbit, dan bawa jaket tebal. #WisataBandung #HiddenGemBDG",
            ['rina', 'sinta'], [['sinta', 'Indah banget! Berapa lama perjalanan dari kota?'], ['bagas', 'Sekitar 1,5 jam kalau berangkat subuh, Teh.']]],
        ['rina', null, 'kuliner', ['cuanki'], 36,
            'Hujan sore + semangkuk cuanki panas = kombinasi paling Bandung. Kuahnya gurih, tahu dan batagornya masih renyah. Seporsi lengkap sekitar Rp15 ribuan. #KulinerBandung',
            ['dadan', 'bagas', 'sinta'], [['dadan', 'Ini yang paling dicari kalau lagi dingin begini.']]],
        ['dadan', '372-kopi-w377302805', null, ['kafe-jendela'], 50,
            'Kerja dari kafe hari ini. Jendelanya besar jadi cahaya alami masuk, Wi-Fi stabil buat rapat daring. Espreso-nya kuat, cocok buat yang butuh fokus. Ramai jam makan siang, enaknya datang pagi. #NugasDiBandung #KopiBandung',
            ['rina'], []],
        ['sinta', 'roti-gempol-kopi-anjis-n4143048396', null, ['bar-espreso'], 70,
            'Sarapan santai di teras. Rotinya lembut, kopinya pas, dan pelayannya ramah. Ada kursi luar ruangan buat yang suka udara segar. #KopiBandung',
            ['bagas', 'dadan'], [['rina', 'Roti bakar srikayanya wajib dicoba!']]],
        ['bagas', 'taman-asia-africa-n9938653539', null, ['asia-afrika'], 96,
            'Jalan pagi di sekitar kawasan Asia Afrika. Bangunan lamanya cantik buat difoto, bangku tamannya bersih. Cocok buat yang cari tempat nongkrong gratis di tengah kota. #NongkrongBandung',
            ['sinta'], []],
        ['rina', 'alun-alun-kota-bandung-w87148716', null, [], 120,
            'Info buat yang mau ke Alun-Alun malam minggu: area rumput sintetis ramai banget mulai jam 7 malam. Parkir motor paling dekat ada di basement masjid, tarifnya terjangkau. Bawa alas duduk sendiri kalau mau lesehan. #NongkrongBandung',
            ['dadan', 'sinta', 'bagas'], [['bagas', 'Makasih infonya, berguna banget buat yang baru pertama ke sana.']]],
        ['dadan', 'dago-car-free-day-n6149684552', null, [], 140,
            'Pengingat: Car Free Day Dago setiap Minggu pagi sampai jam 10. Banyak jajanan dan komunitas olahraga. Kendaraan bisa parkir di jalan-jalan samping, lalu lanjut jalan kaki. #WisataBandung',
            ['rina', 'bagas'], [['sinta', 'Siap, minggu ini mau ajak keluarga.']]],
    ];

    public function run(PhotoService $photos, PostService $posts): void
    {
        self::remove();

        $users = [];
        foreach (self::USERS as $key => $name) {
            $users[$key] = User::forceCreate([
                'name' => $name,
                'email' => str_replace('%', $key, self::EMAIL_PATTERN),
                'password' => Hash::make(Str::random(40)),
                'email_verified_at' => now(),
                'submissions_seen_at' => now(),
            ]);
        }

        $created = 0;
        foreach (self::POSTS as [$author, $slug, $categoryCode, $files, $hoursAgo, $body, $likers, $comments]) {
            $place = $slug ? Place::where('slug', $slug)->where('status', PlaceStatus::ACTIVE->value)->first() : null;
            if ($slug && ! $place) {
                $this->command?->warn("Tempat {$slug} tidak ditemukan; postingan dibuat tanpa tautan tempat.");
            }
            $category = $place ? null : ($categoryCode ?? Category::orderBy('id')->value('code'));

            $tokens = [];
            foreach ($files as $file) {
                $path = database_path("seeders/kabar/{$file}.jpg");
                if (is_file($path)) {
                    $tokens[] = $photos->stage($users[$author], new UploadedFile($path, "{$file}.jpg", 'image/jpeg', null, true))['token'];
                }
            }

            $post = $posts->create($users[$author], $body, $category ?? $place?->category?->code, $place?->slug, $tokens);
            $at = now()->subHours($hoursAgo);
            DB::table('posts')->where('id', $post->id)->update(['created_at' => $at, 'updated_at' => $at]);

            foreach ($likers as $i => $liker) {
                DB::table('post_likes')->insert(['post_id' => $post->id, 'user_id' => $users[$liker]->id, 'created_at' => $at->copy()->addMinutes(15 + $i * 20)]);
            }
            foreach ($comments as $i => [$commenter, $text]) {
                DB::table('post_comments')->insert([
                    'post_id' => $post->id, 'user_id' => $users[$commenter]->id, 'body' => $text,
                    'status' => 'PUBLISHED', 'created_at' => $at->copy()->addMinutes(30 + $i * 25),
                ]);
            }
            $created++;
        }

        $this->command?->info("Kabar Wargi demo: {$created} postingan dari ".count($users).' akun demo.');
    }

    /** Menghapus akun demo beserta postingan, foto, suka, komentar, dan laporannya (ON DELETE CASCADE). */
    public static function remove(): int
    {
        $userIds = DB::table('users')->where('email', 'like', self::EMAIL_PATTERN)->pluck('id');
        if ($userIds->isEmpty()) {
            return 0;
        }

        $paths = DB::table('post_photos')->join('posts', 'posts.id', '=', 'post_photos.post_id')
            ->whereIn('posts.user_id', $userIds)->pluck('post_photos.storage_path');
        $disk = Storage::disk(config('ulinkabandung.photo_disk'));
        foreach ($paths as $path) {
            $disk->delete([$path, $path.'.thumb.jpg']);
        }

        DB::table('users')->whereIn('id', $userIds)->delete();

        return $userIds->count();
    }
}
