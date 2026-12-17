@extends('layouts.app')

@section('title', 'Kebijakan Privasi')

@section('content')
    @php
        $sections = [
            ['Data yang kami simpan', [
                'Akun: nama, alamat email, foto profil Google (bila masuk dengan Google), kata sandi dalam bentuk hash (bila mendaftar dengan email), peran, dan waktu login terakhir.',
                'Kontribusi: review (rating, teks, Wi-Fi, stopkontak, harga, chip "Cocok untuk"), foto review, usulan tempat, laporan, dan tanda "Membantu".',
                'Pilihan pribadi: tempat tersimpan dan koleksi. Hanya Anda yang dapat melihat koleksi Anda.',
                'Bukti kepemilikan tempat (bila Anda mengklaim tempat). Berkas ini disimpan terpisah dan hanya dapat dibuka Admin untuk verifikasi.',
            ]],
            ['Data yang tidak kami simpan', [
                'Lokasi Anda. Fitur Terdekat memakai lokasi dari peramban hanya untuk menghitung jarak; koordinatnya dibulatkan dan tidak disimpan di server.',
                'Data lokasi (EXIF/GPS) di dalam foto. Foto dikodekan ulang saat diunggah sehingga metadata tersebut terhapus.',
                'Preferensi pop-up "Cari tempat yang cocok". Bila Anda mencentang "Ingat preferensi saya", pilihan disimpan di perangkat Anda (penyimpanan peramban), bukan di server.',
            ]],
            ['Untuk apa data dipakai', [
                'Menampilkan review dan kontribusi Anda kepada pengguna lain (nama dan foto profil tampil bersama review).',
                'Menghitung ringkasan tempat (rating, Wi-Fi, stopkontak, harga) dan poin kontribusi Anda.',
                'Menjaga keamanan dan mencegah penyalahgunaan: catatan audit perubahan penting disimpan 90 hari lalu dihapus otomatis.',
            ]],
            ['Pihak lain yang terlibat', [
                'Google, bila Anda memilih masuk dengan akun Google.',
                'OpenStreetMap, penyedia gambar peta. Peramban Anda mengunduh potongan peta langsung dari server OpenStreetMap.',
                'Esri, penyedia citra satelit, hanya bila Anda memilih tampilan Satelit pada peta.',
                'Kami tidak menjual atau membagikan data pribadi Anda untuk iklan.',
            ]],
            ['Hak Anda', [
                'Melihat dan mengubah review Anda kapan saja.',
                'Menghapus akun dari halaman Akun. Identitas Anda dianonimkan, tempat tersimpan dan koleksi ikut terhapus, dan Anda dapat memilih untuk menghapus seluruh review serta foto sekaligus.',
                config('ulinkabandung.contact_email')
                    ? 'Bertanya, meminta salinan, atau meminta penghapusan data dengan mengirim email ke pengelola di '.config('ulinkabandung.contact_email').'.'
                    : 'Bertanya atau meminta penghapusan data dengan menghubungi pengelola aplikasi.',
            ]],
            ['Cookie', [
                'Kami hanya memakai cookie yang diperlukan agar aplikasi berjalan: cookie sesi login dan cookie keamanan formulir (CSRF). Tidak ada cookie pelacak atau iklan.',
            ]],
        ];
    @endphp
    @include('legal.partials.page', ['heading' => 'Kebijakan Privasi', 'intro' => 'Penjelasan data apa yang disimpan UlinKaBandung, untuk apa, dan bagaimana Anda mengendalikannya. Disusun mengikuti prinsip Undang-Undang Pelindungan Data Pribadi (UU No. 27 Tahun 2022).', 'sections' => $sections, 'other' => ['terms', 'Syarat Penggunaan']])
@endsection
