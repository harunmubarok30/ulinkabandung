<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['post_id', 'position', 'storage_path', 'size_bytes'])]
class PostPhoto extends Model
{
    public $timestamps = false;

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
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
