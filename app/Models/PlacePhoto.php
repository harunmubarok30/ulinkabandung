<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Foto resmi tempat (sampul + galeri); position 1 adalah sampul. Foto pengunjung ada di ReviewPhoto. */
#[Fillable(['place_id', 'position', 'storage_path', 'mime_type', 'size_bytes', 'uploaded_by'])]
class PlacePhoto extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function place(): BelongsTo
    {
        return $this->belongsTo(Place::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function url(): string
    {
        return route('media', ['path' => $this->storage_path]);
    }

    /** Thumbnail disimpan berdampingan dengan nama "<path>.thumb.jpg" (PhotoService). */
    public function thumbUrl(): string
    {
        return route('media', ['path' => $this->storage_path.'.thumb.jpg']);
    }
}
