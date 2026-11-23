<?php

namespace App\Models;

use App\Enums\CaseStatus;
use App\Enums\ModerationDecision;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['review_id', 'status', 'opened_at', 'due_at', 'escalated_at', 'moderator_id', 'decision', 'resolved_at', 'owner_reporter_id'])]
class ModerationCase extends Model
{
    protected function casts(): array
    {
        return [
            'status' => CaseStatus::class,
            'decision' => ModerationDecision::class,
            'opened_at' => 'datetime',
            'due_at' => 'datetime',
            'escalated_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    public function review(): BelongsTo
    {
        return $this->belongsTo(Review::class);
    }

    public function moderator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'moderator_id');
    }

    /** Pemilik Tempat yang melaporkan review ini ke Admin (NULL = kasus dari laporan pengunjung). */
    public function ownerReporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_reporter_id');
    }

    /** Kasus dari laporan Pemilik Tempat hanya diputus Admin. */
    public function isOwnerReport(): bool
    {
        return $this->owner_reporter_id !== null;
    }

    public function reports(): HasMany
    {
        return $this->hasMany(ReviewReport::class, 'case_id');
    }

    #[Scope]
    protected function open(Builder $query): Builder
    {
        return $query->where('status', CaseStatus::OPEN);
    }

    #[Scope]
    protected function overdue(Builder $query): Builder
    {
        return $query->open()->where('due_at', '<', now());
    }

    public function isOverdue(): bool
    {
        return $this->status === CaseStatus::OPEN && $this->due_at->lt(now());
    }
}
