<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Menyajikan foto review dari disk foto tanpa perlu symlink storage:link. Hanya folder photos/ yang
 * dapat diakses; berkas bukti kepemilikan berada di disk privat dan tidak pernah lewat sini.
 */
class MediaController extends Controller
{
    public function show(string $path): Response
    {
        abort_unless(preg_match('#^photos/[A-Za-z0-9/_.-]+$#', $path) === 1 && ! str_contains($path, '..'), 404);

        $disk = Storage::disk(config('ulinkabandung.photo_disk'));
        abort_unless($disk->exists($path), 404);

        return $disk->response($path, null, [
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
