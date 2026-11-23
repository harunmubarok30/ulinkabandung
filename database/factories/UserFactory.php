<?php

namespace Database\Factories;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    public function definition(): array
    {
        return [
            'google_sub' => (string) fake()->unique()->numerify('####################'),
            'email' => fake()->unique()->safeEmail(),
            'name' => fake()->name(),
            'avatar_url' => null,
            'last_login_at' => now(),
            'email_verified_at' => now(),
        ];
    }

    /** Akun kata sandi yang belum memverifikasi email (belum boleh masuk). */
    public function unverified(): static
    {
        return $this->state(fn () => ['email_verified_at' => null]);
    }

    /** Pemilik Tempat (peran saja; kepemilikan tempat tetap lewat place_ownerships VERIFIED). */
    public function owner(): static
    {
        return $this->state(fn () => ['role' => UserRole::OWNER]);
    }

    public function admin(): static
    {
        return $this->state(fn () => ['role' => UserRole::ADMIN]);
    }

    /** Akun email + kata sandi tanpa Google. */
    public function withPassword(string $password = 'Rahasia#2026'): static
    {
        return $this->state(fn () => ['google_sub' => null, 'password' => $password]);
    }

    /** Akun yang dihapus pemiliknya (FC-13): identitas kosong, role kembali USER (invarian 33). */
    public function anonymized(): static
    {
        return $this->state(fn () => [
            'google_sub' => null,
            'email' => null,
            'name' => 'Pengguna terhapus',
            'avatar_url' => null,
            'role' => UserRole::USER,
            'anonymized_at' => now(),
        ]);
    }
}
