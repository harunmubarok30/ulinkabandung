<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['place_id', 'weekday', 'opens_at', 'closes_at'])]
class OpeningHour extends Model
{
    public $timestamps = false;

    public function place(): BelongsTo
    {
        return $this->belongsTo(Place::class);
    }
}
