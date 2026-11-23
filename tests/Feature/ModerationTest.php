<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\ModerationCase;
use App\Models\Place;
use App\Models\Review;
use App\Models\User;
use App\Services\ModerationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\Fixtures;
use Tests\TestCase;

/** FC-7A · FC-7B · laporan review, kasus, dan keputusan moderator. */
class ModerationTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    /** @return array{0: Review, 1: Place} */
    private function reviewedPlace(): array
    {
        $place = $this->place();
        $review = $this->review(User::factory()->create(), $place, 1, ['body' => 'Review yang akan dilaporkan banyak orang.']);
        $this->review(User::factory()->create(), $place, 5);

        return [$review, $place];
    }

    private function report(Review $review, ?User $by = null, string $reason = 'SPAM')
    {
        return $this->actingAs($by ?? User::factory()->create())->post("/review/{$review->public_id}/laporan", ['reason' => $reason]);
    }

    public function test_three_unique_reports_open_a_case_and_hide_review_from_aggregates(): void
    {
        [$review, $place] = $this->reviewedPlace();
        $this->assertSame(6, $place->fresh()->rating_sum);

        $this->report($review)->assertRedirect();
        $this->report($review)->assertRedirect();
        $this->assertSame(0, ModerationCase::count());
        $this->assertSame('PUBLISHED', $review->fresh()->status->value);

        $this->report($review)->assertRedirect();

        $case = ModerationCase::firstOrFail();
        $this->assertSame('OPEN', $case->status->value);
        $this->assertEqualsWithDelta(24 * 3600, $case->opened_at->diffInSeconds($case->due_at, true), 5);
        $this->assertSame('UNDER_MODERATION', $review->fresh()->status->value);
        $this->assertSame(3, DB::table('review_reports')->where('case_id', $case->id)->count());
        $place->refresh();
        $this->assertSame(1, $place->review_count);
        $this->assertSame(5, $place->rating_sum);
    }

    public function test_cannot_report_twice_or_own_review(): void
    {
        [$review] = $this->reviewedPlace();
        $reporter = User::factory()->create();

        $this->report($review, $reporter)->assertRedirect();
        $this->report($review, $reporter)->assertRedirect()->assertSessionHas('error');
        $this->assertSame(1, DB::table('review_reports')->count());

        $this->actingAs($review->user)->post("/review/{$review->public_id}/laporan", ['reason' => 'SPAM'])->assertForbidden();
    }

    public function test_other_reason_requires_note(): void
    {
        [$review] = $this->reviewedPlace();

        $this->report($review, null, 'OTHER')->assertSessionHasErrors('note');
        $this->actingAs(User::factory()->create())
            ->post("/review/{$review->public_id}/laporan", ['reason' => 'OTHER', 'note' => 'Berisi alamat pribadi.'])->assertSessionDoesntHaveErrors();
    }

    public function test_report_after_case_opened_links_to_same_case_without_new_case(): void
    {
        [$review] = $this->reviewedPlace();
        foreach (range(1, 3) as $i) {
            $this->report($review);
        }
        $this->report($review);

        $this->assertSame(1, ModerationCase::count());
        $this->assertSame(4, DB::table('review_reports')->whereNotNull('case_id')->count());
    }

    public function test_resolve_restore_and_takedown_update_status_and_aggregates(): void
    {
        $moderator = User::factory()->admin()->create();
        foreach (['RESTORE' => ['PUBLISHED', 2], 'TAKEDOWN' => ['HIDDEN', 1]] as $decision => [$status, $count]) {
            [$review, $place] = $this->reviewedPlace();
            foreach (range(1, 3) as $i) {
                $this->report($review);
            }
            $case = ModerationCase::where('review_id', $review->id)->firstOrFail();

            $this->actingAs($moderator)->post("/moderasi/kasus/{$case->id}/keputusan", ['decision' => $decision])->assertRedirect();

            $this->assertSame($status, $review->fresh()->status->value);
            $this->assertSame($count, $place->fresh()->review_count);
            $case->refresh();
            $this->assertSame('RESOLVED', $case->status->value);
            $this->assertSame($decision, $case->decision->value);
            $this->assertSame($moderator->id, $case->moderator_id);
        }
        $this->assertSame(2, AuditLog::where('action', 'case.resolved')->count());
    }

    public function test_resolved_case_cannot_be_decided_again_and_old_reports_do_not_recount(): void
    {
        [$review] = $this->reviewedPlace();
        foreach (range(1, 3) as $i) {
            $this->report($review);
        }
        $case = ModerationCase::firstOrFail();
        $moderator = User::factory()->admin()->create();
        $this->actingAs($moderator)->post("/moderasi/kasus/{$case->id}/keputusan", ['decision' => 'RESTORE']);

        $this->actingAs($moderator)->post("/moderasi/kasus/{$case->id}/keputusan", ['decision' => 'TAKEDOWN'])->assertRedirect()->assertSessionHas('error');
        $this->assertSame('PUBLISHED', $review->fresh()->status->value);

        // Invarian 31: tiga laporan lama tidak dihitung lagi; perlu tiga laporan baru untuk membuka kasus baru.
        $this->report($review);
        $this->report($review);
        $this->assertSame(1, ModerationCase::count());
        $this->report($review);
        $this->assertSame(2, ModerationCase::count());
    }

    public function test_moderator_cannot_decide_case_on_own_review_and_users_have_no_access(): void
    {
        User::factory()->admin()->create(); // ada peninjau lain, jadi aturan empat mata berlaku
        $moderator = User::factory()->admin()->create();
        $place = $this->place();
        $review = $this->review($moderator, $place, 2, ['body' => 'Review milik moderator sendiri.']);
        foreach (range(1, 3) as $i) {
            $this->report($review);
        }
        $case = ModerationCase::firstOrFail();

        $this->actingAs($moderator)->post("/moderasi/kasus/{$case->id}/keputusan", ['decision' => 'RESTORE'])->assertForbidden();
        $this->actingAs($moderator)->get('/moderasi')->assertOk()->assertDontSee('Review milik moderator sendiri');

        $this->actingAs(User::factory()->create())->get('/moderasi')->assertForbidden();
        $this->actingAs(User::factory()->create())->post("/moderasi/kasus/{$case->id}/keputusan", ['decision' => 'RESTORE'])->assertForbidden();
    }

    public function test_queue_lists_open_cases_by_due_date_and_marks_overdue(): void
    {
        [$a] = $this->reviewedPlace();
        [$b] = $this->reviewedPlace();
        foreach ([$a, $b] as $r) {
            foreach (range(1, 3) as $i) {
                $this->report($r);
            }
        }
        ModerationCase::where('review_id', $b->id)->update(['due_at' => now()->subHour()]);

        $this->actingAs(User::factory()->admin()->create())->get('/moderasi')->assertOk()->assertSee('Lewat tenggat')->assertSee('3 laporan');
    }

    public function test_sla_job_flags_overdue_cases_once(): void
    {
        [$review] = $this->reviewedPlace();
        foreach (range(1, 3) as $i) {
            $this->report($review);
        }
        $case = ModerationCase::firstOrFail();

        $this->assertSame(0, app(ModerationService::class)->flagOverdue());
        $case->update(['due_at' => now()->subMinute()]);
        $this->assertSame(1, app(ModerationService::class)->flagOverdue());
        $this->assertSame(0, app(ModerationService::class)->flagOverdue());
        $this->assertNotNull($case->fresh()->escalated_at);
    }
}
