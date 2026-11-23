<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['review_id', 'position', 'storage_path', 'mime_type', 'size_bytes'])]
class ReviewPhoto extends Model
{
    public $timestamps = false;

    public function review(): BelongsTo
    {
        return $this->belongsTo(Review::class);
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
