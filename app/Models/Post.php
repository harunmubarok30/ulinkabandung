<?php

namespace App\Models;

use App\Enums\PostStatus;
use App\Enums\UserRole;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Postingan Kabar Wargi. Kategori master wajib; bila menautkan tempat, kategorinya mengikuti kategori tempat itu.
 * Jumlah suka dan komentar dibaca lewat withCount (likes_count, comments_count), bukan kolom penghitung.
 */
#[Fillable(['public_id', 'user_id', 'category_id', 'place_id', 'body', 'status', 'hidden_at', 'hidden_by'])]
class Post extends Model
{
    public const MAX_BODY = 1000;

    public const MAX_PHOTOS = 5;

    protected function casts(): array
    {
        return [
            'status' => PostStatus::class,
            'hidden_at' => 'datetime',
        ];
    }

    /** URL memakai UUID (public_id), bukan id berurutan. */
    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function place(): BelongsTo
    {
        return $this->belongsTo(Place::class);
    }

    public function hiddenBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'hidden_by');
    }

    public function photos(): HasMany
    {
        return $this->hasMany(PostPhoto::class)->orderBy('position');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(PostComment::class)->orderBy('created_at')->orderBy('id');
    }

    /** Komentar yang tayang; dipakai withCount('publishedComments') dan pratinjau komentar terbaru. */
    public function publishedComments(): HasMany
    {
        return $this->hasMany(PostComment::class)->where('status', PostStatus::PUBLISHED->value);
    }

    /** Satu komentar tayang terbaru untuk pratinjau di linimasa. */
    public function latestComment(): HasOne
    {
        return $this->hasOne(PostComment::class)->ofMany(['created_at' => 'max', 'id' => 'max'], fn ($q) => $q->where('status', PostStatus::PUBLISHED->value));
    }

    public function likers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'post_likes')->withPivot('created_at');
    }

    public function reports(): HasMany
    {
        return $this->hasMany(PostReport::class);
    }

    #[Scope]
    protected function published(Builder $query): Builder
    {
        return $query->where('posts.status', PostStatus::PUBLISHED->value);
    }

    /** Urutan linimasa: terbaru lebih dulu, id sebagai pemecah seri agar halaman berikutnya stabil. */
    #[Scope]
    protected function latestFirst(Builder $query): Builder
    {
        return $query->orderByDesc('posts.created_at')->orderByDesc('posts.id');
    }

    public function isPublished(): bool
    {
        return $this->status === PostStatus::PUBLISHED;
    }

    /** Postingan Admin tampil sebagai "Warta Resmi". */
    public function isOfficial(): bool
    {
        return $this->user?->role === UserRole::ADMIN;
    }

    public function isOwnedBy(?User $user): bool
    {
        return $user !== null && $user->id === $this->user_id;
    }
}
