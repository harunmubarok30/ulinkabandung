<?php

namespace App\Models;

use App\Enums\FacilityGroup;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['code', 'name', 'group'])]
class Facility extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['group' => FacilityGroup::class];
    }

    public function placeFacilities(): HasMany
    {
        return $this->hasMany(PlaceFacility::class);
    }
}
