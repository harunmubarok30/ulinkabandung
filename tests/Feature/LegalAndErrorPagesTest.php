<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

/** Kesiapan publikasi: email kontak pengelola di halaman legal dan halaman error berbahasa Indonesia yang tidak membocorkan detail teknis. */
class LegalAndErrorPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_privacy_and_terms_show_the_contact_email_when_configured(): void
    {
        config(['ulinkabandung.contact_email' => 'pengelola@ulinkabandung.test']);

        $this->get('/privasi')->assertOk()
            ->assertSee('mengirim email ke pengelola di pengelola@ulinkabandung.test')
            ->assertSee('mailto:pengelola@ulinkabandung.test', false);
        $this->get('/syarat')->assertOk()->assertSee('Kontak pengelola');
    }

    public function test_privacy_falls_back_to_generic_text_without_a_contact_email(): void
    {
        config(['ulinkabandung.contact_email' => null]);

        $this->get('/privasi')->assertOk()
            ->assertSee('dengan menghubungi pengelola aplikasi')
            ->assertDontSee('Kontak pengelola')
            ->assertDontSee('mailto:', false);
    }

    public function test_missing_page_shows_the_indonesian_404_page(): void
    {
        $this->get('/halaman-yang-tidak-ada')->assertNotFound()
            ->assertSee('Halaman tidak ditemukan')
            ->assertSee('Ke Beranda')
            ->assertSee('noindex', false);
    }

    public function test_error_pages_are_indonesian_leak_nothing_and_never_query_the_database(): void
    {
        config(['app.debug' => false]);
        Route::middleware('web')->get('/_uji/gagal', fn () => throw new RuntimeException('DB_PASSWORD=rahasia di /var/www/app.php'));
        Route::middleware('web')->get('/_uji/{code}', fn (int $code) => abort($code))->whereNumber('code');

        DB::enableQueryLog();

        $this->get('/_uji/gagal')->assertStatus(500)
            ->assertSee('Terjadi gangguan')
            ->assertDontSee('DB_PASSWORD')
            ->assertDontSee('RuntimeException')
            ->assertDontSee('/var/www');

        $this->get('/_uji/403')->assertForbidden()->assertSee('Akses ditolak');
        $this->get('/_uji/419')->assertStatus(419)->assertSee('Halaman kedaluwarsa');
        $this->get('/_uji/429')->assertStatus(429)->assertSee('Terlalu banyak percobaan');
        $this->get('/_uji/503')->assertStatus(503)->assertSee('Sedang perawatan');
        $this->get('/_uji/405')->assertStatus(405)->assertSee('Permintaan tidak dapat diproses');
        $this->get('/_uji/502')->assertStatus(502)->assertSee('Terjadi gangguan');

        $this->assertSame([], DB::getQueryLog());
    }
}
