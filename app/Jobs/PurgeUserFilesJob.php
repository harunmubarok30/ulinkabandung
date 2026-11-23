<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;

/**
 * FC-13 langkah 9 · menghapus foto review dan berkas bukti kepemilikan dari storage.
 * Dicoba ulang bila storage gagal sehingga berkas hilang paling lambat 24 jam setelah akun dihapus.
 */
class PurgeUserFilesJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 8;

    /** @return list<int> */
    public function backoff(): array
    {
        return [60, 300, 900, 3600, 7200, 14400, 28800];
    }

    /**
     * @param  list<string>  $photoPaths
     * @param  list<string>  $evidencePaths
     */
    public function __construct(public array $photoPaths = [], public array $evidencePaths = []) {}

    public function handle(): void
    {
        $this->delete(config('ulinkabandung.photo_disk'), $this->photoPaths, true);
        $this->delete(config('ulinkabandung.evidence_disk'), $this->evidencePaths, false);
    }

    /** @param list<string> $paths */
    private function delete(string $disk, array $paths, bool $withThumbnail): void
    {
        foreach ($paths as $path) {
            // Foto review punya thumbnail berdampingan ("<path>.thumb.jpg") yang ikut dibersihkan.
            Storage::disk($disk)->delete($withThumbnail ? [$path, $path.'.thumb.jpg'] : [$path]);
        }
    }
}
