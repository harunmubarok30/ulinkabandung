<?php

namespace Tests\Feature;

use App\Services\PlaceQueryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Fixtures;
use Tests\TestCase;

/** Teks antarmuka berbahasa Indonesia: tidak boleh ada kunci terjemahan mentah (mis. "pagination.next") di layar. */
class LocalizationTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    public function test_pagination_links_are_in_indonesian_not_raw_translation_keys(): void
    {
        foreach (range(1, PlaceQueryService::PER_PAGE + 1) as $i) {
            $this->place(['name' => "Kopi Halaman $i"]);
        }

        $page = $this->get('/cari?q=Kopi')->assertOk();

        $page->assertSee('Berikutnya')->assertDontSee('pagination.next')->assertDontSee('pagination.previous');
        $this->get('/cari?q=Kopi&page=2')->assertOk()->assertSee('Sebelumnya')->assertDontSee('pagination.');
    }

    public function test_pagination_summary_words_are_translated(): void
    {
        $this->assertSame('Menampilkan', __('Showing'));
        $this->assertSame('dari', __('of'));
        $this->assertSame('hasil', __('results'));
        $this->assertSame('Navigasi halaman', __('Pagination Navigation'));
        $this->assertSame('Terlalu banyak percobaan masuk. Coba lagi dalam 30 detik.', __('auth.throttle', ['seconds' => 30]));
    }

    public function test_guests_see_register_link_in_the_header_on_every_screen_size(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<a href="[^"]*\/daftar" class="inline-flex[^"]*">Daftar<\/a>/', $html);
        $this->assertStringNotContainsString('hidden rounded-lg px-3 py-2 hover:bg-stone-100 sm:inline">Daftar', $html);
    }
}
