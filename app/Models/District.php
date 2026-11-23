<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['bps_code', 'name'])]
class District extends Model
{
    public $timestamps = false;

    public function places(): HasMany
    {
        return $this->hasMany(Place::class);
    }
}
