<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['review_id', 'user_id'])]
class HelpfulVote extends Model
{
    public $timestamps = false;

    // Kunci utama gabungan di basis data: tidak ada kolom id. Ubah/hapus baris lewat query builder (where(...)->update/delete), bukan save() pada model yang sudah ada.
    public $incrementing = false;

    protected $primaryKey = null;

    public function review(): BelongsTo
    {
        return $this->belongsTo(Review::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
