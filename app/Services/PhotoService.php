<?php

namespace App\Services;

use App\Exceptions\DomainRuleException;
use App\Models\Place;
use App\Models\Post;
use App\Models\PostPhoto;
use App\Models\Review;
use App\Models\ReviewPhoto;
use App\Models\User;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * FC-5 · stage: cek jenis asli dari magic bytes, buang EXIF/GPS, kompres, buat thumbnail, simpan sementara,
 * kembalikan token. attach: pindahkan ke lokasi permanen dan buat ReviewPhoto.
 */
class PhotoService
{
    public const MAX_PER_REVIEW = 5;

    private const MAX_SIDE = 1600;

    private const THUMB_SIDE = 400;

    private const MAX_PIXELS = 40_000_000; // menolak "decompression bomb"

    private const ALLOWED = ['image/jpeg', 'image/png', 'image/webp'];

    /** @return array{token: string, url: string} */
    public function stage(User $user, UploadedFile $file): array
    {
        $source = $file->getRealPath();
        $info = @getimagesize($source); // dibaca dari isi berkas, bukan ekstensi atau Content-Type kiriman klien
        if ($info === false || ! in_array($info['mime'], self::ALLOWED, true)) {
            throw new DomainRuleException('Berkas bukan gambar JPG, PNG, atau WEBP yang valid.');
        }
        if ($info[0] * $info[1] > self::MAX_PIXELS) {
            throw new DomainRuleException('Resolusi foto terlalu besar. Perkecil dulu lalu unggah lagi.');
        }

        $image = $this->load($source, $info['mime']);
        if ($image === null) {
            throw new DomainRuleException('Foto rusak dan tidak dapat dibaca.');
        }
        $image = $this->applyOrientation($image, $source, $info['mime']);

        // Pengodean ulang ke JPEG otomatis menghapus seluruh metadata EXIF/GPS.
        $main = $this->encode($this->fit($image, self::MAX_SIDE), 82);
        $thumb = $this->encode($this->fit($image, self::THUMB_SIDE), 78);
        imagedestroy($image);

        $token = Str::random(40);
        $base = $this->stagingPath($user->id, $token);
        $disk = Storage::disk(config('ulinkabandung.photo_disk'));
        $disk->put($base, $main);
        $disk->put($base.'.thumb.jpg', $thumb);

        return ['token' => $token, 'url' => route('media', ['path' => $base.'.thumb.jpg'])];
    }

    /**
     * Memindahkan berkas sementara ke lokasi permanen dan membuat baris review_photos.
     *
     * @param  list<string>  $tokens
     * @return list<ReviewPhoto>
     */
    public function attach(Review $review, User $user, array $tokens, int $startPosition = 1): array
    {
        $disk = Storage::disk(config('ulinkabandung.photo_disk'));
        $photos = [];
        $position = $startPosition;

        foreach ($tokens as $token) {
            $src = $this->stagingPath($user->id, $token);
            if (! $disk->exists($src)) {
                throw new DomainRuleException('Salah satu foto sudah kedaluwarsa. Unggah ulang fotonya.');
            }

            $dst = 'photos/reviews/'.$review->id.'/'.Str::uuid().'.jpg';
            $disk->move($src, $dst);
            $disk->move($src.'.thumb.jpg', $dst.'.thumb.jpg');

            $photos[] = ReviewPhoto::create([
                'review_id' => $review->id,
                'position' => $position++,
                'storage_path' => $dst,
                'mime_type' => 'image/jpeg',
                'size_bytes' => max(1, (int) $disk->size($dst)),
            ]);
        }

        return $photos;
    }

    /**
     * Foto resmi tempat: melewati pemeriksaan dan kompresi yang sama dengan foto review (stage), lalu langsung
     * dipindahkan ke lokasi permanen photos/places/{id}/. Mengembalikan path berkas utama (thumbnail: path + ".thumb.jpg").
     */
    public function storePlacePhoto(Place $place, User $user, UploadedFile $file): string
    {
        $staged = $this->stage($user, $file);
        $disk = Storage::disk(config('ulinkabandung.photo_disk'));
        $src = $this->stagingPath($user->id, $staged['token']);
        $dst = 'photos/places/'.$place->id.'/'.Str::uuid().'.jpg';
        $disk->move($src, $dst);
        $disk->move($src.'.thumb.jpg', $dst.'.thumb.jpg');

        return $dst;
    }

