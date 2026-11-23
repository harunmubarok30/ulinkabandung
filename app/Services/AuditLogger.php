<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Menulis AuditLog (append-only, payload JSONB). Panggil di dalam transaksi yang sama dengan
 * perubahan datanya agar keduanya berhasil atau gagal bersama.
 */
class AuditLogger
{
    /** @param array<string, mixed> $payload */
    public function log(string $action, Model $subject, array $payload = [], ?User $actor = null): AuditLog
    {
        return AuditLog::create([
            'actor_id' => $actor?->getKey(),
            'action' => $action,
            'subject_type' => class_basename($subject),
            'subject_id' => $subject->getKey(),
            'payload' => $payload,
        ]);
    }
}
