<?php

namespace App\Models;

use App\Enums\PostStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['post_id', 'user_id', 'body', 'status', 'hidden_at', 'hidden_by'])]
class PostComment extends Model
{
    public const MAX_BODY = 500;

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'status' => PostStatus::class,
            'hidden_at' => 'datetime',
        ];
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function hiddenBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'hidden_by');
    }

    public function reports(): HasMany
    {
        return $this->hasMany(PostReport::class, 'comment_id');
    }

    public function isPublished(): bool
    {
        return $this->status === PostStatus::PUBLISHED;
    }
}
