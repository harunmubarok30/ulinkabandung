<?php

namespace App\Models;

use App\Enums\SuitabilityTag;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['review_id', 'tag'])]
class ReviewSuitability extends Model
{
    public $timestamps = false;

    // Kunci utama gabungan di basis data: tidak ada kolom id. Ubah/hapus baris lewat query builder (where(...)->update/delete), bukan save() pada model yang sudah ada.
    public $incrementing = false;

    protected $primaryKey = null;

    protected function casts(): array
    {
        return ['tag' => SuitabilityTag::class];
    }

    public function review(): BelongsTo
    {
        return $this->belongsTo(Review::class);
    }
}
