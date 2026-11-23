@extends('layouts.app')

@section('title', 'Syarat Penggunaan')

@section('content')
    @php
        $sections = [
            ['Tentang layanan', [
                'UlinKaBandung adalah panduan tempat main di Bandung yang dibangun bersama warga. Informasi tempat berasal dari OpenStreetMap, usulan pengguna, pemilik tempat terverifikasi, dan Admin.',
                'Jam buka, harga, dan fasilitas dapat berubah sewaktu-waktu. Periksa kembali kepada tempat yang bersangkutan sebelum berkunjung.',
            ]],
            ['Akun', [
                'Satu orang sebaiknya memakai satu akun. Anda bertanggung jawab atas aktivitas di akun Anda dan menjaga kerahasiaan kata sandi.',
                'Akun yang melanggar syarat ini dapat dihapus oleh Admin.',
            ]],
            ['Review dan foto', [
                'Tulis review berdasarkan pengalaman pribadi yang sesungguhnya, secara objektif dan sopan. Satu review per tempat; mengirim lagi memperbarui review Anda.',
                'Dilarang: ujaran kebencian, SARA, pelecehan, informasi pribadi orang lain, promosi atau spam, serta review palsu (termasuk dari pemilik tempat untuk tempatnya sendiri).',
                'Unggah hanya foto yang Anda ambil sendiri atau berhak Anda bagikan. Dengan mengunggah, Anda mengizinkan foto ditampilkan di UlinKaBandung.',
                'Review yang dilaporkan dapat ditinjau Admin dan disembunyikan bila melanggar.',
            ]],
            ['Usulan tempat dan klaim pemilik', [
                'Usulan tempat ditinjau Admin sebelum tayang dan dapat ditolak bila tidak sesuai, misalnya lokasi di luar area layanan atau tempat ganda.',
                'Klaim pemilik harus disertai bukti kepemilikan yang sah. Klaim palsu akan ditolak dan dapat menyebabkan akun dihapus.',
            ]],
            ['Batasan tanggung jawab', [
                'Review mencerminkan pendapat penulisnya, bukan pendapat pengelola UlinKaBandung.',
                'Kami berupaya menjaga data tetap akurat, tetapi tidak menjamin seluruh informasi selalu benar dan terbaru.',
            ]],
            ['Perubahan syarat', [
                'Syarat ini dapat diperbarui. Perubahan penting akan diberitahukan melalui aplikasi.',
            ]],
        ];
    @endphp
    @include('legal.partials.page', ['heading' => 'Syarat Penggunaan', 'intro' => 'Aturan memakai UlinKaBandung supaya informasi tetap jujur dan bermanfaat bagi semua warga.', 'sections' => $sections, 'other' => ['privacy', 'Kebijakan Privasi']])
@endsection
