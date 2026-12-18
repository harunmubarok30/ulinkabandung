<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AccountService;
use App\Services\TwoFactorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/** Verifikasi dua langkah (MFA): pemasangan, login dua langkah, kode cadangan, batas percobaan, wajib hanya untuk Admin, dan reset. */
class TwoFactorAuthTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Rahasia#2026';

    private function codeAt(string $secret, int $offset = 0): string
    {
        return app(Google2FA::class)->oathTotp($secret, intdiv(time(), 30) + $offset);
    }

    /** @return array{0: string, 1: list<string>} rahasia dan kode cadangan */
    private function enableFor(User $user): array
    {
        $secret = app(TwoFactorService::class)->newSecret();
        $user->forceFill(['two_factor_secret' => $secret, 'two_factor_confirmed_at' => now(), 'two_factor_last_step' => null])->save();

        return [$secret, app(TwoFactorService::class)->regenerateRecoveryCodes($user)];
    }

    private function passwordLogin(User $user): void
    {
        $this->post(route('login.store'), ['email' => $user->email, 'password' => self::PASSWORD]);
    }

    public function test_user_with_password_enables_mfa_and_secret_is_stored_encrypted(): void
    {
        $user = User::factory()->withPassword(self::PASSWORD)->create();

        $this->actingAs($user)->get(route('account.security'))->assertOk()->assertSee('Pasang verifikasi dua langkah')->assertSee('data:image/svg+xml;base64,', false);
        $secret = session('two_factor.setup_secret');

        $this->post(route('account.security.store'), ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertFalse($user->fresh()->hasTwoFactorEnabled());

        $this->post(route('account.security.store'), ['code' => $this->codeAt($secret)])
            ->assertRedirect(route('account.security'))->assertSessionHas('recovery_codes');

        $user->refresh();
        $this->assertTrue($user->hasTwoFactorEnabled());
        $this->assertSame($secret, $user->two_factor_secret);
        $this->assertNotSame($secret, DB::table('users')->where('id', $user->id)->value('two_factor_secret'));
        $this->assertSame(TwoFactorService::RECOVERY_CODE_COUNT, $user->recoveryCodes()->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.two_factor_enabled', 'subject_id' => $user->id]);
    }

    public function test_password_login_waits_for_code_and_the_same_code_cannot_be_reused(): void
    {
        $user = User::factory()->withPassword(self::PASSWORD)->create();
        [$secret] = $this->enableFor($user);
        $code = $this->codeAt($secret);

        $this->post(route('login.store'), ['email' => $user->email, 'password' => self::PASSWORD])->assertRedirect(route('two-factor.challenge'));
        $this->assertGuest();
        $this->get(route('account.show'))->assertRedirect(route('login'));

        $this->post(route('two-factor.verify'), ['code' => $code])->assertRedirect(route('account.show'));
        $this->assertAuthenticatedAs($user);

        $this->post(route('logout'));
        $this->passwordLogin($user);
        $this->post(route('two-factor.verify'), ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_recovery_code_works_once(): void
    {
        $user = User::factory()->withPassword(self::PASSWORD)->create();
        [, $codes] = $this->enableFor($user);

        $this->passwordLogin($user);
        $this->post(route('two-factor.verify'), ['code' => strtoupper($codes[0])])->assertSessionHas('status');
        $this->assertAuthenticatedAs($user);
        $this->assertSame(TwoFactorService::RECOVERY_CODE_COUNT - 1, app(TwoFactorService::class)->remainingRecoveryCodes($user));

        $this->post(route('logout'));
        $this->passwordLogin($user);
        $this->post(route('two-factor.verify'), ['code' => $codes[0]])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_five_wrong_codes_lock_the_challenge(): void
    {
        $user = User::factory()->withPassword(self::PASSWORD)->create();
        [$secret] = $this->enableFor($user);

        $this->passwordLogin($user);
        for ($i = 0; $i < 5; $i++) {
            $this->post(route('two-factor.verify'), ['code' => '000000']);
        }

        $this->post(route('two-factor.verify'), ['code' => $this->codeAt($secret)])->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_challenge_needs_a_fresh_password_step(): void
    {
        $user = User::factory()->withPassword(self::PASSWORD)->create();
        [$secret] = $this->enableFor($user);

        $this->get(route('two-factor.challenge'))->assertRedirect(route('login'));
        $this->post(route('two-factor.verify'), ['code' => $this->codeAt($secret)])->assertRedirect(route('login'));

        $this->passwordLogin($user);
        $this->travel(6)->minutes();
        $this->post(route('two-factor.verify'), ['code' => $this->codeAt($secret)])->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_admin_and_owner_with_password_must_set_up_mfa_but_google_only_accounts_are_not_forced(): void
    {
        $admin = User::factory()->admin()->withPassword(self::PASSWORD)->create();
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertRedirect(route('account.security'));
        $this->get(route('account.security'))->assertOk();

        $this->enableFor($admin);
        $this->get(route('admin.dashboard'))->assertOk();

        $owner = User::factory()->owner()->withPassword(self::PASSWORD)->create();
        $this->actingAs($owner)->get(route('account.show'))->assertOk();
        $this->get(route('account.security'))->assertOk()->assertSee('Pasang verifikasi dua langkah');

        $googleAdmin = User::factory()->admin()->create();
        $this->actingAs($googleAdmin)->get(route('admin.dashboard'))->assertOk();
        $this->get(route('account.security'))->assertOk()->assertSee('Akun ini masuk lewat Google');
    }

    public function test_user_can_turn_mfa_off_with_password_but_admin_cannot(): void
    {
        $user = User::factory()->withPassword(self::PASSWORD)->create();
        $this->enableFor($user);
        $this->actingAs($user)->delete(route('account.security.destroy'), ['current_password' => 'salah'])->assertSessionHasErrors('current_password');
        $this->delete(route('account.security.destroy'), ['current_password' => self::PASSWORD])->assertSessionHas('status');
        $this->assertFalse($user->fresh()->hasTwoFactorEnabled());
        $this->assertSame(0, $user->recoveryCodes()->count());

        $admin = User::factory()->admin()->withPassword(self::PASSWORD)->create();
        $this->enableFor($admin);
        $this->actingAs($admin)->delete(route('account.security.destroy'), ['current_password' => self::PASSWORD])->assertSessionHasErrors('current_password');
        $this->assertTrue($admin->fresh()->hasTwoFactorEnabled());
    }

    public function test_regenerating_recovery_codes_invalidates_the_old_ones(): void
    {
        $user = User::factory()->withPassword(self::PASSWORD)->create();
        [, $old] = $this->enableFor($user);

        $this->actingAs($user)->post(route('account.security.recovery'), ['current_password' => self::PASSWORD])->assertSessionHas('recovery_codes');
        $this->assertFalse(app(TwoFactorService::class)->useRecoveryCode($user, $old[0]));
    }

    public function test_admin_can_reset_another_users_mfa_and_the_server_command_can_too(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->withPassword(self::PASSWORD)->create();
        $this->enableFor($user);

        $this->actingAs($admin)->get(route('admin.users.index'))->assertSee('Reset MFA');
        $this->post(route('admin.users.two-factor', $user))->assertSessionHas('status');
        $this->assertFalse($user->fresh()->hasTwoFactorEnabled());
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.two_factor_disabled', 'subject_id' => $user->id, 'actor_id' => $admin->id]);
        $this->post(route('admin.users.two-factor', $user))->assertForbidden();

        $this->enableFor($user);
        $this->artisan('user:mfa-reset', ['email' => strtoupper($user->email)])->assertSuccessful();
        $this->assertFalse($user->fresh()->hasTwoFactorEnabled());
    }

    public function test_deleting_the_account_removes_mfa_data(): void
    {
        $user = User::factory()->withPassword(self::PASSWORD)->create();
        $this->enableFor($user);

        app(AccountService::class)->anonymize($user);

        $this->assertNull(DB::table('users')->where('id', $user->id)->value('two_factor_secret'));
        $this->assertSame(0, DB::table('two_factor_recovery_codes')->where('user_id', $user->id)->count());
    }
}
