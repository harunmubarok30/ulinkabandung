<?php

use App\Jobs\CheckModerationSlaJob;
use Database\Seeders\KabarDemoSeeder;
use Database\Seeders\PresentasiDemoSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

// Kabar Wargi: hapus akun demo (kabar-demo-*@example.test) beserta postingan, foto, suka, dan komentarnya.
Artisan::command('kabar:hapus-demo', function (): void {
    $removed = KabarDemoSeeder::remove();
    $this->info($removed > 0 ? "{$removed} akun demo Kabar Wargi beserta isinya sudah dihapus." : 'Tidak ada data demo Kabar Wargi.');
})->purpose('Menghapus data demo Kabar Wargi (akun demo dan postingannya)');

// Presentasi: kembalikan data dummy (review demo, status fasilitas, jam buka, kasus moderasi) persis seperti sebelumnya.
Artisan::command('presentasi:hapus-demo', function (): void {
    $removed = PresentasiDemoSeeder::remove();
    $this->info($removed > 0 ? "Data dummy presentasi dihapus ({$removed} akun demo); fasilitas dan jam buka dikembalikan." : 'Tidak ada data dummy presentasi.');
})->purpose('Menghapus data dummy presentasi dan mengembalikan data seperti sebelumnya');

// FC-7B · tandai kasus moderasi yang melewati tenggat 24 jam.
Schedule::job(new CheckModerationSlaJob)->everyFifteenMinutes();

// FC-5 · bersihkan unggahan foto sementara yang tidak pernah ditautkan ke review.
Schedule::command('photos:purge-staged')->hourly();

// Review yang dihapus moderasi: dihapus permanen setelah masa informasi "Dihapus" (3 jam) berakhir.
Schedule::command('reviews:purge-deleted')->everyFiveMinutes()->withoutOverlapping();

// Catatan audit disimpan 3 bulan (audit_retention_days), lalu dihapus supaya tabel tidak terus membesar.
Schedule::command('audit:prune')->dailyAt('02:30')->withoutOverlapping();
