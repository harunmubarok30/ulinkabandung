<?php

namespace App\Models;

use App\Enums\SubmissionStatus;
use App\Enums\WifiSpeed;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['submitted_by', 'name', 'category_id', 'district_id', 'address', 'opening_hours', 'facility_codes', 'is_owner', 'evidence_path', 'possible_duplicate', 'status', 'place_id', 'review_note', 'reviewed_by', 'reviewed_at', 'submission_key', 'review_rating', 'review_body', 'review_suitability', 'review_wifi_speed', 'review_price_from'])]
class PlaceSubmission extends Model
{
    protected function casts(): array
    {
        return [
            'opening_hours' => 'array',
            'facility_codes' => 'array',
            'review_suitability' => 'array',
            'review_wifi_speed' => WifiSpeed::class,
            'review_price_from' => 'integer',
            'is_owner' => 'boolean',
            'possible_duplicate' => 'boolean',
            'status' => SubmissionStatus::class,
            'reviewed_at' => 'datetime',
        ];
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class);
    }

    public function place(): BelongsTo
    {
        return $this->belongsTo(Place::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    #[Scope]
    protected function pending(Builder $query): Builder
    {
        return $query->where('status', SubmissionStatus::PENDING);
    }
}
