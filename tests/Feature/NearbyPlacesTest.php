<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\Fixtures;
use Tests\TestCase;

/** Terdekat (Near Me): hanya tampil bila lokasi pengguna diketahui; urut jarak, dengan jangkauan dan filter. */
class NearbyPlacesTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    /** Pengguna berdiri di pusat Kota Bandung. */
    private const HERE = 'lat=-6.9175&lng=107.6191';

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_without_location_the_page_only_asks_for_permission_and_lists_no_places(): void
    {
        $this->place(['name' => 'Kopi Dekat Sekali', 'lat' => -6.9180, 'lng' => 107.6191]);

        $this->get('/terdekat')->assertOk()
            ->assertSee('Aktifkan lokasi untuk melihat tempat terdekat')
            ->assertSee('tidak disimpan di server')
            ->assertDontSee('Kopi Dekat Sekali');
    }

    public function test_places_are_sorted_by_distance_with_distance_shown_and_limited_by_radius(): void
    {
        $this->place(['name' => 'Jauh Delapan Km', 'lat' => -6.9900, 'lng' => 107.6191]);
        $this->place(['name' => 'Sedang Dua Km', 'lat' => -6.9355, 'lng' => 107.6191]);
        $this->place(['name' => 'Dekat Tiga Ratus', 'lat' => -6.9200, 'lng' => 107.6191]);

        $this->get('/terdekat?'.self::HERE)->assertOk()
            ->assertSeeInOrder(['Dekat Tiga Ratus', 'Sedang Dua Km'])
            ->assertDontSee('Jauh Delapan Km')
            ->assertSee('276 m') // jarak (spheroid WGS84) ditampilkan pada kartu
            ->assertSee('2,0 km')
            ->assertSee('2 tempat dalam 3 km');

        $this->get('/terdekat?'.self::HERE.'&radius=10000')
            ->assertSeeInOrder(['Dekat Tiga Ratus', 'Sedang Dua Km', 'Jauh Delapan Km']);
    }

    public function test_only_active_places_appear(): void
    {
        $this->place(['name' => 'Tempat Aktif', 'lat' => -6.9180, 'lng' => 107.6191]);
        $this->place(['name' => 'Tempat Draf', 'lat' => -6.9180, 'lng' => 107.6191, 'status' => 'DRAFT']);
        $this->place(['name' => 'Tempat Tutup', 'lat' => -6.9180, 'lng' => 107.6191, 'status' => 'CLOSED']);

        $this->get('/terdekat?'.self::HERE)->assertSee('Tempat Aktif')->assertDontSee('Tempat Draf')->assertDontSee('Tempat Tutup');
    }

    public function test_category_and_open_now_filters_apply(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-04 10:00', 'Asia/Jakarta')); // Rabu 10.00 WIB
        $cafe = $this->place(['name' => 'Kafe Buka', 'category' => 'cafe', 'lat' => -6.9180, 'lng' => 107.6191]);
        $this->place(['name' => 'Taman Tanpa Jam', 'category' => 'nongkrong', 'lat' => -6.9181, 'lng' => 107.6191]);
        DB::table('opening_hours')->insert(['place_id' => $cafe->id, 'weekday' => 3, 'opens_at' => '08:00', 'closes_at' => '22:00']);

        $this->get('/terdekat?'.self::HERE.'&category=nongkrong')->assertSee('Taman Tanpa Jam')->assertDontSee('Kafe Buka');
        $this->get('/terdekat?'.self::HERE.'&open_now=1')->assertSee('Kafe Buka')->assertDontSee('Taman Tanpa Jam');
    }

    public function test_empty_result_offers_a_larger_radius(): void
    {
        $this->place(['name' => 'Agak Jauh', 'lat' => -6.9700, 'lng' => 107.6191]); // ≈ 5,8 km

        $this->get('/terdekat?'.self::HERE)->assertOk()
            ->assertSee('Belum ada tempat dalam jangkauan ini')
            ->assertSee('Perbesar ke 5 km')
            ->assertDontSee('Agak Jauh');
    }

    public function test_user_far_outside_the_service_area_gets_a_clear_notice(): void
    {
        $this->district();
        $this->place(['name' => 'Kopi Bandung']);

        $this->get('/terdekat?lat=-6.2000&lng=106.8166')->assertOk() // Jakarta
            ->assertSee('Lokasi Anda di luar area layanan')
            ->assertDontSee('Kopi Bandung');
    }

    public function test_invalid_location_or_filters_are_rejected(): void
    {
        $this->from('/terdekat')->get('/terdekat?lat=abc&lng=107.6')->assertSessionHasErrors('lat');
        $this->from('/terdekat')->get('/terdekat?lat=-6.9')->assertSessionHasErrors('lng'); // harus berpasangan
        $this->from('/terdekat')->get('/terdekat?lat=-96.9&lng=107.6')->assertSessionHasErrors('lat');
        $this->from('/terdekat')->get('/terdekat?'.self::HERE.'&radius=999999')->assertSessionHasErrors('radius');
        $this->from('/terdekat')->get('/terdekat?'.self::HERE.'&category=tidak-ada')->assertSessionHasErrors('category');
    }

    public function test_page_is_public_and_linked_from_navigation_and_home(): void
    {
        $this->get('/terdekat')->assertOk()->assertSee('Terdekat');
        $this->get('/')->assertOk()->assertSee(route('nearby'), false)->assertSee('Tempat terdekat dari saya');
    }

    public function test_results_are_paginated_and_keep_the_location_in_page_links(): void
    {
        for ($i = 1; $i <= 22; $i++) {
            $this->place(['name' => "Tempat Ke-$i", 'lat' => -6.9175 - ($i * 0.0001), 'lng' => 107.6191]);
        }

        $page = $this->get('/terdekat?'.self::HERE)->assertOk()->assertSee('22 tempat dalam 3 km');
        $page->assertSee('page=2', false)->assertSee('lat=-6.9175', false);
        $this->get('/terdekat?'.self::HERE.'&page=2')->assertSee('Tempat Ke-22')->assertDontSee('Tempat Ke-1<', false);
    }
}
