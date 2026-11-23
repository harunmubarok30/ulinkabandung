<?php

namespace App\Console\Commands;

use App\Services\OsmImportService;
use Illuminate\Console\Command;
use Throwable;

/** FC-11 · php artisan places:import-osm — dijalankan Admin di server; tidak ada rute web. */
class ImportOsmPlacesCommand extends Command
{
    protected $signature = 'places:import-osm {--endpoint= : Alamat Overpass API lain (mis. mirror) bila server utama sibuk}';

    protected $description = 'Impor tempat awal dari OpenStreetMap (Overpass API); idempoten dan tidak menimpa data yang sudah ada';

    public function handle(OsmImportService $import): int
    {
        $this->warn('Data © OpenStreetMap contributors (ODbL). Jalankan paling sering seminggu sekali (fair use Overpass).');

        try {
            $summary = $import->run($this->option('endpoint') ?: null, fn (string $msg) => $this->line($msg));
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->table(['Keterangan', 'Jumlah'], [
            ['Elemen bernama', $summary->named],
            ['Di dalam batas kecamatan', $summary->insideCity],
            ['Ditambahkan (baru)', $summary->added],
            ['Sudah ada (tidak ditimpa)', $summary->alreadyExisting],
            ['Dilewati: tempat ganda (nama sama < '.config('ulinkabandung.osm_duplicate_radius_m').' m / pernah digabung)', $summary->skippedDuplicate],
            ['Dilewati: sengaja dihapus (osm_exclusions)', $summary->skippedExcluded],
            ['Dilewati: di luar wilayah layanan', $summary->skippedOutside],
            ['Dilewati: tanpa nama/koordinat', $summary->skippedNoName],
            ['Baris fasilitas baru', $summary->facilityRows],
            ['Baris jam buka baru', $summary->hourRows],
        ]);

        return self::SUCCESS;
    }
}
