<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['review_id', 'version_no', 'rating', 'body', 'photo_paths', 'archived_at'])]
class ReviewVersion extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'photo_paths' => 'array',
            'archived_at' => 'datetime',
        ];
    }

    public function review(): BelongsTo
    {
        return $this->belongsTo(Review::class);
    }
}
