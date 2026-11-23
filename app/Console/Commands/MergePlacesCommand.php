<?php

namespace App\Console\Commands;

use App\Exceptions\DomainRuleException;
use App\Models\Place;
use App\Services\PlaceMergeService;
use Illuminate\Console\Command;

/** php artisan places:merge {keep} {duplicates*} — gabungkan tempat ganda ke satu tempat yang dipertahankan. */
class MergePlacesCommand extends Command
{
    protected $signature = 'places:merge {keep : ID tempat yang dipertahankan} {duplicates* : ID tempat kembaran yang digabung lalu dihapus}';

    protected $description = 'Gabungkan tempat ganda: review, favorit, pemilik, jam buka, dll. dipindahkan, lalu kembarannya dihapus';

    public function handle(PlaceMergeService $merger): int
    {
        $keep = Place::find((int) $this->argument('keep'));
        if ($keep === null) {
            $this->error("Tempat #{$this->argument('keep')} tidak ditemukan.");

            return self::FAILURE;
        }

        $failed = 0;
        foreach (array_map('intval', $this->argument('duplicates')) as $id) {
            $dup = Place::find($id);
            if ($dup === null) {
                $this->error("Lewati #$id: tempat tidak ditemukan.");
                $failed++;

                continue;
            }

            try {
                $moved = $merger->merge($keep, $dup);
            } catch (DomainRuleException $e) {
                $this->error("Lewati #$id {$dup->name}: {$e->getMessage()}");
                $failed++;

                continue;
            }

            $detail = collect($moved)->except('dropped')->filter()->map(fn ($n, $k) => "$k $n")->implode(', ');
            $this->info("#$id {$dup->name} digabung ke #{$keep->id} {$keep->name}. Dipindahkan: ".($detail ?: 'tidak ada data').($moved['dropped'] ? "; {$moved['dropped']} baris sudah ada di tujuan" : '').'.');
        }

        $keep->refresh();
        $this->line("Hasil #{$keep->id} {$keep->name}: {$keep->review_count} review, alias OSM ".json_encode($keep->osm_aliases ?? []).'.');

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
