<?php

namespace App\Console\Commands;

use App\Services\PhotoService;
use Illuminate\Console\Command;

/** FC-5 · pengganti aturan lifecycle storage: hapus unggahan sementara yang tidak pernah ditautkan (> 24 jam). */
class PurgeStagedPhotosCommand extends Command
{
    protected $signature = 'photos:purge-staged';

    protected $description = 'Menghapus foto sementara yang tidak ditautkan ke review dalam 24 jam';

    public function handle(PhotoService $photos): int
    {
        $this->info($photos->purgeStaged().' berkas sementara dihapus.');

        return self::SUCCESS;
    }
}
