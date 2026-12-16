<?php

namespace App\Services;

use App\Exceptions\DomainRuleException;
use App\Jobs\PurgeUserFilesJob;
use App\Models\Place;
use App\Models\PlacePhoto;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Foto resmi tempat (sampul + galeri): tambah, hapus, jadikan sampul, dan pindah saat tempat digabung.
 * Posisi 1 adalah sampul. Setiap perubahan dicatat di audit_logs dalam transaksi yang sama.
 */
class PlacePhotoService
{
    public function __construct(private PhotoService $photos, private AuditLogger $audit) {}

    public static function maxPerPlace(): int
    {
        return (int) config('ulinkabandung.max_place_photos');
    }

    /**
     * @param  list<UploadedFile>  $files
     * @return list<PlacePhoto>
     */
    public function add(Place $place, User $actor, array $files): array
    {
        $current = DB::table('place_photos')->where('place_id', $place->id)->count();
        if ($current + count($files) > self::maxPerPlace()) {
            throw new DomainRuleException('Foto tempat paling banyak '.self::maxPerPlace().'. Saat ini ada '.$current.'; hapus yang lama atau unggah lebih sedikit.');
        }

        // Berkas diproses (cek isi, hapus EXIF, kompres) sebelum transaksi; yang gagal membatalkan semuanya.
        $paths = [];
        try {
            foreach ($files as $file) {
                $paths[] = $this->photos->storePlacePhoto($place, $actor, $file);
            }
        } catch (DomainRuleException $e) {
            $this->discard($paths);
            throw $e;
        }

        try {
            return DB::transaction(function () use ($place, $actor, $paths): array {
                DB::table('places')->where('id', $place->id)->lockForUpdate()->value('id');
                $position = (int) DB::table('place_photos')->where('place_id', $place->id)->max('position');
                $disk = Storage::disk(config('ulinkabandung.photo_disk'));
                $created = [];
                foreach ($paths as $path) {
                    $created[] = PlacePhoto::create([
                        'place_id' => $place->id,
                        'position' => ++$position,
                        'storage_path' => $path,
                        'mime_type' => 'image/jpeg',
                        'size_bytes' => max(1, (int) $disk->size($path)),
                        'uploaded_by' => $actor->id,
                    ]);
                }
                $this->audit->log('place.photo_added', $place, ['jumlah' => count($created)], $actor);

                return $created;
            });
        } catch (\Throwable $e) {
            $this->discard($paths);
            throw $e;
        }
    }

    public function remove(Place $place, PlacePhoto $photo, User $actor): void
    {
        abort_unless($photo->place_id === $place->id, 404);

        DB::transaction(function () use ($place, $photo, $actor): void {
            $path = $photo->storage_path;
            $photo->delete();
            $this->renumber($place->id);
            $this->audit->log('place.photo_removed', $place, ['foto' => $photo->id], $actor);
            PurgeUserFilesJob::dispatch([$path])->afterCommit();
        });
    }

    public function makeCover(Place $place, PlacePhoto $photo, User $actor): void
    {
        abort_unless($photo->place_id === $place->id, 404);

        DB::transaction(function () use ($place, $photo, $actor): void {
            $ids = DB::table('place_photos')->where('place_id', $place->id)->orderBy('position')->pluck('id')->map(fn ($i) => (int) $i)->all();
            $ordered = array_merge([$photo->id], array_values(array_diff($ids, [$photo->id])));
            $this->renumber($place->id, $ordered);
            $this->audit->log('place.photo_cover_changed', $place, ['foto' => $photo->id], $actor);
        });
    }

    /**
     * Memindahkan foto tempat kembaran ke tempat yang dipertahankan (places:merge). Yang melebihi batas dibuang.
     *
     * @return array{moved: int, dropped: int}
     */
    public function transfer(Place $from, Place $to): array
    {
        $moved = $dropped = 0;
        $room = self::maxPerPlace() - DB::table('place_photos')->where('place_id', $to->id)->count();
        $position = (int) DB::table('place_photos')->where('place_id', $to->id)->max('position');
        $leftover = [];

        foreach (DB::table('place_photos')->where('place_id', $from->id)->orderBy('position')->get() as $row) {
            if ($room > 0) {
                DB::table('place_photos')->where('id', $row->id)->update(['place_id' => $to->id, 'position' => ++$position]);
                $room--;
                $moved++;
            } else {
                $leftover[] = $row->storage_path;
                DB::table('place_photos')->where('id', $row->id)->delete();
                $dropped++;
            }
        }
        if ($leftover !== []) {
            PurgeUserFilesJob::dispatch($leftover)->afterCommit();
        }
        $this->renumber($to->id);

        return ['moved' => $moved, 'dropped' => $dropped];
    }

    /** Berkas yang akan hilang karena tempatnya dihapus (baris ikut terhapus oleh ON DELETE CASCADE). */
    public static function pathsOf(int $placeId): array
    {
        return DB::table('place_photos')->where('place_id', $placeId)->pluck('storage_path')->all();
    }

    /**
     * Menomori ulang posisi menjadi 1..n tanpa tabrakan kunci unik (sementara digeser ke atas dulu).
     *
     * @param  list<int>|null  $orderedIds
     */
    private function renumber(int $placeId, ?array $orderedIds = null): void
    {
        $ids = $orderedIds ?? DB::table('place_photos')->where('place_id', $placeId)->orderBy('position')->pluck('id')->map(fn ($i) => (int) $i)->all();
        DB::table('place_photos')->where('place_id', $placeId)->update(['position' => DB::raw('position + 1000')]);
        foreach ($ids as $i => $id) {
            DB::table('place_photos')->where('id', $id)->update(['position' => $i + 1]);
        }
    }

    /** @param list<string> $paths */
    private function discard(array $paths): void
    {
        $disk = Storage::disk(config('ulinkabandung.photo_disk'));
        foreach ($paths as $path) {
            $disk->delete([$path, $path.'.thumb.jpg']);
        }
    }
}
