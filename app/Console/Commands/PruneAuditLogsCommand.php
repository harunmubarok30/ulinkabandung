<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use Illuminate\Console\Command;

/** Menghapus catatan audit yang lebih tua dari masa simpan (config ulinkabandung.audit_retention_days) agar tabel tidak terus membesar. */
class PruneAuditLogsCommand extends Command
{
    protected $signature = 'audit:prune {--days= : Masa simpan dalam hari (bawaan dari config)} {--dry-run : Hanya hitung, tidak menghapus}';

    protected $description = 'Menghapus catatan audit yang melewati masa simpan';

    public function handle(): int
    {
        $days = (int) ($this->option('days') ?: config('ulinkabandung.audit_retention_days'));
        if ($days < 1) {
            $this->error('Masa simpan minimal 1 hari.');

            return self::FAILURE;
        }

        $old = AuditLog::query()->where('created_at', '<', now()->subDays($days));
        $count = (clone $old)->count();

        if ($this->option('dry-run')) {
            $this->info("{$count} catatan lebih tua dari {$days} hari (tidak dihapus).");

            return self::SUCCESS;
        }

        $old->delete();
        if ($count > 0) {
            AuditLog::create(['actor_id' => null, 'action' => 'audit.pruned', 'subject_type' => 'System', 'subject_id' => 0, 'payload' => ['deleted' => $count, 'older_than_days' => $days]]);
        }
        $this->info("{$count} catatan audit dihapus (lebih tua dari {$days} hari).");

        return self::SUCCESS;
    }
}
