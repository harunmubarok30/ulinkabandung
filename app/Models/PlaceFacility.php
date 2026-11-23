<?php

namespace App\Models;

use App\Enums\FacilityStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['place_id', 'facility_id', 'status'])]
class PlaceFacility extends Model
{
    public $timestamps = false;

    // Kunci utama gabungan di basis data: tidak ada kolom id. Ubah/hapus baris lewat query builder (where(...)->update/delete), bukan save() pada model yang sudah ada.
    public $incrementing = false;

    protected $primaryKey = null;

    protected function casts(): array
    {
        return ['status' => FacilityStatus::class];
    }

    public function place(): BelongsTo
    {
        return $this->belongsTo(Place::class);
    }

    public function facility(): BelongsTo
    {
        return $this->belongsTo(Facility::class);
    }
}
