<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['place_id', 'name', 'price', 'is_signature'])]
class MenuItem extends Model
{
    protected function casts(): array
    {
        return ['is_signature' => 'boolean'];
    }

    public function place(): BelongsTo
    {
        return $this->belongsTo(Place::class);
    }
}
