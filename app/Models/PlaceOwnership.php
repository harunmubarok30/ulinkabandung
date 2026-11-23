<?php

namespace App\Models;

use App\Enums\OwnershipStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['place_id', 'user_id', 'submission_id', 'status', 'evidence_path', 'reviewed_by', 'reviewed_at'])]
class PlaceOwnership extends Model
{
    protected function casts(): array
    {
        return [
            'status' => OwnershipStatus::class,
            'reviewed_at' => 'datetime',
        ];
    }

    public function place(): BelongsTo
    {
        return $this->belongsTo(Place::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function submission(): BelongsTo
    {
        return $this->belongsTo(PlaceSubmission::class, 'submission_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
