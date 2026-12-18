<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Kode cadangan MFA sekali pakai. Hanya hash-nya yang disimpan; kode aslinya ditampilkan sekali kepada pemilik akun. */
#[Fillable(['code_hash'])]
class TwoFactorRecoveryCode extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'used_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
