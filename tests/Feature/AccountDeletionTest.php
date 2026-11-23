<?php

namespace Tests\Feature;

use App\Jobs\PurgeUserFilesJob;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Support\Fixtures;
use Tests\TestCase;

/** FC-13 · hapus akun & data pribadi (US7). */
class AccountDeletionTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    private function recent(User $user): User
    {
        $user->forceFill(['last_login_at' => now()])->save();

        return $user;
    }

    public function test_account_is_anonymized_and_session_ended(): void
    {
        Queue::fake();
        $user = $this->recent(User::factory()->create(['name' => 'Siti', 'avatar_url' => 'https://x.test/a.png']));
        $place = $this->place();
        DB::table('favorites')->insert(['user_id' => $user->id, 'place_id' => $place->id]);

        $this->actingAs($user)
            ->delete('/akun', ['confirm' => 'HAPUS'])
            ->assertRedirect(route('home'));

        $user->refresh();
        $this->assertGuest();
        $this->assertNull($user->google_sub);
        $this->assertNull($user->email);
        $this->assertNull($user->avatar_url);
        $this->assertSame('Pengguna terhapus', $user->name);
        $this->assertNotNull($user->anonymized_at);
        $this->assertSame(0, DB::table('favorites')->where('user_id', $user->id)->count());
        $this->assertSame(1, AuditLog::where('action', 'user.anonymized')->count());
        Queue::assertPushed(PurgeUserFilesJob::class);
    }

    public function test_confirmation_must_be_typed(): void
    {
        $user = $this->recent(User::factory()->create());

        $this->actingAs($user)->delete('/akun', ['confirm' => 'hapus'])->assertSessionHasErrors('confirm');

        $this->assertNull($user->fresh()->anonymized_at);
    }

    public function test_old_login_is_sent_to_reauthenticate(): void
    {
        $user = User::factory()->create(['last_login_at' => now()->subMinutes(16)]);

        $this->actingAs($user)->delete('/akun', ['confirm' => 'HAPUS'])
            ->assertRedirect(route('login', ['ulang' => 1]));

        $this->assertNull($user->fresh()->anonymized_at);
    }

    public function test_reviews_kept_by_default_and_ratings_unchanged(): void
    {
        Queue::fake();
        $user = $this->recent(User::factory()->create());
        $place = $this->place();
        $this->review($user, $place, 4);

        $this->actingAs($user)->delete('/akun', ['confirm' => 'HAPUS']);

        $this->assertSame(1, DB::table('reviews')->where('place_id', $place->id)->count());
        $this->assertSame(1, $place->fresh()->review_count);
    }

    public function test_reviews_deleted_on_request_and_rating_recomputed(): void
    {
        Queue::fake();
        $user = $this->recent(User::factory()->create());
        $other = User::factory()->create();
        $place = $this->place();
        $this->review($user, $place, 1);
        $this->review($other, $place, 5);
        $this->assertSame(6, $place->fresh()->rating_sum);

        $this->actingAs($user)->delete('/akun', ['confirm' => 'HAPUS', 'delete_reviews' => '1']);

        $place->refresh();
        $this->assertSame(1, $place->review_count);
        $this->assertSame(5, $place->rating_sum);
    }

    public function test_pending_submissions_and_ownerships_are_deleted(): void
    {
        Queue::fake();
        $user = $this->recent(User::factory()->create());
        $place = $this->place();
        DB::table('place_ownerships')->insert([
            'place_id' => $place->id, 'user_id' => $user->id, 'status' => 'PENDING', 'evidence_path' => 'evidence/a.pdf',
        ]);

        $this->actingAs($user)->delete('/akun', ['confirm' => 'HAPUS']);

        $this->assertSame(0, DB::table('place_ownerships')->where('user_id', $user->id)->count());
        Queue::assertPushed(PurgeUserFilesJob::class, fn ($job) => $job->evidencePaths === ['evidence/a.pdf']);
    }

    public function test_last_admin_cannot_delete_account(): void
    {
        $admin = $this->recent(User::factory()->admin()->create());

        $this->actingAs($admin)->delete('/akun', ['confirm' => 'HAPUS'])->assertForbidden();

        $this->assertNull($admin->fresh()->anonymized_at);
    }

    public function test_admin_with_another_admin_can_delete_and_becomes_user(): void
    {
        Queue::fake();
        User::factory()->admin()->create();
        $admin = $this->recent(User::factory()->admin()->create());

        $this->actingAs($admin)->delete('/akun', ['confirm' => 'HAPUS'])->assertRedirect(route('home'));

        $this->assertSame('USER', $admin->fresh()->role->value);
    }

    public function test_session_on_another_device_ends_after_deletion(): void
    {
        $user = User::factory()->anonymized()->create();

        $this->actingAs($user)->get('/akun')->assertRedirect(route('login'));

        $this->assertGuest();
    }
}
