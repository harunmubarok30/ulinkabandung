<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['place_id', 'min_price', 'max_price', 'updated_at'])]
class PlacePrice extends Model
{
    public $timestamps = false;

    protected $primaryKey = 'place_id';

    public $incrementing = false;

    protected function casts(): array
    {
        return ['updated_at' => 'datetime'];
    }

    public function place(): BelongsTo
    {
        return $this->belongsTo(Place::class);
    }

    /** Label "Perlu diperbarui" bila umur harga lebih dari 90 hari (US2-4). */
    public function needsRefresh(): bool
    {
        return $this->updated_at === null
            || $this->updated_at->lt(now()->subDays(config('ulinkabandung.price_stale_days')));
    }

    /** "Rp25.000 – Rp60.000" (pemisah ribuan titik). */
    public function formatted(): string
    {
        $fmt = fn (int $n): string => 'Rp'.number_format($n, 0, ',', '.');

        return $this->min_price === $this->max_price ? $fmt($this->min_price) : $fmt($this->min_price).' – '.$fmt($this->max_price);
    }
}
