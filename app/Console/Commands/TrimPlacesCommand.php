<?php

namespace App\Console\Commands;

use App\Exceptions\DomainRuleException;
use App\Services\PlaceTrimService;
use Illuminate\Console\Command;

/** php artisan places:trim cafe=200 kuliner=100 — pangkas jumlah tempat per kategori; tanpa --force hanya menampilkan rencana. */
class TrimPlacesCommand extends Command
{
    protected $signature = 'places:trim
        {targets* : Kategori dan jumlah yang dipertahankan, mis. cafe=200 kuliner=100}
        {--force : Benar-benar menghapus (tanpa ini hanya pratinjau)}';

    protected $description = 'Pangkas tempat per kategori: data pengguna selalu dipertahankan, lalu yang paling lengkap dan merata per kecamatan';

    public function handle(PlaceTrimService $trimmer): int
    {
        $targets = [];
        foreach ($this->argument('targets') as $arg) {
            if (! preg_match('/^([a-z_]+)=(\d+)$/', $arg, $m)) {
                $this->error("Format \"$arg\" salah. Contoh: cafe=200");

                return self::INVALID;
            }
            $targets[$m[1]] = (int) $m[2];
        }

        try {
            $plan = $this->option('force') ? $trimmer->trim($targets) : $trimmer->plan($targets);
        } catch (DomainRuleException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->table(
            ['Kategori', 'Sekarang', 'Target', 'Dipertahankan', 'Dihapus', 'Wajib (data pengguna)', 'Kecamatan (sebelum -> sesudah)'],
            collect($plan)->map(fn ($p, $code) => [
                $code, $p['total'], $targets[$code], $p['keep'], $p['delete'], $p['protected'], $p['districts_before'].' -> '.$p['districts_after'],
            ])->values()->all(),
        );

        $deleted = array_sum(array_column($plan, 'delete'));
        foreach ($plan as $code => $p) {
            if ($p['protected'] > $targets[$code]) {
                $this->warn("$code: {$p['protected']} tempat punya data pengguna, jadi tetap lebih dari target {$targets[$code]}.");
            }
        }

        if ($this->option('force')) {
            $this->info("$deleted tempat dihapus. Titik OSM-nya dicatat di osm_exclusions sehingga impor ulang tidak memasukkannya lagi.");
        } else {
            $this->line("Pratinjau saja: $deleted tempat akan dihapus. Jalankan lagi dengan --force untuk menghapus.");
        }

        return self::SUCCESS;
    }
}