    /**
     * Foto Kabar Wargi: token hasil stage() (unggahan satu per satu lewat POST /foto) dipindah ke photos/posts/{id}/
     * dengan urutan sesuai kiriman. Token yang sama tidak bisa dipakai dua kali karena berkas sementaranya sudah pindah.
     *
     * @param  list<string>  $tokens
     * @return list<PostPhoto>
     */
    public function attachToPost(Post $post, User $user, array $tokens): array
    {
        $disk = Storage::disk(config('ulinkabandung.photo_disk'));
        $photos = [];

        foreach (array_values($tokens) as $i => $token) {
            $src = $this->stagingPath($user->id, $token);
            if (! $disk->exists($src)) {
                throw new DomainRuleException('Salah satu foto sudah kedaluwarsa. Unggah ulang fotonya.');
            }

            $dst = 'photos/posts/'.$post->id.'/'.Str::uuid().'.jpg';
            $disk->move($src, $dst);
            $disk->move($src.'.thumb.jpg', $dst.'.thumb.jpg');

            $photos[] = PostPhoto::create([
                'post_id' => $post->id,
                'position' => $i + 1,
                'storage_path' => $dst,
                'size_bytes' => max(1, (int) $disk->size($dst)),
            ]);
        }

        return $photos;
    }

    /** Aturan lifecycle: berkas sementara yang tidak pernah ditautkan dihapus setelah 24 jam. */
    public function purgeStaged(): int
    {
        $disk = Storage::disk(config('ulinkabandung.photo_disk'));
        $cutoff = now()->subHours(config('ulinkabandung.staged_photo_ttl_hours'))->getTimestamp();
        $deleted = 0;

        foreach ($disk->allFiles('photos/staging') as $file) {
            if ($disk->lastModified($file) < $cutoff) {
                $disk->delete($file);
                $deleted++;
            }
        }

        return $deleted;
    }

    private function stagingPath(int $userId, string $token): string
    {
        if (preg_match('/^[A-Za-z0-9]{40}$/', $token) !== 1) {
            throw new DomainRuleException('Token foto tidak valid.');
        }

        return "photos/staging/{$userId}/{$token}.jpg";
    }

    private function load(string $path, string $mime): ?GdImage
    {
        $image = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($path),
            'image/png' => @imagecreatefrompng($path),
            'image/webp' => @imagecreatefromwebp($path),
        };

        return $image instanceof GdImage ? $image : null;
    }

    private function applyOrientation(GdImage $image, string $path, string $mime): GdImage
    {
        if ($mime !== 'image/jpeg' || ! function_exists('exif_read_data')) {
            return $image;
        }

        $orientation = (int) (@exif_read_data($path)['Orientation'] ?? 1);
        $angle = match ($orientation) {
            3 => 180, 6 => -90, 8 => 90, default => 0
        };
        if ($angle === 0) {
            return $image;
        }

        $rotated = imagerotate($image, $angle, 0);

        return $rotated instanceof GdImage ? $rotated : $image;
    }

    /** Memperkecil agar sisi terpanjang ≤ $max (tidak pernah memperbesar) dan meratakan transparansi ke putih. */
    private function fit(GdImage $image, int $max): GdImage
    {
        $w = imagesx($image);
        $h = imagesy($image);
        $scale = min(1, $max / max($w, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));

        $out = imagecreatetruecolor($nw, $nh);
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
        imagecopyresampled($out, $image, 0, 0, 0, 0, $nw, $nh, $w, $h);

        return $out;
    }

    private function encode(GdImage $image, int $quality): string
    {
        ob_start();
        imagejpeg($image, null, $quality);
        $bytes = (string) ob_get_clean();
        imagedestroy($image);

        return $bytes;
    }
}
