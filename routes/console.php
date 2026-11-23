<?php

use App\Jobs\CheckModerationSlaJob;
use Illuminate\Support\Facades\Schedule;

// FC-7B · tandai kasus moderasi yang melewati tenggat 24 jam.
Schedule::job(new CheckModerationSlaJob)->everyFifteenMinutes();

// FC-5 · bersihkan unggahan foto sementara yang tidak pernah ditautkan ke review.
Schedule::command('photos:purge-staged')->hourly();

// Review yang dihapus moderasi: dihapus permanen setelah masa informasi "Dihapus" (3 jam) berakhir.
Schedule::command('reviews:purge-deleted')->everyFiveMinutes()->withoutOverlapping();
