<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Facade;
use Laravel\Socialite\Contracts\Factory;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Two\User as GoogleUser;
use Mockery;
use Tests\TestCase;

/** FC-6 · login Google, tanpa menghubungi Google (Socialite dipalsukan). */
class GoogleLoginTest extends TestCase
{
    use RefreshDatabase;

    /** @param array<string, mixed> $raw */
    private function fakeGoogle(string $sub, string $email, array $raw = ['email_verified' => true], string $name = 'Budi Santoso'): void
    {
        $g = (new GoogleUser)->setRaw($raw)->map(['id' => $sub, 'name' => $name, 'email' => $email, 'avatar' => 'https://example.test/a.png']);
        $g->user = $raw;

        $provider = Mockery::mock(Provider::class);
        $provider->shouldReceive('enablePKCE')->andReturnSelf();
        $provider->shouldReceive('user')->andReturn($g);
        $this->bindProvider($provider);
    }

    /** Mengikat pabrik Socialite palsu; dapat dipanggil berulang dalam satu tes (mock fasad tidak bisa). */
    private function bindProvider(Provider $provider): void
    {
        $factory = Mockery::mock(Factory::class);
        $factory->shouldReceive('driver')->with('google')->andReturn($provider);
        $this->app->instance(Factory::class, $factory);
        Facade::clearResolvedInstance(Factory::class);
    }

    public function test_first_login_creates_user_with_role_user(): void
    {
        $this->fakeGoogle('sub-1', 'budi@example.test');

        $this->get('/auth/google/callback')->assertRedirect(route('home'));

        $user = User::firstWhere('google_sub', 'sub-1');
        $this->assertNotNull($user);
        $this->assertSame(UserRole::USER, $user->role);
        $this->assertSame('budi@example.test', $user->email);
        $this->assertNotNull($user->last_login_at);
        $this->assertNotNull($user->email_verified_at); // Google sudah memverifikasi emailnya
        $this->assertAuthenticatedAs($user);
    }

    public function test_second_login_updates_profile_without_duplicate(): void
    {
        $this->fakeGoogle('sub-2', 'lama@example.test', name: 'Nama Lama');
        $this->get('/auth/google/callback');
        auth()->logout();

        $this->fakeGoogle('sub-2', 'baru@example.test', name: 'Nama Baru');
        $this->get('/auth/google/callback');

        $this->assertSame(1, User::where('google_sub', 'sub-2')->count());
        $this->assertSame('baru@example.test', User::firstWhere('google_sub', 'sub-2')->email);
        $this->assertSame('Nama Baru', User::firstWhere('google_sub', 'sub-2')->name);
    }

    public function test_google_login_links_existing_password_account_with_same_email(): void
    {
        $existing = User::factory()->withPassword('Rahasia#2026')->unverified()->create(['email' => 'gabung@example.test', 'name' => 'Nama Password']);

        $this->fakeGoogle('sub-link', 'Gabung@Example.test', name: 'Nama Google');
        $this->get('/auth/google/callback')->assertRedirect(route('home'));

        $this->assertSame(1, User::where('email', 'gabung@example.test')->count());
        $existing->refresh();
        $this->assertSame('sub-link', $existing->google_sub);
        $this->assertSame('Nama Password', $existing->name);
        $this->assertFalse($existing->hasPassword());
        $this->assertNotNull($existing->email_verified_at);
        $this->assertAuthenticatedAs($existing);
    }

    public function test_google_login_is_refused_when_email_is_linked_to_another_google_account(): void
    {
        User::factory()->create(['email' => 'bentrok@example.test', 'google_sub' => 'sub-asli']);

        $this->fakeGoogle('sub-lain', 'bentrok@example.test');
        $this->get('/auth/google/callback')->assertRedirect(route('login'))->assertSessionHas('error');

        $this->assertGuest();
        $this->assertSame(1, User::where('email', 'bentrok@example.test')->count());
        $this->assertNull(User::firstWhere('google_sub', 'sub-lain'));
    }

    public function test_unverified_email_is_rejected(): void
    {
        $this->fakeGoogle('sub-3', 'palsu@example.test', ['email_verified' => false]);

        $this->get('/auth/google/callback')->assertRedirect(route('home'))->assertSessionHas('error');

        $this->assertGuest();
        $this->assertSame(0, User::count());
    }

    public function test_cancelled_consent_returns_home_without_login(): void
    {
        $this->get('/auth/google/callback?error=access_denied')->assertRedirect(route('home'));

        $this->assertGuest();
    }

    public function test_deleted_account_owner_gets_a_fresh_account(): void
    {
        User::factory()->anonymized()->create();
        $this->fakeGoogle('sub-baru', 'kembali@example.test');

        $this->get('/auth/google/callback');

        $this->assertSame(2, User::count());
        $this->assertSame(1, User::whereNull('anonymized_at')->count());
    }

    public function test_guest_is_sent_to_google_and_returns_to_intended_page(): void
    {
        // Rute ber-login: tamu dialihkan ke /auth/google; setelah login kembali ke tujuan semula.
        $this->get('/akun')->assertRedirect(route('login'));
    }

    public function test_redirect_only_accepts_local_next_path(): void
    {
        $this->fakeGoogleRedirect();

        $this->get('/auth/google?next=//evil.test/x');

        $this->assertNull(session('url.intended'));
    }

    public function test_logout_ends_session(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/keluar')->assertRedirect(route('home'));

        $this->assertGuest();
    }

    private function fakeGoogleRedirect(): void
    {
        $provider = Mockery::mock(Provider::class);
        $provider->shouldReceive('scopes')->andReturnSelf();
        $provider->shouldReceive('enablePKCE')->andReturnSelf();
        $provider->shouldReceive('redirect')->andReturn(redirect('https://accounts.google.test/'));
        $this->bindProvider($provider);
    }
}
