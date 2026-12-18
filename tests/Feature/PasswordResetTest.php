<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\User;
use App\Services\AccountService;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Lupa kata sandi: tautan atur ulang lewat email, aman dari pengintaian email terdaftar dan pemalsuan Host. */
class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    private const NEUTRAL_MESSAGE = 'Jika email itu terdaftar, tautan untuk mengatur ulang kata sandi sudah dikirim';

    private function requestLinkFor(User $user, string $typedEmail): string
    {
        Notification::fake();
        $this->post('/lupa-kata-sandi', ['email' => $typedEmail])->assertSessionHas('status');

        $token = null;
        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use (&$token): bool {
            $token = $notification->token;

            return true;
        });

        return $token;
    }

    public function test_login_page_links_to_the_forgot_password_page(): void
    {
        $this->get('/masuk')->assertOk()->assertSee('Lupa kata sandi?')->assertSee(route('password.request'));
        $this->get('/lupa-kata-sandi')->assertOk()->assertSee('Kirim tautan atur ulang');
    }

    public function test_unknown_email_gets_the_same_answer_and_no_email_is_sent(): void
    {
        Notification::fake();
        User::factory()->withPassword()->create(['email' => 'ada@example.test']);

        $this->from('/lupa-kata-sandi')->post('/lupa-kata-sandi', ['email' => 'tidakada@example.test'])
            ->assertRedirect('/lupa-kata-sandi')
            ->assertSessionHas('status', fn (string $status): bool => str_starts_with($status, self::NEUTRAL_MESSAGE));

        Notification::assertNothingSent();
    }

    public function test_email_link_uses_app_url_even_when_the_host_header_is_spoofed(): void
    {
        config(['app.url' => 'https://ulinkabandung.test']);
        Notification::fake();
        $user = User::factory()->withPassword()->create(['email' => 'budi@example.test']);

        $this->post('http://evil.example/lupa-kata-sandi', ['email' => 'BUDI@Example.test'])
            ->assertSessionHas('status', fn (string $status): bool => str_starts_with($status, self::NEUTRAL_MESSAGE));

        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user): bool {
            $mail = $notification->toMail($user);
            $this->assertSame('Atur ulang kata sandi UlinKaBandung', $mail->subject);
            $this->assertStringStartsWith('https://ulinkabandung.test/atur-ulang-kata-sandi/', $mail->actionUrl);
            $this->assertStringNotContainsString('evil.example', $mail->actionUrl);

            return true;
        });
    }

    public function test_valid_link_sets_a_new_password_once_and_marks_the_email_verified(): void
    {
        $user = User::factory()->withPassword('Rahasia#2026')->unverified()->create(['email' => 'sari@example.test']);
        $token = $this->requestLinkFor($user, 'Sari@Example.test');

        $this->get(route('password.reset', ['token' => $token, 'email' => 'sari@example.test']))
            ->assertOk()->assertSee('Buat kata sandi baru')->assertSee('sari@example.test');

        $payload = ['token' => $token, 'email' => 'SARI@example.test', 'password' => 'KataBaru#2027', 'password_confirmation' => 'KataBaru#2027'];
        $this->post('/atur-ulang-kata-sandi', $payload)->assertRedirect(route('login'))->assertSessionHas('status');

        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => 'sari@example.test']);

        $this->post('/masuk', ['email' => 'sari@example.test', 'password' => 'Rahasia#2026'])->assertSessionHasErrors('email');
        $this->post('/masuk', ['email' => 'sari@example.test', 'password' => 'KataBaru#2027'])->assertRedirect();
        $this->assertAuthenticatedAs($user);

        // Tautan yang sama tidak bisa dipakai dua kali.
        $this->post('/keluar');
        $payload['password'] = $payload['password_confirmation'] = 'LainLagi#2028';
        $this->post('/atur-ulang-kata-sandi', $payload)->assertSessionHasErrors('email');
        $this->post('/masuk', ['email' => 'sari@example.test', 'password' => 'LainLagi#2028'])->assertSessionHasErrors('email');
    }

    public function test_wrong_token_weak_password_and_password_equal_to_email_are_rejected(): void
    {
        $user = User::factory()->withPassword('Rahasia#2026')->create(['email' => 'tono@example.test']);
        $token = $this->requestLinkFor($user, 'tono@example.test');

        $this->post('/atur-ulang-kata-sandi', ['token' => str_repeat('a', 64), 'email' => 'tono@example.test', 'password' => 'KataBaru#2027', 'password_confirmation' => 'KataBaru#2027'])
            ->assertSessionHasErrors('email');
        $this->post('/atur-ulang-kata-sandi', ['token' => $token, 'email' => 'tono@example.test', 'password' => 'pendek', 'password_confirmation' => 'pendek'])
            ->assertSessionHasErrors('password');
        $this->post('/atur-ulang-kata-sandi', ['token' => $token, 'email' => 'tono@example.test', 'password' => 'tono@example.test', 'password_confirmation' => 'tono@example.test'])
            ->assertSessionHasErrors('password');

        $this->post('/masuk', ['email' => 'tono@example.test', 'password' => 'Rahasia#2026'])->assertRedirect();
        $this->assertAuthenticatedAs($user);
    }

    public function test_deleted_accounts_get_no_link_and_their_pending_tokens_are_removed(): void
    {
        $user = User::factory()->withPassword()->create(['email' => 'pergi@example.test']);
        $this->requestLinkFor($user, 'pergi@example.test');
        $this->assertDatabaseHas('password_reset_tokens', ['email' => 'pergi@example.test']);

        app(AccountService::class)->anonymize($user);

        $this->assertSame(0, DB::table('password_reset_tokens')->count());

        Notification::fake();
        $this->post('/lupa-kata-sandi', ['email' => 'pergi@example.test'])->assertSessionHas('status');
        Notification::assertNothingSent();
    }

    public function test_without_email_delivery_the_page_offers_google_and_admin_and_sends_nothing(): void
    {
        config(['ulinkabandung.email_delivery' => false, 'ulinkabandung.contact_email' => 'pengelola@example.test']);
        Notification::fake();
        User::factory()->withPassword()->create(['email' => 'budi@example.test']);

        $this->get('/lupa-kata-sandi')->assertOk()
            ->assertSee('belum bisa mengirim email')
            ->assertSee(route('auth.google'))
            ->assertSee('mailto:pengelola@example.test')
            ->assertDontSee('Kirim tautan atur ulang');

        $this->post('/lupa-kata-sandi', ['email' => 'budi@example.test'])->assertRedirect(route('password.request'));

        Notification::assertNothingSent();
        $this->assertSame(0, DB::table('password_reset_tokens')->count());
    }

    public function test_admin_reset_link_is_shown_once_audited_and_sets_a_new_password_once(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->withPassword('Rahasia#2026')->create(['email' => 'rina@example.test', 'name' => 'Rina']);

        $this->actingAs($admin)->from(route('admin.users.index'))
            ->post(route('admin.users.password-link', $user))
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('password_reset_link');

        $url = session('password_reset_link')['url'];
        $this->assertStringStartsWith(url('/atur-ulang-kata-sandi/'), $url);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.password_reset_link_created', 'actor_id' => $admin->id, 'subject_id' => $user->id]);

        $this->get(route('admin.users.index'))->assertSee('Tautan atur ulang kata sandi untuk Rina');
        $this->get(route('admin.users.index'))->assertDontSee('Tautan atur ulang kata sandi untuk Rina');

        $this->post('/keluar');
        $token = basename((string) parse_url($url, PHP_URL_PATH));
        $payload = ['token' => $token, 'email' => 'rina@example.test', 'password' => 'KataBaru#2027', 'password_confirmation' => 'KataBaru#2027'];

        $this->post('/atur-ulang-kata-sandi', $payload)->assertRedirect(route('login'));
        $this->post('/atur-ulang-kata-sandi', $payload)->assertSessionHasErrors('email');

        $this->post('/masuk', ['email' => 'rina@example.test', 'password' => 'KataBaru#2027'])->assertRedirect();
        $this->assertAuthenticatedAs($user);
    }

    public function test_reset_links_are_admin_only_and_never_for_admin_accounts(): void
    {
        $admin = User::factory()->admin()->create();
        $otherAdmin = User::factory()->admin()->create();
        $user = User::factory()->withPassword()->create();

        $this->actingAs($user)->post(route('admin.users.password-link', $user))->assertForbidden();
        $this->actingAs($admin)->post(route('admin.users.password-link', $otherAdmin))->assertForbidden();
        $this->actingAs($admin)->post(route('admin.users.password-link', $admin))->assertForbidden();

        $this->assertSame(0, DB::table('password_reset_tokens')->count());
    }

    public function test_user_names_cannot_break_out_of_admin_confirm_dialogs(): void
    {
        $admin = User::factory()->admin()->create();
        User::factory()->withPassword()->create(['name' => "x');alert(1);('"]);

        $jsEscaped = 'x'.chr(92).'u0027);alert(1);('.chr(92).'u0027';

        $this->actingAs($admin)->get(route('admin.users.index'))->assertOk()
            ->assertDontSee("');alert(1);('", false)
            ->assertSee($jsEscaped, false);

        Category::create(['code' => 'XSS01', 'name' => "x');alert(1);('"]);
        $this->get(route('admin.categories.index'))->assertOk()
            ->assertDontSee("confirm('Hapus kategori x&#039;", false)
            ->assertSee($jsEscaped, false);
    }
}
