<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Tiap rute ber-throttle punya penghitung sendiri. Tanpa awalan, Laravel memakai satu penghitung per IP
 * untuk semua rute `throttle:N,M`, sehingga membuka banyak halaman membuat login atau kirim usulan ditolak 429.
 */
class RateLimitIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_browsing_does_not_use_up_the_login_limit(): void
    {
        for ($i = 0; $i < 15; $i++) {
            $this->get('/cari?q=kopi')->assertOk();
            $this->get('/terdekat')->assertOk();
        }

        $this->post('/masuk', ['email' => 'tidak-ada@example.test', 'password' => 'salah-salah'])
            ->assertStatus(302); // gagal login biasa, bukan 429
    }

    public function test_login_limit_itself_still_applies(): void
    {
        $statuses = [];
        for ($i = 0; $i < 12; $i++) {
            $statuses[] = $this->post('/masuk', ['email' => 'tidak-ada@example.test', 'password' => 'salah-salah'])->getStatusCode();
        }

        $this->assertContains(429, $statuses);
        $this->assertSame(302, $statuses[0]);
    }
}
