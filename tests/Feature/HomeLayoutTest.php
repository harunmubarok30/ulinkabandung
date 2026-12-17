<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\User;
use App\Services\PlaceQueryService;
use App\Support\CategoryPalette;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\Fixtures;
use Tests\TestCase;

/** Beranda: hero, baris Populer, Jelajah cepat, peta, Rekomendasi, dan navigasi bawah di HP. */
class HomeLayoutTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    public function test_popular_orders_by_reviews_then_data_completeness(): void
    {
        $bare = $this->place(['name' => 'Tanpa Data']);
        $withHours = $this->place(['name' => 'Ada Jam']);
        DB::table('opening_hours')->insert(['place_id' => $withHours->id, 'weekday' => 1, 'opens_at' => '08:00', 'closes_at' => '17:00']);
        $complete = $this->place(['name' => 'Lengkap']);
        DB::table('opening_hours')->insert(['place_id' => $complete->id, 'weekday' => 1, 'opens_at' => '08:00', 'closes_at' => '17:00']);
        DB::table('place_prices')->insert(['place_id' => $complete->id, 'min_price' => 10000, 'max_price' => 20000, 'updated_at' => now()]);
        $reviewed = $this->place(['name' => 'Direview']);
        $this->review(User::factory()->create(), $reviewed, 4);

        $names = app(PlaceQueryService::class)->popular(4)->pluck('name')->all();

        $this->assertSame(['Direview', 'Lengkap', 'Ada Jam', 'Tanpa Data'], $names);
        $this->assertNotNull($bare);
    }

    public function test_home_has_all_sections_and_area_shortcuts_link_to_search(): void
    {
        $place = $this->place(['name' => 'Kopi Pojok']);

        $this->get('/')->assertOk()
            ->assertSee('Mau jalan-jalan ke mana di Bandung hari ini?')
            ->assertSee('Populer di Bandung')
            ->assertSee('Kategori pilihan')
            ->assertSee('Jelajah per kecamatan')
            ->assertSee('Peta sebaran tempat')
            ->assertSee('Rekomendasi untukmu')
            ->assertSee('Coblong')
            ->assertSee('district='.$place->district_id, false)
            ->assertSee('Kopi Pojok');
    }

    public function test_place_cards_use_their_category_color_from_the_shared_palette(): void
    {
        $this->place(['name' => 'Kopi Warna']);
        $color = CategoryPalette::for(Category::orderBy('id')->get())[Category::where('code', 'cafe')->value('id')];

        $this->get('/')->assertOk()->assertSee('linear-gradient(135deg, '.$color, false);
    }

    public function test_place_cards_show_the_generic_category_cover_and_say_it_is_an_illustration(): void
    {
        $this->place(['name' => 'Kopi Sampul', 'category' => 'cafe']);
        $this->place(['name' => 'Bakso Sampul', 'category' => 'kuliner']);

        $html = $this->get('/')->assertOk()->assertSee('Ilustrasi kategori')->getContent();
        $this->assertStringContainsString('images/stitch/cafe.jpg', $html);
        $this->assertStringContainsString('images/stitch/kuliner.jpg', $html);
        // Sampul hanya hiasan: tidak dijadikan "foto" tempat (alt kosong).
        $this->assertStringNotContainsString('alt="Kopi Sampul"', $html);
        $this->assertSame(asset('images/stitch/cafe.jpg'), Category::where('code', 'cafe')->first()->coverUrl());
        $this->assertNull((new Category(['code' => 'tidak-ada', 'name' => 'X']))->coverUrl());
    }

    public function test_palette_gives_distinct_colors_in_order_and_wraps_around(): void
    {
        $categories = collect(range(1, 10))->map(fn ($i) => (object) ['id' => $i]);

        $colors = CategoryPalette::for($categories);

        $this->assertCount(10, $colors);
        $this->assertSame(CategoryPalette::COLORS[0], $colors[1]);
        $this->assertCount(count(CategoryPalette::COLORS), array_unique(array_slice($colors, 0, count(CategoryPalette::COLORS))));
        $this->assertSame($colors[1], $colors[count(CategoryPalette::COLORS) + 1]);
    }

    public function test_bottom_navigation_is_on_public_pages_but_not_in_the_admin_panel(): void
    {
        $this->get('/')->assertOk()->assertSee('aria-label="Navigasi utama"', false)
            ->assertSee('Beranda')->assertSee('Jelajah')->assertSee('Usulkan')->assertSee('Tersimpan')->assertSee('Masuk');
        $this->get('/cari?q=kopi')->assertOk()->assertSee('aria-label="Navigasi utama"', false);

        $user = User::factory()->create();
        $this->actingAs($user)->get('/')->assertOk()->assertSee('Akun');

        $this->actingAs(User::factory()->admin()->create())->get('/admin')->assertOk()->assertDontSee('aria-label="Navigasi utama"', false);
    }

    public function test_every_page_has_loading_indicator_and_footer_without_course_note(): void
    {
        foreach (['/', '/cari', '/masuk'] as $url) {
            $this->get($url)->assertOk()
                ->assertSee('id="page-loader"', false)
                ->assertSee('Memuat…')
                ->assertDontSee('proyek kuliah')
                ->assertDontSee('Universitas Widyatama');
        }
    }

    public function test_phone_shows_six_busiest_districts_and_a_picker_with_every_district(): void
    {
        foreach (range(1, 8) as $i) {
            $west = 107.50 + $i * 0.02;
            $districtId = $this->district("Kecamatan Uji $i", '32739'.str_pad((string) $i, 2, '0', STR_PAD_LEFT), $west, $west + 0.01);
            foreach (range(1, 9 - $i) as $n) {
                DB::table('places')->where('id', $this->place(['name' => "Tempat $i-$n"])->id)->update(['district_id' => $districtId]);
            }
        }

        $html = $this->get('/')->assertOk()->getContent();
        $section = substr($html, strpos($html, 'Jelajah per kecamatan'), strpos($html, 'id="peta"') - strpos($html, 'Jelajah per kecamatan'));

        // 8 chip, 2 di antaranya disembunyikan di HP (hanya 6 teramai yang tampil).
        $this->assertSame(8, substr_count($section, 'href="'.route('search').'?district='));
        $this->assertSame(2, substr_count($section, 'hidden sm:inline-flex'));
        // Pilihan khusus HP memuat semua kecamatan dan membuka hasil pencarian.
        $this->assertStringContainsString('action="'.route('search').'"', $section);
        $this->assertStringContainsString('name="district"', $section);
        $districtCount = DB::table('districts')->count();
        $this->assertStringContainsString("Semua kecamatan ($districtCount)", $section);
        $this->assertSame($districtCount + 1, substr_count($section, '<option'));
    }

    public function test_account_button_signals_that_it_opens_a_menu(): void
    {
        $html = $this->actingAs(User::factory()->create(['name' => 'Faisal']))->get('/')->assertOk()->getContent();
        $button = substr($html, strpos($html, 'aria-haspopup="menu"') - 200, 2000);

        $this->assertStringContainsString('aria-controls="menu-akun"', $button);
        $this->assertStringContainsString('aria-label="Menu akun Faisal"', $button);
        $this->assertStringContainsString('sm:hidden" aria-hidden="true">Menu</span>', $button); // label teks di HP
        $this->assertStringContainsString('m6 9 6 6 6-6', $button); // panah bawah
        $this->assertStringContainsString('id="menu-akun"', $html);
    }

    public function test_viewport_meta_supports_notched_phones(): void
    {
        $this->get('/')->assertSee('viewport-fit=cover', false);
    }

    public function test_home_banner_explains_the_app_and_links_each_category(): void
    {
        $this->place(['name' => 'Kopi Pojok']);

        $this->get('/')->assertOk()
            ->assertSee('Cari dan ulas tempat di Bandung')
            ->assertSee('bagikan ulasanmu')
            ->assertSee(route('search', ['category' => 'cafe']), false);
    }

    public function test_opening_logo_appears_only_on_the_home_page(): void
    {
        $this->get('/')->assertOk()->assertSee('id="splash"', false);
        $this->get(route('explore'))->assertOk()->assertDontSee('id="splash"', false);
        $this->get(route('privacy'))->assertOk()->assertDontSee('id="splash"', false);
    }
}
