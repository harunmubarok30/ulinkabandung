<?php

namespace Tests\Feature;

use App\Models\ModerationCase;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\Fixtures;
use Tests\TestCase;

/**
 * Dashboard admin dan antrean harus menghitung hal yang sama. Aturan "tidak meninjau milik sendiri" berlaku
 * selama ada peninjau lain; peninjau tunggal boleh memutus miliknya sendiri agar tidak ada yang menggantung selamanya.
 */
class SoleReviewerTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    private function submitAs(User $user, string $name = 'Kopi Milik Admin'): int
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->district();
        $this->actingAs($user)->postJson('/usulkan', [
            'name' => $name, 'category_id' => $this->category('cafe'), 'lat' => -6.8915, 'lng' => 107.6107,
            'submission_key' => (string) Str::uuid(),
        ])->assertCreated();

        return (int) DB::table('place_submissions')->where('name', $name)->value('id');
    }

    private function pendingTile(User $viewer, string $label): array
    {
        $tiles = $this->actingAs($viewer)->get('/admin')->assertOk()->viewData('pending');

        return collect($tiles)->firstWhere('label', $label);
    }

    public function test_sole_admin_sees_and_can_decide_their_own_submission(): void
    {
        $admin = User::factory()->admin()->create();
        $id = $this->submitAs($admin);

        $this->assertTrue($admin->isSoleReviewer());
        $tile = $this->pendingTile($admin, 'Usulan tempat menunggu');
        $this->assertSame(1, $tile['total']);
        $this->assertSame(0, $tile['own']);

        $this->actingAs($admin)->get('/moderasi/tempat')->assertOk()->assertSee('Kopi Milik Admin');
        $this->actingAs($admin)->post("/moderasi/usulan/$id/keputusan", ['decision' => 'approve'])->assertRedirect();

        $this->assertSame('APPROVED', DB::table('place_submissions')->where('id', $id)->value('status'));
        $this->assertSame(0, $this->pendingTile($admin, 'Usulan tempat menunggu')['total']);
    }

    public function test_with_another_reviewer_own_submission_is_not_counted_shown_or_decidable(): void
    {
        $admin = User::factory()->admin()->create();
        User::factory()->admin()->create();
        $id = $this->submitAs($admin);

        $this->assertFalse($admin->isSoleReviewer());
        $tile = $this->pendingTile($admin, 'Usulan tempat menunggu');
        $this->assertSame(0, $tile['total']); // sama dengan isi antrean
        $this->assertSame(1, $tile['own']);

        $this->get('/admin')->assertSee('1 milik Anda, menunggu peninjau lain');
        $this->actingAs($admin)->get('/moderasi/tempat')->assertOk()->assertDontSee('Kopi Milik Admin');
        $this->actingAs($admin)->post("/moderasi/usulan/$id/keputusan", ['decision' => 'approve'])->assertForbidden();
    }

    public function test_the_other_reviewer_sees_it_in_the_queue_and_can_decide(): void
    {
        $admin = User::factory()->admin()->create();
        $mod = User::factory()->admin()->create();
        $this->submitAs($admin);

        $id = (int) DB::table('place_submissions')->value('id');
        $this->actingAs($mod)->get('/moderasi/tempat')->assertOk()->assertSee('Kopi Milik Admin');
        $this->actingAs($mod)->post("/moderasi/usulan/$id/keputusan", ['decision' => 'approve'])->assertRedirect();
        $this->assertSame('APPROVED', DB::table('place_submissions')->where('id', $id)->value('status'));
        $this->assertSame(0, $this->pendingTile($admin, 'Usulan tempat menunggu')['own']);
    }

    public function test_sole_moderator_can_resolve_a_case_on_their_own_review(): void
    {
        $moderator = User::factory()->admin()->create();
        $review = $this->review($moderator, $this->place(), 2, ['body' => 'Review milik moderator tunggal.']);
        foreach (range(1, 3) as $i) {
            $reporter = User::factory()->create();
            $this->actingAs($reporter)->post("/review/{$review->public_id}/laporan", ['reason' => 'SPAM'])->assertSessionHasNoErrors();
        }
        $case = ModerationCase::firstOrFail();

        $this->actingAs($moderator)->get('/moderasi')->assertOk()->assertSee('Review milik moderator tunggal');
        $this->actingAs($moderator)->post("/moderasi/kasus/{$case->id}/keputusan", ['decision' => 'RESTORE'])->assertRedirect();
        $this->assertSame('RESOLVED', $case->fresh()->status->value);
    }

    public function test_ordinary_users_do_not_count_as_other_reviewers(): void
    {
        $admin = User::factory()->admin()->create();
        User::factory()->create(); // pengguna biasa bukan peninjau

        $this->assertTrue($admin->isSoleReviewer());
        $this->assertFalse(User::factory()->create()->isSoleReviewer());
    }
}
