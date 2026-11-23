<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Support\Fixtures;
use Tests\TestCase;

/** Peta sebaran di beranda: sumber titik hanya tempat ACTIVE, ringkas, dan di-cache. */
class PlaceMapPointsTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    public function test_points_contain_only_active_places_in_compact_shape_for_guests(): void
    {
        $active = $this->place(['name' => 'Kopi Aktif', 'slug' => 'kopi-aktif', 'lat' => -6.8915, 'lng' => 107.6107]);
        $this->place(['name' => 'Masih Draf', 'status' => 'DRAFT']);
        $this->place(['name' => 'Sudah Tutup', 'status' => 'CLOSED']);

        $json = $this->getJson(route('map.points'))->assertOk()->json();

        $this->assertCount(1, $json['points']);
        $this->assertSame([-6.8915, 107.6107, 'Kopi Aktif', 'kopi-aktif', $active->category_id, $active->district_id, null, 0, null, null, 0], $json['points'][0]);
        $this->assertSame('Coblong', $json['districts'][$active->district_id]);
        $this->assertStringNotContainsString('Masih Draf', json_encode($json));
        $this->assertStringNotContainsString('Sudah Tutup', json_encode($json));
    }

    public function test_categories_come_with_distinct_colors_in_id_order(): void
    {
        $this->category('cafe');
        $this->category('kuliner');

        $categories = $this->getJson(route('map.points'))->assertOk()->json('categories');

        $this->assertSame(['Cafe', 'Kuliner'], array_column($categories, 'name'));
        $this->assertCount(2, array_unique(array_column($categories, 'color')));
        $this->assertMatchesRegularExpression('/^#[0-9a-f]{6}$/', $categories[0]['color']);
    }

    public function test_result_is_cached_until_the_cache_expires(): void
    {
        $this->place(['name' => 'Pertama']);
        $this->getJson(route('map.points'))->assertJsonCount(1, 'points');

        $this->place(['name' => 'Kedua']);
        $this->getJson(route('map.points'))->assertJsonCount(1, 'points');

        Cache::flush();
        $this->getJson(route('map.points'))->assertJsonCount(2, 'points');
    }

    public function test_home_page_has_the_map_section_with_its_data_urls(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('id="home-map"', false)
            ->assertSee('Peta sebaran tempat')
            ->assertSee('data-url="'.route('map.points').'"', false)
            ->assertSee('/tempat/__slug__', false);
    }

    public function test_home_map_has_the_category_filter_group_above_the_map(): void
    {
        $html = $this->get('/')->assertOk()
            ->assertSee('id="home-map-legend"', false)
            ->assertSee('aria-label="Saring peta menurut kategori"', false)
            ->getContent();

        $this->assertLessThan(strpos($html, 'id="home-map"'), strpos($html, 'id="home-map-legend"'));
    }

    public function test_points_carry_the_category_id_so_the_filter_can_group_them(): void
    {
        $cafe = $this->place(['name' => 'Kopi', 'category' => 'cafe']);
        $kuliner = $this->place(['name' => 'Warung', 'category' => 'kuliner']);

        $json = $this->getJson(route('map.points'))->assertOk()->json();
        $byName = collect($json['points'])->mapWithKeys(fn ($p) => [$p[2] => $p[4]]);

        $this->assertSame($cafe->category_id, $byName['Kopi']);
        $this->assertSame($kuliner->category_id, $byName['Warung']);
        $this->assertEqualsCanonicalizing([$cafe->category_id, $kuliner->category_id], array_column($json['categories'], 'id'));
    }

    public function test_points_carry_rating_and_review_count_for_the_popup_card(): void
    {
        $place = $this->place(['name' => 'Kopi Berrating']);
        $this->review(User::factory()->create(), $place, 5);
        $this->review(User::factory()->create(), $place, 4);
        $this->review(User::factory()->create(), $place, 4, ['status' => 'HIDDEN']); // tidak dihitung

        $point = $this->getJson(route('map.points'))->assertOk()->json('points.0');

        $this->assertSame(4.5, $point[6]);
        $this->assertSame(2, $point[7]);
    }

    public function test_search_map_markers_carry_the_popup_summary(): void
    {
        $place = $this->place(['name' => 'Kopi Peta Cari', 'category' => 'cafe']);
        $this->review(User::factory()->create(), $place, 4);

        $html = $this->get('/cari?q=kopi+peta&view=map')->assertOk()->getContent();
        preg_match('/data-markers="([^"]*)"/', $html, $m);
        $marker = json_decode(html_entity_decode($m[1]), true)[0];

        $this->assertSame('Kopi Peta Cari', $marker['name']);
        $this->assertSame('Cafe', $marker['category']);
        $this->assertSame('Coblong', $marker['district']);
        $this->assertSame(4, (int) $marker['rating']);
        $this->assertSame(1, $marker['reviews']);
        $this->assertSame(route('places.show', $place), $marker['url']);
    }

    public function test_place_summary_for_the_detail_window(): void
    {
        $this->travelTo(now('Asia/Jakarta')->next('Monday')->setTime(10, 0)); // Senin 10.00 WIB
        $this->facilities();
        $place = $this->place(['name' => 'Kopi Detail', 'slug' => 'kopi-detail', 'address' => 'Jl. Dago No. 1']);
        DB::statement("INSERT INTO place_facilities (place_id, facility_id, status) SELECT ?, id, CASE WHEN code = 'wifi' THEN 'AVAILABLE' ELSE 'UNKNOWN' END FROM facilities", [$place->id]);
        DB::table('opening_hours')->insert([
            ['place_id' => $place->id, 'weekday' => 1, 'opens_at' => '08:00', 'closes_at' => '22:00'],
            ['place_id' => $place->id, 'weekday' => 2, 'opens_at' => '00:00', 'closes_at' => '24:00'],
        ]);
        DB::table('place_prices')->insert(['place_id' => $place->id, 'min_price' => 15000, 'max_price' => 40000]);
        $this->review(User::factory()->create(), $place, 5);

        $json = $this->getJson(route('map.place', $place))->assertOk()->assertHeader('Cache-Control', 'no-store, private')->json();

        $this->assertSame('Kopi Detail', $json['name']);
        $this->assertSame(route('places.show', $place), $json['url']);
        $this->assertSame('Cafe', $json['category']);
        $this->assertSame('Coblong', $json['district']);
        $this->assertSame('Jl. Dago No. 1', $json['address']);
        $this->assertEquals(5.0, $json['rating']);
        $this->assertSame(1, $json['reviews']);
        $this->assertTrue($json['status']['open']);
        $this->assertSame(['08.00–22.00'], $json['hours_today']);
        $this->assertSame('Rp15.000 – Rp40.000', $json['price']);
        $this->assertSame(['Wi-Fi'], $json['facilities']);
        $this->assertStringStartsWith('https://www.google.com/maps/dir/?api=1&destination=', $json['directions']);
        $this->assertNull($json['favorite']); // tamu
        $this->assertSame(route('login'), $json['login_url']);

        $this->travel(1)->days(); // Selasa: 24 jam
        $this->assertSame(['24 jam'], $this->getJson(route('map.place', $place))->json('hours_today'));
    }

    public function test_place_summary_shows_favorite_state_and_hides_non_public_places(): void
    {
        $user = User::factory()->create();
        $place = $this->place(['name' => 'Kopi Favorit']);
        DB::table('favorites')->insert(['user_id' => $user->id, 'place_id' => $place->id]);

        $this->actingAs($user)->getJson(route('map.place', $place))->assertOk()->assertJson(['favorite' => true]);

        $this->getJson(route('map.place', $this->place(['status' => 'DRAFT'])))->assertNotFound();
        $this->getJson(route('map.place', $this->place(['status' => 'CLOSED'])))->assertNotFound();
        $this->getJson('/peta/tempat/tidak-ada')->assertNotFound();
    }

    public function test_maps_know_where_to_load_the_detail_window_from(): void
    {
        $this->place(['name' => 'Kopi Cari Detail', 'slug' => 'kopi-cari-detail']);

        $this->get('/')->assertOk()->assertSee('data-detail-url="'.route('map.place', ['place' => '__slug__']).'"', false);
        $html = $this->get('/cari?q=kopi+cari+detail&view=map')->assertOk()
            ->assertSee('data-detail-url="'.route('map.place', ['place' => '__slug__']).'"', false)->getContent();
        preg_match('/data-markers="([^"]*)"/', $html, $m);
        $this->assertSame('kopi-cari-detail', json_decode(html_entity_decode($m[1]), true)[0]['slug']);
    }

    public function test_search_page_does_not_load_the_home_map(): void
    {
        $this->get('/cari?q=kopi')->assertOk()->assertDontSee('id="home-map"', false);
    }
}
