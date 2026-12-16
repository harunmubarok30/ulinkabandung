<?php

namespace App\Models;

use App\Enums\ModerationDecision;
use App\Enums\ReviewStatus;
use App\Enums\WifiSpeed;
use App\Services\ReviewPurgeService;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['public_id', 'user_id', 'place_id', 'rating', 'body', 'wifi_speed', 'price_from', 'has_socket', 'status', 'version_no', 'submission_key', 'published_at'])]
class Review extends Model
{
    protected function casts(): array
    {
        return [
            'status' => ReviewStatus::class,
            'published_at' => 'datetime',
            'rating' => 'integer',
            'wifi_speed' => WifiSpeed::class,
            'has_socket' => 'boolean',
            'price_from' => 'integer',
            'helpful_count' => 'integer',
            'version_no' => 'integer',
        ];
    }

    /** URL memakai UUID (public_id), bukan id berurutan, agar jumlah review tidak bocor. */
    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function place(): BelongsTo
    {
        return $this->belongsTo(Place::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function photos(): HasMany
    {
        return $this->hasMany(ReviewPhoto::class)->orderBy('position');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(ReviewVersion::class);
    }

    public function suitabilities(): HasMany
    {
        return $this->hasMany(ReviewSuitability::class);
    }

    public function helpfulVotes(): HasMany
    {
        return $this->hasMany(HelpfulVote::class);
    }

    public function reports(): HasMany
    {
        return $this->hasMany(ReviewReport::class);
    }

    public function moderationCases(): HasMany
    {
        return $this->hasMany(ModerationCase::class);
    }

    #[Scope]
    protected function published(Builder $query): Builder
    {
        return $query->where('status', ReviewStatus::PUBLISHED);
    }

    /**
     * Untuk menu pemilik: semua review kecuali yang dihapus moderasi lebih dari masa informasi (3 jam) lalu.
     * Review yang baru dihapus ikut tampil berstatus "Dihapus" beserta waktu penghapusannya (deleted_at).
     */
    #[Scope]
    protected function visibleToOwner(Builder $query): Builder
    {
        $takedown = fn ($q) => $q->where('decision', ModerationDecision::TAKEDOWN->value);

        return $query
            ->where(fn (Builder $w) => $w->where('reviews.status', '!=', ReviewStatus::HIDDEN->value)
                ->orWhereHas('moderationCases', fn ($q) => $takedown($q)->where('resolved_at', '>=', ReviewPurgeService::noticeCutoff())))
            ->withMax(['moderationCases as deleted_at' => $takedown], 'resolved_at');
    }

    /** Label "Pengunjung Terverifikasi": review dengan minimal satu foto (K7). */
    public function isVerifiedVisitor(): bool
    {
        return $this->relationLoaded('photos') ? $this->photos->isNotEmpty() : $this->photos()->exists();
    }
}
