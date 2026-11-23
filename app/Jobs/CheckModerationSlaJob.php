<?php

namespace App\Jobs;

use App\Services\ModerationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/** FC-7B langkah 7 · dijadwalkan setiap 15 menit: menandai kasus yang melewati tenggat 24 jam. */
class CheckModerationSlaJob implements ShouldQueue
{
    use Queueable;

    public function handle(ModerationService $moderation): void
    {
        $flagged = $moderation->flagOverdue();
        if ($flagged > 0) {
            Log::warning("Moderasi: {$flagged} kasus melewati tenggat dan ditandai merah di antrean.");
        }
    }
}
