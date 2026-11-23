<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\PlaceAggregateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\Fixtures;
use Tests\TestCase;

/** FC-3A–3D · halaman detail tempat (US2, US6). */
class PlaceDetailTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_active_place_shows_basics_and_missing_data_messages(): void
    {
        $place = $this->place(['name' => 'Kopi Detail']);

        $this->get("/tempat/{$place->slug}")->assertOk()
            ->assertSee('Kopi Detail')
            ->assertSee('Harga belum tersedia')
            ->assertSee('Jam buka belum tersedia')
            ->assertSee('Belum ada foto')
            ->assertSee('Belum ada review');
    }

    public function test_draft_is_404_closed_has_notice_and_unknown_slug_is_404(): void
    {
        $draft = $this->place(['status' => 'DRAFT']);
        $closed = $this->place(['name' => 'Kafe Lama', 'status' => 'CLOSED']);

        $this->get("/tempat/{$draft->slug}")->assertNotFound();
        $this->get('/tempat/tidak-ada-slug')->assertNotFound();
        $this->get("/tempat/{$closed->slug}")->assertOk()->assertSee('Tempat sudah tutup')->assertSee('Kafe Lama');
    }

    public function test_price_range_is_formatted_and_stale_after_ninety_days(): void
    {
        $fresh = $this->place();
        $stale = $this->place();
        DB::table('place_prices')->insert([
            ['place_id' => $fresh->id, 'min_price' => 25000, 'max_price' => 60000, 'updated_at' => now()->subDays(10)],
            ['place_id' => $stale->id, 'min_price' => 10000, 'max_price' => 20000, 'updated_at' => now()->subDays(100)],
        ]);

        $this->get("/tempat/{$fresh->slug}")->assertSee('Rp25.000 – Rp60.000')->assertDontSee('Perlu diperbarui');
        $this->get("/tempat/{$stale->slug}")->assertSee('Rp10.000 – Rp20.000')->assertSee('Perlu diperbarui');
    }

    public function test_open_status_label_and_overnight_hours(): void
    {
        $place = $this->place();
        DB::table('opening_hours')->insert([
            ['place_id' => $place->id, 'weekday' => 3, 'opens_at' => '10:00', 'closes_at' => '22:00'],
            ['place_id' => $place->id, 'weekday' => 5, 'opens_at' => '18:00', 'closes_at' => '02:00'],
        ]);

        Carbon::setTestNow(Carbon::parse('2026-11-04 15:00', 'Asia/Jakarta')); // Rabu
        $this->get("/tempat/{$place->slug}")->assertSee('Buka sekarang · tutup 22.00');

        Carbon::setTestNow(Carbon::parse('2026-11-04 23:00', 'Asia/Jakarta'));
        $this->get("/tempat/{$place->slug}")->assertSee('Tutup · buka lagi Jumat 18.00');

        Carbon::setTestNow(Carbon::parse('2026-11-07 01:00', 'Asia/Jakarta')); // Sabtu dini hari, lanjutan Jumat
        $this->get("/tempat/{$place->slug}")->assertSee('Buka sekarang · tutup 02.00');
    }

    public function test_source_attribution_differs_for_osm_and_community(): void
    {
        $osm = $this->place(['source' => 'ADMIN']);
        DB::table('places')->where('id', $osm->id)->update(['source' => 'OSM', 'osm_type' => 'node', 'osm_id' => 123]);
        $community = $this->place(['source' => 'KOMUNITAS']);

        $this->get("/tempat/{$osm->slug}")->assertSee('OpenStreetMap contributors')->assertSee('(ODbL)');
        $this->get("/tempat/{$community->slug}")->assertSee('Ditambahkan oleh komunitas UlinKaBandung');
    }

    public function test_suitability_chips_appear_only_with_three_votes(): void
    {
        $place = $this->place();
        foreach (range(1, 3) as $i) {
            $r = $this->review(User::factory()->create(), $place);
            DB::table('review_suitabilities')->insert(['review_id' => $r->id, 'tag' => 'NUGAS']);
        }
        $other = $this->review(User::factory()->create(), $place);
        DB::table('review_suitabilities')->insert(['review_id' => $other->id, 'tag' => 'KELUARGA']);
        app(PlaceAggregateService::class)->refresh($place->id);

        $page = $this->get("/tempat/{$place->slug}")->assertOk();
        $page->assertSee('Cocok untuk')->assertSee('Nugas');
        $this->assertStringNotContainsString('Keluarga (1)', $page->getContent());
    }

    public function test_facilities_and_access_info_show_status_with_yes_for_access(): void
    {
        $this->facilities();
        $place = $this->place();
        $wifi = DB::table('facilities')->where('code', 'wifi')->value('id');
        $mobil = DB::table('facilities')->where('code', 'parkir_mobil')->value('id');
        DB::table('place_facilities')->insert([
            ['place_id' => $place->id, 'facility_id' => $wifi, 'status' => 'AVAILABLE'],
            ['place_id' => $place->id, 'facility_id' => $mobil, 'status' => 'AVAILABLE'],
        ]);

        $this->get("/tempat/{$place->slug}")->assertSee('Wi-Fi')->assertSee('Tersedia')->assertSee('Parkir mobil')->assertSee('Ya');
    }

    public function test_hidden_and_moderated_reviews_are_not_listed_and_do_not_count(): void
    {
        $place = $this->place();
        $this->review(User::factory()->create(['name' => 'Penulis Tayang']), $place, 4, ['body' => 'Review yang tampil di halaman.']);
        $this->review(User::factory()->create(['name' => 'Penulis Tersembunyi']), $place, 1, ['status' => 'HIDDEN', 'body' => 'Review tersembunyi dari halaman.']);

        $this->get("/tempat/{$place->slug}")->assertSee('Penulis Tayang')->assertDontSee('Penulis Tersembunyi')->assertSee('1 review');
        $this->assertSame(4, $place->fresh()->rating_sum);
    }

    public function test_reviews_json_paginates_by_cursor_in_both_orders(): void
    {
        $place = $this->place();
        foreach (range(1, 12) as $i) {
            $this->review(User::factory()->create(['name' => "Reviewer $i"]), $place, 5, ['helpful_count' => $i, 'published_at' => now()->subMinutes(100 - $i)]);
        }

        $first = $this->getJson("/tempat/{$place->slug}/review")->assertOk()->json();
        $this->assertNotNull($first['next']);
        $this->assertSame(10, substr_count($first['html'], '<article'));
        $this->assertStringContainsString('Reviewer 12', $first['html']); // paling membantu dulu

        $second = $this->getJson("/tempat/{$place->slug}/review?cursor=".urlencode($first['next']))->assertOk()->json();
        $this->assertNull($second['next']);
        $this->assertSame(2, substr_count($second['html'], '<article'));

        $latest = $this->getJson("/tempat/{$place->slug}/review?urut=terbaru")->json();
        $this->assertStringContainsString('Reviewer 12', $latest['html']); // published_at terbaru
    }

    public function test_directions_link_has_no_origin_and_opens_in_new_tab(): void
    {
        $place = $this->place(['lat' => -6.9, 'lng' => 107.6]);

        $this->get("/tempat/{$place->slug}")
            ->assertSee('https://www.google.com/maps/dir/?api=1&amp;destination=-6.9,107.6', false)
            ->assertSee('rel="noopener"', false);
        $this->assertStringNotContainsString('origin=', $place->directionsUrl());
    }
}
