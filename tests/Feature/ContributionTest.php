<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\ContributionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\Fixtures;
use Tests\TestCase;

/** Poin, level, dan lencana kontribusi: dihitung dari usulan DISETUJUI dan review PUBLISHED, bukan disimpan terpisah. */
class ContributionTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    private function submission(User $user, string $status): void
    {
        $district = $this->district();
        DB::statement(
            "INSERT INTO place_submissions (submitted_by, name, category_id, district_id, location, status, submission_key, reviewed_by, reviewed_at, review_note, place_id)
             VALUES (?, ?, ?, ?, ST_GeogFromText('POINT(107.61 -6.89)'), ?, ?, ?, ?, ?, ?)",
            [$user->id, 'Usulan '.Str::random(4), $this->category('cafe'), $district, $status, (string) Str::uuid(),
                $status === 'PENDING' ? null : User::factory()->admin()->create()->id, $status === 'PENDING' ? null : now(),
                $status === 'REJECTED' ? 'Tidak sesuai.' : null, $status === 'APPROVED' ? $this->place()->id : null],
        );
    }

    public function test_new_user_starts_at_level_one_with_zero_points_and_a_next_goal(): void
    {
        $s = app(ContributionService::class)->summary(User::factory()->create());

        $this->assertSame(0, $s['points']);
        $this->assertSame(['number' => 1, 'name' => 'Warga Baru'], $s['level']);
        $this->assertSame(0, $s['progress']);
        $this->assertSame(['name' => 'Warga Lokal', 'at' => 100, 'left' => 100], $s['next']);
        $this->assertSame([], $s['badges']);
        $this->assertSame('Penyumbang Pertama', $s['nextBadge']['name']);
    }

    public function test_points_come_only_from_approved_submissions_and_published_reviews(): void
    {
        $user = User::factory()->create();
        $this->submission($user, 'APPROVED');
        $this->submission($user, 'APPROVED');
        $this->submission($user, 'PENDING');
        $this->submission($user, 'REJECTED');
        $this->review($user, $this->place(), 5);
        $this->review($user, $this->place(), 4, ['status' => 'HIDDEN']);

        $s = app(ContributionService::class)->summary($user);

        $this->assertSame(2 * 50 + 1 * 10, $s['points']);
        $this->assertSame(2, $s['approved']);
        $this->assertSame(1, $s['reviews']);
        $this->assertSame(1, $s['pending']);
        $this->assertSame(['number' => 2, 'name' => 'Warga Lokal'], $s['level']);
        $this->assertSame(['name' => 'Penjelajah Aktif', 'at' => 500, 'left' => 390], $s['next']);
        $this->assertSame(3, $s['progress']); // (110 - 100) / (500 - 100) = 2,5% dibulatkan
        $this->assertSame(['penyumbang-pertama'], array_column($s['badges'], 'code'));
        $this->assertSame(['name' => 'Kurator Lokal', 'left' => 1, 'unit' => 'usulan disetujui'], $s['nextBadge']);
    }

    public function test_top_level_has_full_progress_and_no_next_level(): void
    {
        $user = User::factory()->create();
        foreach (range(1, 10) as $i) {
            $this->submission($user, 'APPROVED');
        }

        $s = app(ContributionService::class)->summary($user);

        $this->assertSame(500, $s['points']);
        $this->assertSame('Penjelajah Aktif', $s['level']['name']);
        $this->assertNull($s['next']);
        $this->assertSame(100, $s['progress']);
        $this->assertContains('kurator-lokal', array_column($s['badges'], 'code'));
    }

    public function test_account_page_and_confirmation_page_show_the_reputation_card(): void
    {
        $this->district();
        $this->facilities();
        $user = User::factory()->create();
        $this->submission($user, 'APPROVED');

        $this->actingAs($user)->get('/akun')->assertOk()->assertSee('Reputasi warga')->assertSee('Lv. 1 Warga Baru')->assertSee('50 poin')->assertSee('Penyumbang Pertama');

        $id = DB::table('place_submissions')->where('submitted_by', $user->id)->value('id');
        DB::table('place_submissions')->where('id', $id)->update(['status' => 'PENDING', 'place_id' => null, 'reviewed_by' => null, 'reviewed_at' => null]);
        $this->actingAs($user)->get(route('submissions.sent', $id))->assertOk()->assertSee('+50 poin')->assertSee('Bila usulan ini disetujui');
    }
}
