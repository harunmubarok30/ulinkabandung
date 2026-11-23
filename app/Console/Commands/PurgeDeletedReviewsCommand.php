<?php

namespace App\Console\Commands;

use App\Services\ReviewPurgeService;
use Illuminate\Console\Command;

/** Menghapus permanen review yang sudah dihapus lewat moderasi dan melewati masa informasi "Dihapus" (3 jam). */
class PurgeDeletedReviewsCommand extends Command
{
    protected $signature = 'reviews:purge-deleted';

    protected $description = 'Menghapus permanen review yang dihapus lewat moderasi lebih dari 3 jam lalu (beserta fotonya)';

    public function handle(ReviewPurgeService $purger): int
    {
        $this->info($purger->purgeExpired().' review dihapus permanen.');

        return self::SUCCESS;
    }
}
