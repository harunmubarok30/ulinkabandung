<?php

namespace App\Models;

use App\Enums\PlaceReportKind;
use App\Enums\PlaceReportStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['place_id', 'reporter_id', 'kind', 'note', 'status', 'handled_by', 'handled_at'])]
class PlaceReport extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'kind' => PlaceReportKind::class,
            'status' => PlaceReportStatus::class,
            'created_at' => 'datetime',
            'handled_at' => 'datetime',
        ];
    }

    public function place(): BelongsTo
    {
        return $this->belongsTo(Place::class);
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }

    #[Scope]
    protected function open(Builder $query): Builder
    {
        return $query->where('status', PlaceReportStatus::OPEN);
    }
}
