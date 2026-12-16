@extends('layouts.app')

@section('title', 'Bantuan & FAQ')

@section('backWidth', 'max-w-5xl')

@section('content')
    @php
        $points = config('ulinkabandung.contribution.points');
        $steps = [
            ['🔎', 'Cari atau jelajah', 'Ketik nama tempat di Beranda, pilih kategori, atau buka Jelajah untuk melihat peta. Tombol "Bantu pilihkan tempat" menyaring sesuai suasana yang Anda mau.', route('home'), 'Mulai mencari'],
            ['📍', 'Cek detail sebelum berangkat', 'Halaman tempat memuat jam buka hari ini, harga mulai dari, kecepatan Wi-Fi, fasilitas, foto, dan review pengunjung, plus tombol petunjuk arah.', route('explore'), 'Buka peta'],
            ['🔖', 'Simpan dan kelompokkan', 'Masuk, lalu tekan "Simpan favorit" di halaman tempat. Tempat tersimpan bisa dikelompokkan ke koleksi, misalnya "Kopi untuk nugas".', route('favorites.index'), 'Lihat tersimpan'],
            ['⭐', 'Tulis review', 'Setelah berkunjung, beri bintang dan ceritakan pengalaman Anda. Satu review per tempat; mengirim lagi akan memperbarui review Anda.', route('search'), 'Cari tempat'],
            ['➕', 'Usulkan tempat baru', 'Belum ada tempat favorit Anda? Usulkan lewat formulir. Admin memeriksa usulan sebelum tayang di peta.', route('submissions.create'), 'Usulkan tempat'],
        ];
        $faqs = [
            'Memakai aplikasi' => [
                ['Apakah saya harus punya akun?', 'Tidak untuk mencari, melihat peta, dan membaca review. Akun dibutuhkan untuk menyimpan tempat, membuat koleksi, menulis review, dan mengusulkan tempat. Anda bisa masuk dengan Google atau mendaftar dengan email dan kata sandi.'],
                ['Bagaimana cara menemukan tempat terdekat?', 'Buka menu Terdekat lalu izinkan lokasi di peramban. Lokasi hanya dipakai untuk menghitung jarak dan tidak disimpan di server. Jangkauan bisa diatur dari 1 km sampai 10 km.'],
                ['Apa arti "Buka sekarang" dan jam buka?', 'Status buka dihitung dari jam buka yang tercatat untuk hari ini dengan waktu Bandung (WIB). Jika jam buka belum diisi, status tidak ditampilkan.'],
                ['Dari mana data tempat berasal?', 'Data awal berasal dari OpenStreetMap, lalu dilengkapi oleh usulan warga, pemilik tempat terverifikasi, dan Admin. Harga dan kecepatan Wi-Fi diringkas dari review pengunjung.'],
                ['Preferensi di pop-up disimpan di mana?', 'Jika Anda mencentang "Ingat preferensi saya", pilihan disimpan di perangkat ini saja (penyimpanan peramban), tidak dikirim ke server. Anda bisa mengubahnya kapan saja lewat tombol "Atur preferensi".'],
            ],
            'Review dan kontribusi' => [
                ['Berapa review yang bisa saya tulis untuk satu tempat?', 'Satu review per tempat. Jika Anda mengirim lagi, review lama diperbarui dan versi sebelumnya tetap tersimpan sebagai riwayat.'],
                ['Apa aturan teks dan foto review?', 'Teks boleh kosong, atau 4 karakter sampai 200 kata. Foto maksimal 5 per review, format JPG, PNG, atau WEBP. Foto besar dari HP (mis. iPhone 3–12 MB) diperkecil otomatis sebelum diunggah agar cepat dan hemat kuota; setelah diperkecil, tiap foto paling besar 5 MB. Data lokasi di dalam foto dihapus otomatis.'],
                ['Bagaimana poin kontribusi dihitung?', 'Setiap usulan tempat yang disetujui bernilai '.$points['submission_approved'].' poin dan setiap review yang tayang bernilai '.$points['review_published'].' poin. Poin menentukan level dan lencana Anda di halaman Akun.'],
                ['Berapa lama usulan tempat ditinjau?', 'Target tinjauan paling lama 3 hari. Anda bisa memantau statusnya di menu Usulan saya. Maksimal '.config('ulinkabandung.max_pending_submissions').' usulan menunggu tinjauan dalam satu waktu.'],
                ['Bagaimana jika ada review yang tidak pantas?', 'Tekan "Laporkan" pada review tersebut dan pilih alasannya. Admin meninjau laporan; review yang melanggar disembunyikan dari publik.'],
            ],
            'Pemilik tempat dan akun' => [
                ['Saya pemilik tempat. Bagaimana cara mengelolanya?', 'Buka halaman tempat Anda, tekan "Saya pemilik tempat ini", lalu lampirkan bukti kepemilikan (PDF, JPG, atau PNG, maks. 5 MB). Setelah diverifikasi Admin, Anda bisa memperbarui info, jam buka, menu, dan foto resmi tempat.'],
                ['Bagaimana cara menghapus akun?', 'Buka halaman Akun lalu pilih hapus akun. Identitas Anda dianonimkan dan tempat tersimpan serta koleksi ikut terhapus. Anda bisa memilih untuk menghapus review sekaligus.'],
                ['Saya menemukan info tempat yang salah.', 'Gunakan tombol "Laporkan info" di halaman tempat. Admin atau pemilik tempat akan memperbaikinya.'],
            ],
        ];
    @endphp
    <div class="mx-auto flex max-w-5xl flex-col gap-8">
        <section class="rounded-3xl border border-line/40 bg-gradient-to-br from-amber-50/90 via-surface to-orange-50/60 p-6 shadow-sm md:p-10">
            <span class="inline-flex rounded-full bg-amber-100 px-3 py-1 text-[11px] font-bold uppercase tracking-wider text-brand-container">Panduan pengguna baru</span>
            <h1 class="mt-3 font-heading text-2xl font-extrabold md:text-4xl">Bantuan &amp; FAQ</h1>
            <p class="mt-2 max-w-2xl text-sm leading-relaxed text-ink-soft md:text-base">Cara cepat memakai UlinKaBandung untuk menemukan kafe, kuliner, dan tempat wisata di Bandung, beserta jawaban pertanyaan yang sering diajukan.</p>
            <div class="mt-5 flex flex-wrap gap-2">
                <button type="button" x-data @click="$dispatch('open-preferences')" class="inline-flex min-h-11 items-center gap-2 rounded-xl bg-brand px-4 text-sm font-bold text-white shadow-sm hover:bg-brand-strong"><span aria-hidden="true">✦</span> Bantu pilihkan tempat</button>
                @guest
                    <a href="{{ route('register') }}" class="inline-flex min-h-11 items-center rounded-xl border border-line/70 bg-white px-4 text-sm font-semibold hover:bg-surface-low">Daftar akun gratis</a>
                @endguest
            </div>
        </section>

        <section aria-labelledby="judul-panduan">
            <h2 id="judul-panduan" class="mb-4 text-xl font-bold md:text-2xl">Panduan singkat</h2>
            <ol class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($steps as $i => [$icon, $title, $body, $url, $cta])
                    <li class="flex flex-col gap-2 rounded-2xl border border-line/40 bg-white p-5 shadow-2xs">
                        <div class="flex items-center gap-3">
                            <span class="flex size-11 items-center justify-center rounded-xl bg-brand-soft text-xl" aria-hidden="true">{{ $icon }}</span>
                            <span class="text-[11px] font-bold uppercase tracking-wider text-ink-muted">Langkah {{ $i + 1 }}</span>
                        </div>
                        <h3 class="text-base font-bold">{{ $title }}</h3>
                        <p class="flex-1 text-sm leading-relaxed text-ink-soft">{{ $body }}</p>
                        <a href="{{ $url }}" class="inline-flex min-h-10 items-center text-sm font-semibold text-brand hover:underline">{{ $cta }} &rarr;</a>
                    </li>
                @endforeach
            </ol>
        </section>

        <section aria-labelledby="judul-faq" class="flex flex-col gap-5">
            <h2 id="judul-faq" class="text-xl font-bold md:text-2xl">Pertanyaan yang sering diajukan</h2>
            @foreach ($faqs as $group => $items)
                <div>
                    <h3 class="mb-2 text-[11px] font-bold uppercase tracking-wider text-ink-muted">{{ $group }}</h3>
                    <div class="divide-y divide-line/30 overflow-hidden rounded-2xl border border-line/40 bg-white shadow-2xs">
                        @foreach ($items as [$question, $answer])
                            <details class="group">
                                <summary class="flex min-h-14 cursor-pointer list-none items-center justify-between gap-3 px-5 py-3 text-sm font-semibold hover:bg-surface-low [&::-webkit-details-marker]:hidden">
                                    {{ $question }}
                                    <span class="shrink-0 text-brand transition-transform group-open:rotate-45" aria-hidden="true">+</span>
                                </summary>
                                <p class="px-5 pb-4 text-sm leading-relaxed text-ink-soft">{{ $answer }}</p>
                            </details>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </section>

        <section class="flex flex-col items-start justify-between gap-3 rounded-2xl bg-open-soft/70 p-5 sm:flex-row sm:items-center">
            <div>
                <p class="font-bold text-open">Masih ada pertanyaan?</p>
                <p class="text-sm text-ink-soft">Tempat yang Anda cari belum ada? Bantu warga lain dengan mengusulkannya.</p>
            </div>
            <a href="{{ route('submissions.create') }}" class="inline-flex min-h-11 items-center rounded-xl bg-open px-4 text-sm font-bold text-white hover:opacity-90">Usulkan tempat</a>
        </section>
    </div>

    @include('places.partials.preference-popup', ['autoOpen' => false, 'categories' => \App\Models\Category::orderBy('id')->get()])
@endsection
