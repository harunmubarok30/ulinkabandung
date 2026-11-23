<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** FC-12B · atur peran pengguna. */
class UserRoleTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_promote_user_and_audit_is_written(): void
    {
        $admin = User::factory()->admin()->create();
        $target = User::factory()->create();

        $this->actingAs($admin)->post("/admin/pengguna/{$target->id}/peran", ['role' => 'OWNER'])
            ->assertRedirect()->assertSessionHas('status');

        $this->assertSame(UserRole::OWNER, $target->fresh()->role);
        $log = AuditLog::where('action', 'user.role_changed')->firstOrFail();
        // jsonb tidak menjaga urutan kunci, jadi bandingkan isinya (bukan urutannya).
        $this->assertEquals(['from' => 'USER', 'to' => 'OWNER'], $log->payload);
        $this->assertSame($admin->id, $log->actor_id);
    }

    public function test_place_owner_and_user_cannot_open_admin_pages(): void
    {
        $this->actingAs(User::factory()->owner()->create())->get('/admin/pengguna')->assertForbidden();
        $this->actingAs(User::factory()->create())->get('/admin/pengguna')->assertForbidden();
    }

    public function test_admin_cannot_change_own_role(): void
    {
        $admin = User::factory()->admin()->create();
        User::factory()->admin()->create();

        $this->actingAs($admin)->post("/admin/pengguna/{$admin->id}/peran", ['role' => 'USER'])->assertForbidden();

        $this->assertSame(UserRole::ADMIN, $admin->fresh()->role);
    }

    public function test_last_admin_cannot_be_demoted_via_command(): void
    {
        $admin = User::factory()->admin()->create(['email' => 'a@example.test']);

        $this->artisan('user:role', ['email' => 'a@example.test', 'role' => 'USER'])->assertFailed();

        $this->assertSame(UserRole::ADMIN, $admin->fresh()->role);
    }

    public function test_command_sets_first_admin_without_actor(): void
    {
        $user = User::factory()->create(['email' => 'budi@example.test']);

        $this->artisan('user:role', ['email' => 'budi@example.test', 'role' => 'admin'])->assertSuccessful();

        $this->assertSame(UserRole::ADMIN, $user->fresh()->role);
        $this->assertNull(AuditLog::where('action', 'user.role_changed')->first()->actor_id);
    }

    public function test_command_rejects_unknown_role_and_user(): void
    {
        User::factory()->create(['email' => 'budi@example.test']);

        $this->artisan('user:role', ['email' => 'budi@example.test', 'role' => 'BOSS'])->assertFailed();
        $this->artisan('user:role', ['email' => 'tidak@ada.test', 'role' => 'ADMIN'])->assertFailed();
    }

    public function test_anonymized_account_cannot_get_a_role(): void
    {
        $admin = User::factory()->admin()->create();
        $gone = User::factory()->anonymized()->create();

        $this->actingAs($admin)->post("/admin/pengguna/{$gone->id}/peran", ['role' => 'OWNER'])->assertForbidden();
    }
}
