<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Catatan audit lebih tua dari masa simpan (3 bulan) dihapus; yang masih dalam masa simpan tetap utuh. */
class AuditPruneTest extends TestCase
{
    use RefreshDatabase;

    private function log(string $action, int $daysAgo): void
    {
        $id = DB::table('audit_logs')->insertGetId(['action' => $action, 'subject_type' => 'Place', 'subject_id' => 1, 'payload' => '{}', 'created_at' => now()->subDays($daysAgo)]);
        $this->assertGreaterThan(0, $id);
    }

    public function test_prune_removes_only_logs_older_than_retention_and_records_itself(): void
    {
        $this->assertSame(90, config('ulinkabandung.audit_retention_days'));
        $this->log('lama', 120);
        $this->log('batas-luar', 91);
        $this->log('masih-baru', 89);
        $this->log('hari-ini', 0);

        $this->artisan('audit:prune', ['--dry-run' => true])->assertSuccessful();
        $this->assertSame(4, AuditLog::count());

        $this->artisan('audit:prune')->assertSuccessful();

        $this->assertEqualsCanonicalizing(['masih-baru', 'hari-ini', 'audit.pruned'], AuditLog::pluck('action')->all());
        $this->assertSame(2, (int) AuditLog::where('action', 'audit.pruned')->first()->payload['deleted']);
    }

    public function test_prune_does_nothing_and_logs_nothing_when_all_logs_are_recent(): void
    {
        $this->log('baru', 5);

        $this->artisan('audit:prune')->assertSuccessful();

        $this->assertSame(['baru'], AuditLog::pluck('action')->all());
    }

    public function test_admin_page_tells_how_long_logs_are_kept(): void
    {
        $this->actingAs(User::factory()->admin()->create())->get(route('admin.audit.index'))->assertOk()->assertSee('90 hari')->assertSee('3 bulan');
    }
}
