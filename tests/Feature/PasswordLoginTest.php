<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\TestCase;

/** FC-6 (perluasan) · login dan daftar dengan email + kata sandi, dan pemasangan kata sandi di halaman Akun. */
class PasswordLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_and_register_pages_render(): void
    {
        $this->get('/masuk')->assertOk()->assertSee('Masuk dengan Google');
        $this->get('/daftar')->assertOk();
    }

    private function register(string $email = 'Budi@Example.test', string $name = 'Budi'): TestResponse
    {
        return $this->post('/daftar', ['name' => $name, 'email' => $email, 'password' => 'Rahasia#2026', 'password_confirmation' => 'Rahasia#2026', 'role' => 'ADMIN']);
    }

    public function test_without_email_delivery_sign_up_is_google_only_but_existing_accounts_still_log_in(): void
    {
        config(['ulinkabandung.email_delivery' => false, 'ulinkabandung.require_email_verification' => false]);
        Notification::fake();

        $this->get('/daftar')->assertOk()
            ->assertSee('Daftar dengan Google')
            ->assertSee(route('auth.google'))
            ->assertDontSee('action="'.route('register.store').'"', false)
            ->assertDontSee('Ulangi kata sandi');

        $this->register('palsu@example.test')->assertForbidden();
        $this->assertDatabaseMissing('users', ['email' => 'palsu@example.test']);
        $this->assertGuest();
        Notification::assertNothingSent();

        $user = User::factory()->withPassword('Rahasia#2026')->create(['email' => 'lama@example.test']);
        $this->post('/masuk', ['email' => 'lama@example.test', 'password' => 'Rahasia#2026'])->assertRedirect();
        $this->assertAuthenticatedAs($user);
    }

    public function test_user_registers_with_role_user_and_must_verify_email_before_logging_in(): void
    {
        Notification::fake();

        $this->register()->assertRedirect(route('login'))->assertSessionHas('status');

        $user = User::where('email', 'budi@example.test')->firstOrFail();
        $this->assertSame(UserRole::USER, $user->role);
        $this->assertNull($user->google_sub);
        $this->assertNull($user->email_verified_at);
        $this->assertNotSame('Rahasia#2026', $user->password);
        $this->assertGuest();
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_demo_mode_logs_the_new_user_in_at_once_without_sending_email(): void
    {
        config(['ulinkabandung.require_email_verification' => false]);
        Notification::fake();

        $this->register()->assertRedirect(route('home'))->assertSessionHas('status');

        $user = User::where('email', 'budi@example.test')->firstOrFail();
        $this->assertSame(UserRole::USER, $user->role); // peran tetap USER walau diminta ADMIN
        $this->assertNotNull($user->email_verified_at);
        $this->assertAuthenticatedAs($user);
        Notification::assertNothingSent();
    }

    public function test_demo_mode_lets_an_existing_unverified_account_log_in_and_marks_it_verified(): void
    {
        config(['ulinkabandung.require_email_verification' => false]);
        $user = User::factory()->withPassword('Rahasia#2026')->unverified()->create(['email' => 'lama@example.test']);

        $this->post('/masuk', ['email' => 'lama@example.test', 'password' => 'Rahasia#2026'])->assertRedirect(route('home'));

        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->email_verified_at);

        // Kata sandi salah tetap ditolak pada mode demo.
        $this->post('/keluar');
        $this->post('/masuk', ['email' => 'lama@example.test', 'password' => 'salah-sekali'])->assertSessionHasErrors('email');
    }

    public function test_auth_pages_hide_verification_text_in_demo_mode_and_show_it_otherwise(): void
    {
        $this->get('/daftar')->assertSee('tautan verifikasi');
        $this->get('/masuk')->assertSee('Belum menerima email verifikasi?');

        config(['ulinkabandung.require_email_verification' => false]);
        $this->get('/daftar')->assertDontSee('tautan verifikasi')->assertSee('langsung masuk');
        $this->get('/masuk')->assertDontSee('Belum menerima email verifikasi?');
    }

    public function test_unverified_account_cannot_log_in_but_verified_one_can(): void
    {
        $user = User::factory()->withPassword('Rahasia#2026')->unverified()->create(['email' => 'belum@example.test']);

        $this->post('/masuk', ['email' => 'belum@example.test', 'password' => 'Rahasia#2026'])
            ->assertSessionHasErrors('email')->assertSessionHas('unverified_email', 'belum@example.test');
        $this->assertGuest();

        // Kata sandi salah tetap mendapat jawaban yang sama dengan akun lain: status verifikasi tidak bocor.
        $this->post('/masuk', ['email' => 'belum@example.test', 'password' => 'salah-sekali'])
            ->assertSessionHasErrors(['email' => 'Email atau kata sandi salah.'])->assertSessionMissing('unverified_email');

        $user->markEmailAsVerified();
        $this->post('/masuk', ['email' => 'belum@example.test', 'password' => 'Rahasia#2026'])->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_signed_link_verifies_email_and_wrong_or_unsigned_links_do_not(): void
    {
        $user = User::factory()->withPassword('Rahasia#2026')->unverified()->create();
        $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), ['id' => $user->id, 'hash' => sha1($user->email)]);

        $this->get(preg_replace('/signature=[^&]+/', 'signature=palsu', $url))->assertRedirect(route('login'))->assertSessionHas('error');
        $this->assertNull($user->fresh()->email_verified_at);

        $wrongHash = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), ['id' => $user->id, 'hash' => sha1('lain@example.test')]);
        $this->get($wrongHash)->assertRedirect(route('login'))->assertSessionHas('error');
        $this->assertNull($user->fresh()->email_verified_at);

        $expired = URL::temporarySignedRoute('verification.verify', now()->subMinute(), ['id' => $user->id, 'hash' => sha1($user->email)]);
        $this->get($expired)->assertRedirect(route('login'))->assertSessionHas('error');

        $this->get($url)->assertRedirect(route('login'))->assertSessionHas('status');
        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->assertGuest();
    }

    public function test_resend_gives_the_same_answer_for_any_email_and_is_rate_limited(): void
    {
        Notification::fake();
        $user = User::factory()->withPassword('Rahasia#2026')->unverified()->create(['email' => 'kirim@example.test']);
        User::factory()->withPassword('Rahasia#2026')->create(['email' => 'sudah@example.test']);

        foreach (['kirim@example.test', 'sudah@example.test', 'tidakada@example.test'] as $email) {
            $this->from('/masuk')->post('/email/verifikasi/kirim-ulang', ['email' => $email])
                ->assertRedirect('/masuk')->assertSessionHas('status', 'Jika email itu terdaftar dan belum diverifikasi, tautan baru sudah dikirim. Periksa kotak masuk dan folder spam.');
        }
        Notification::assertSentToTimes($user, VerifyEmail::class, 1);
        Notification::assertNothingSentTo(User::firstWhere('email', 'sudah@example.test'));

        foreach (range(1, 4) as $i) {
            $this->post('/email/verifikasi/kirim-ulang', ['email' => 'kirim@example.test']);
        }
        Notification::assertSentToTimes($user, VerifyEmail::class, 3);
    }

    public function test_registering_again_replaces_an_unverified_account_but_never_a_verified_one(): void
    {
        Notification::fake();
        $this->register('korban@example.test', 'Penyerang')->assertRedirect(route('login'));
        $squatter = User::firstWhere('email', 'korban@example.test');

        $this->register('korban@example.test', 'Pemilik Asli')->assertRedirect(route('login'))->assertSessionHasNoErrors();

        $this->assertSame(1, User::where('email', 'korban@example.test')->count());
        $owner = User::firstWhere('email', 'korban@example.test');
        $this->assertNotSame($squatter->id, $owner->id);
        $this->assertSame('Pemilik Asli', $owner->name);

        $owner->markEmailAsVerified();
        $this->register('korban@example.test', 'Orang Lain')->assertSessionHasErrors('email');
        $this->assertSame('Pemilik Asli', User::firstWhere('email', 'korban@example.test')->name);
    }

    public function test_registration_survives_mail_failure_and_asks_to_resend(): void
    {
        $this->mock(Dispatcher::class, fn ($mock) => $mock->shouldReceive('send')->andThrow(new RuntimeException('SMTP mati')));

        $this->register()->assertRedirect(route('login'))->assertSessionHas('error')->assertSessionHas('unverified_email', 'budi@example.test');

        $this->assertDatabaseHas('users', ['email' => 'budi@example.test']);
    }

    public function test_admin_created_accounts_are_verified_and_can_log_in_at_once(): void
    {
        $this->actingAs(User::factory()->admin()->create())->post('/admin/pengguna', [
            'name' => 'Mod', 'email' => 'mod-baru@example.test', 'role' => 'OWNER', 'password' => 'Rahasia#2026', 'password_confirmation' => 'Rahasia#2026',
        ]);
        $this->post('/keluar');

        $this->assertNotNull(User::firstWhere('email', 'mod-baru@example.test')->email_verified_at);
        $this->post('/masuk', ['email' => 'mod-baru@example.test', 'password' => 'Rahasia#2026'])->assertRedirect(route('home'));
    }

    public function test_verify_command_marks_an_account_verified(): void
    {
        $user = User::factory()->withPassword('Rahasia#2026')->unverified()->create(['email' => 'cli@example.test']);

        $this->artisan('user:verify', ['email' => 'CLI@example.test'])->assertSuccessful();
        $this->assertNotNull($user->fresh()->email_verified_at);

        $this->artisan('user:verify', ['email' => 'tidakada@example.test'])->assertFailed();
    }

    public function test_register_rejects_duplicate_email_ignoring_case_and_weak_password(): void
    {
        User::factory()->create(['email' => 'ada@example.test']);

        $this->post('/daftar', ['name' => 'X', 'email' => 'ADA@example.test', 'password' => 'Rahasia#2026', 'password_confirmation' => 'Rahasia#2026'])
            ->assertSessionHasErrors('email');
        $this->post('/daftar', ['name' => 'X', 'email' => 'baru@example.test', 'password' => 'pendek', 'password_confirmation' => 'pendek'])
            ->assertSessionHasErrors('password');

        $this->assertGuest();
    }

    public function test_password_must_meet_the_standard_rules(): void
    {
        $weak = [
            'Pendek#1a' => 'kurang dari 10 karakter',
            'tanpahurufbesar#1' => 'tanpa huruf besar',
            'TANPAHURUFKECIL#1' => 'tanpa huruf kecil',
            'TanpaAngka#Sandi' => 'tanpa angka',
            'TanpaSimbol2026x' => 'tanpa simbol',
        ];

        // Nilai array hanya keterangan mengapa kata sandi itu lemah; yang diperiksa adalah penolakannya.
        foreach (array_keys($weak) as $password) {
            $this->post('/daftar', ['name' => 'X', 'email' => 'x@example.test', 'password' => $password, 'password_confirmation' => $password])
                ->assertSessionHasErrors('password');
        }
        $this->assertGuest();

        $this->post('/daftar', ['name' => 'X', 'email' => 'x@example.test', 'password' => 'Bandung#2026!', 'password_confirmation' => 'Bandung#2026!'])
            ->assertSessionHasNoErrors();
        $this->assertGuest();
        $this->assertDatabaseHas('users', ['email' => 'x@example.test', 'email_verified_at' => null]);
    }

    public function test_password_cannot_equal_email_or_current_password(): void
    {
        $this->post('/daftar', ['name' => 'X', 'email' => 'Sama#2026abc@example.test', 'password' => 'Sama#2026abc@example.test', 'password_confirmation' => 'Sama#2026abc@example.test'])
            ->assertSessionHasErrors('password');

        $user = User::factory()->withPassword('Rahasia#2026')->create();
        $this->actingAs($user)->put('/akun/password', ['current_password' => 'Rahasia#2026', 'password' => 'Rahasia#2026', 'password_confirmation' => 'Rahasia#2026'])
            ->assertSessionHasErrors('password');
    }

    public function test_login_works_for_each_role(): void
    {
        foreach (['USER' => User::factory(), 'OWNER' => User::factory()->owner(), 'ADMIN' => User::factory()->admin()] as $role => $factory) {
            $user = $factory->withPassword('Rahasia#2026')->create();

            $this->post('/masuk', ['email' => strtoupper($user->email), 'password' => 'Rahasia#2026'])->assertRedirect(route('home'));

            $this->assertAuthenticatedAs($user);
            $this->assertSame($role, $user->fresh()->role->value);
            $this->post('/keluar');
        }
    }

    public function test_wrong_password_unknown_email_and_google_only_account_are_rejected_alike(): void
    {
        User::factory()->withPassword('Rahasia#2026')->create(['email' => 'a@example.test']);
        User::factory()->create(['email' => 'g@example.test']);

        foreach ([['a@example.test', 'salah-salah'], ['nobody@example.test', 'Rahasia#2026'], ['g@example.test', 'Rahasia#2026']] as [$email, $password]) {
            $this->post('/masuk', ['email' => $email, 'password' => $password])
                ->assertSessionHasErrors(['email' => 'Email atau kata sandi salah.']);
            $this->assertGuest();
        }
    }

    public function test_anonymized_account_cannot_log_in(): void
    {
        $user = User::factory()->withPassword('Rahasia#2026')->create(['email' => 'hapus@example.test']);
        $this->actingAs($user)->delete('/akun', ['confirm' => 'HAPUS'])->assertRedirect(route('home'));

        $fresh = $user->fresh();
        $this->assertNull($fresh->password);
        $this->assertNull($fresh->email);

        $this->post('/masuk', ['email' => 'hapus@example.test', 'password' => 'Rahasia#2026'])->assertSessionHasErrors('email');
    }

    public function test_login_updates_last_login_and_redirects_to_intended_page(): void
    {
        $user = User::factory()->withPassword('Rahasia#2026')->create(['last_login_at' => now()->subDay()]);

        $this->get('/masuk?next=/favorit');
        $this->post('/masuk', ['email' => $user->email, 'password' => 'Rahasia#2026'])->assertRedirect(url('/favorit'));

        $this->assertTrue($user->fresh()->last_login_at->isToday());
    }

    public function test_google_only_user_can_add_password_without_current_one(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->put('/akun/password', ['password' => 'Rahasia#2026', 'password_confirmation' => 'Rahasia#2026'])
            ->assertSessionHasNoErrors();

        $this->assertTrue($user->fresh()->hasPassword());
    }

    public function test_changing_existing_password_requires_current_password(): void
    {
        $user = User::factory()->withPassword('Rahasia#2026')->create();

        $this->actingAs($user)->put('/akun/password', ['current_password' => 'keliru-sekali', 'password' => 'Baru#Sandi2026', 'password_confirmation' => 'Baru#Sandi2026'])
            ->assertSessionHasErrors('current_password');
        $this->put('/akun/password', ['current_password' => 'Rahasia#2026', 'password' => 'Baru#Sandi2026', 'password_confirmation' => 'Baru#Sandi2026'])
            ->assertSessionHasNoErrors();

        $this->post('/keluar');
        $this->post('/masuk', ['email' => $user->email, 'password' => 'Baru#Sandi2026'])->assertRedirect(route('home'));
    }
}
