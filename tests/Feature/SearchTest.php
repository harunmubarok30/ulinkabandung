<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\Fixtures;
use Tests\TestCase;

/** FC-2 · cari & filter tempat (US1). */
class SearchTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function hours($place, int $weekday, string $opens, string $closes): void
    {
        DB::table('opening_hours')->insert(['place_id' => $place->id, 'weekday' => $weekday, 'opens_at' => $opens, 'closes_at' => $closes]);
    }

    public function test_home_shows_categories_and_popular_places(): void
    {
        $this->category('cafe');
        $this->place(['name' => 'Kopi Populer']);

        $this->get('/')->assertOk()->assertSee('Mau jalan-jalan ke mana')->assertSee('Kopi Populer')->assertSee('Cafe');
    }

    public function test_search_by_name_returns_only_active_places(): void
    {
        $this->place(['name' => 'Kopi Aktif']);
        $this->place(['name' => 'Kopi Draft', 'status' => 'DRAFT']);
        $this->place(['name' => 'Kopi Tutup', 'status' => 'CLOSED']);
        $this->place(['name' => 'Bakso Lain']);

        $this->get('/cari?q=kopi')->assertOk()
            ->assertSee('Kopi Aktif')->assertDontSee('Kopi Draft')->assertDontSee('Kopi Tutup')->assertDontSee('Bakso Lain')
            ->assertSee('1 tempat ditemukan');
    }

    public function test_like_wildcards_in_query_are_literal(): void
    {
        // Jauh dari pusat kota agar tidak muncul sebagai saran terdekat saat hasil kosong.
        $this->place(['name' => 'Kopi Satu', 'lat' => -6.80]);

        $this->get('/cari?q=%25')->assertOk()->assertDontSee('Lihat Detail')->assertSee('0 tempat ditemukan');
    }

    public function test_filters_by_category_and_district(): void
    {
        $this->place(['name' => 'Cafe Coblong', 'category' => 'cafe']);
        $this->place(['name' => 'Warung Coblong', 'category' => 'kuliner']);

        $this->get('/cari?category=kuliner')->assertSee('Warung Coblong')->assertDontSee('Cafe Coblong');
        $this->get('/cari?district='.$this->district())->assertSee('Cafe Coblong')->assertSee('Warung Coblong');
    }

    public function test_unknown_category_is_rejected(): void
    {
        $this->from('/cari')->get('/cari?category=tidak-ada')->assertSessionHasErrors('category');
    }

    public function test_suitability_filter_needs_three_votes(): void
    {
        $few = $this->place(['name' => 'Sepi Suara']);
        $many = $this->place(['name' => 'Ramai Suara']);
        DB::table('place_suitabilities')->insert([
            ['place_id' => $few->id, 'tag' => 'NUGAS', 'vote_count' => 2],
            ['place_id' => $many->id, 'tag' => 'NUGAS', 'vote_count' => 3],
        ]);

        $this->get('/cari?suitability=NUGAS')->assertSee('Ramai Suara')->assertDontSee('Sepi Suara');
    }

    public function test_suitability_filter_suggests_logical_categories_without_any_votes(): void
    {
        $this->place(['name' => 'Kopi Berdua', 'category' => 'cafe']);
        $this->place(['name' => 'Taman Belajar', 'category' => 'nongkrong']);
        $this->place(['name' => 'Rumah Makan Keluarga', 'category' => 'kuliner']);
        $this->place(['name' => 'Wisata Bukit', 'category' => 'wisata']);

        $this->get('/cari?suitability=PASANGAN')->assertSee('Kopi Berdua')->assertDontSee('Taman Belajar')->assertDontSee('Rumah Makan Keluarga');
        $this->get('/cari?suitability=NUGAS')->assertSee('Taman Belajar')->assertDontSee('Kopi Berdua')->assertDontSee('Wisata Bukit');
        $this->get('/cari?suitability=KELUARGA')->assertSee('Rumah Makan Keluarga')->assertDontSee('Kopi Berdua')->assertDontSee('Taman Belajar');
        $this->get('/cari?suitability=ROMBONGAN')->assertSee('Rumah Makan Keluarga')->assertSee('Wisata Bukit')->assertDontSee('Kopi Berdua');
    }

    public function test_suitability_votes_still_add_places_outside_the_suggested_categories(): void
    {
        $this->place(['name' => 'Kafe Favorit Pelajar', 'category' => 'cafe']);
        $voted = $this->place(['name' => 'Kuliner Tenang Nugas', 'category' => 'kuliner']);
        DB::table('place_suitabilities')->insert(['place_id' => $voted->id, 'tag' => 'NUGAS', 'vote_count' => 3]);

        $this->get('/cari?suitability=NUGAS')->assertSee('Kuliner Tenang Nugas')->assertDontSee('Kafe Favorit Pelajar');
    }

    public function test_home_explains_which_categories_a_suitability_chip_shows(): void
    {
        $this->category('cafe');

        $this->get('/')->assertOk()->assertSee('Menampilkan: Cafe', false);
        $this->get('/cari?suitability=PASANGAN')->assertOk();
    }

    public function test_open_now_filter_uses_wib_clock(): void
    {
        // Rabu 4 Nov 2026, 10.00 WIB (= 03.00 UTC).
        Carbon::setTestNow(Carbon::parse('2026-11-04 10:00', 'Asia/Jakarta'));
        $open = $this->place(['name' => 'Sedang Buka']);
        $closed = $this->place(['name' => 'Sedang Tutup']);
        $unknown = $this->place(['name' => 'Jam Tidak Diketahui']);
        $this->hours($open, 3, '08:00', '22:00');
        $this->hours($closed, 3, '13:00', '22:00');

        $this->get('/cari?open_now=1')->assertSee('Sedang Buka')->assertDontSee('Sedang Tutup')->assertDontSee('Jam Tidak Diketahui');
    }

    public function test_open_now_handles_hours_past_midnight(): void
    {
        // Kamis 5 Nov 2026, 01.00 WIB: rentang Rabu 18.00–02.00 masih berlaku.
        Carbon::setTestNow(Carbon::parse('2026-11-05 01:00', 'Asia/Jakarta'));
        $bar = $this->place(['name' => 'Bar Malam']);
        $this->hours($bar, 3, '18:00', '02:00');

        $this->get('/cari?open_now=1')->assertSee('Bar Malam');

        Carbon::setTestNow(Carbon::parse('2026-11-05 03:00', 'Asia/Jakarta'));
        $this->get('/cari?open_now=1')->assertSee('0 tempat ditemukan');
    }

    public function test_empty_result_offers_three_nearby_places_and_submission_link(): void
    {
        foreach (range(1, 5) as $i) {
            $this->place(['name' => "Tetangga $i", 'lat' => -6.8915 - $i * 0.001]);
        }

        $this->get('/cari?q=tidakadayangcocok')->assertOk()
            ->assertSee('Tidak ada tempat yang cocok')
            ->assertSee('Tempat terdekat')
            // Titik acuan = pusat kota (-6,9175); yang paling selatan paling dekat, jadi 5, 4, 3 terpilih.
            ->assertSee('Tetangga 5')->assertSee('Tetangga 4')->assertSee('Tetangga 3')
            ->assertDontSee('Tetangga 2')->assertDontSee('Tetangga 1')
            ->assertSee(route('submissions.create'));
    }

    public function test_nearby_ignores_places_beyond_five_kilometres(): void
    {
        $this->place(['name' => 'Jauh Sekali', 'lat' => -6.80, 'lng' => 107.61]); // ± 10 km dari pusat kota

        $this->get('/cari?q=tidakada')->assertDontSee('Tempat terdekat');
    }

    public function test_map_view_renders_markers(): void
    {
        $this->place(['name' => 'Di Peta']);

        $response = $this->get('/cari?view=map')->assertOk()->assertSee('id="map"', false);
        $this->assertStringContainsString('Di Peta', html_entity_decode($response->getContent()));
    }

    public function test_search_is_public_but_other_pages_need_login(): void
    {
        $this->get('/cari')->assertOk();
        $this->get('/favorit')->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get('/favorit')->assertOk();
    }
}
