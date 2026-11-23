<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['user_id', 'place_id'])]
class Favorite extends Model
{
    public $timestamps = false;

    // Kunci utama gabungan di basis data: tidak ada kolom id. Ubah/hapus baris lewat query builder (where(...)->update/delete), bukan save() pada model yang sudah ada.
    public $incrementing = false;

    protected $primaryKey = null;

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function place(): BelongsTo
    {
        return $this->belongsTo(Place::class);
    }
}
