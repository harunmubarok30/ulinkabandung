<?php

namespace Tests\Feature;

use App\Models\ModerationCase;
use App\Models\Place;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\Fixtures;
use Tests\TestCase;

/** Review dengan info tambahan: koneksi Wi-Fi (Ngebut/Cukup/Lemot) dan harga mulai dari, beserta ringkasannya per tempat. */
class ReviewWifiAndPriceTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    private Place $place;

    protected function setUp(): void
    {
        parent::setUp();
        $this->place = $this->place(['name' => 'Kopi Wifi Uji', 'slug' => 'kopi-wifi-uji']);
    }

    private function postReview(User $user, array $extra = []): TestResponse
    {
        return $this->actingAs($user)->postJson("/tempat/{$this->place->slug}/review", array_merge([
            'rating' => 4, 'submission_key' => (string) Str::uuid(),
        ], $extra));
    }

    public function test_review_stores_wifi_and_price_and_the_place_summary_follows(): void
    {
        $this->postReview(User::factory()->create(), ['wifi_speed' => 'FAST', 'price_from' => 'Rp 25.000'])->assertOk();
        $this->postReview(User::factory()->create(), ['wifi_speed' => 'FAST', 'price_from' => 30000])->assertOk();
        $this->postReview(User::factory()->create(), ['wifi_speed' => 'SLOW', 'price_from' => 18000])->assertOk();
        $this->postReview(User::factory()->create())->assertOk(); // tanpa info tambahan: tidak ikut dihitung

        $review = DB::table('reviews')->where('price_from', 25000)->first();
        $this->assertSame('FAST', $review->wifi_speed);

        $place = $this->place->fresh();
        $this->assertSame('FAST', $place->wifi_speed->value);
        $this->assertSame(3, $place->wifi_votes);
        $this->assertSame(25000, $place->price_from); // median 18.000 / 25.000 / 30.000
        $this->assertSame(3, $place->price_votes);
        $this->assertSame(['amount' => 25000, 'estimated' => true, 'votes' => 3], $place->startingPrice());

        $this->get("/tempat/{$this->place->slug}")->assertOk()
            ->assertSee('Wi-Fi ngebut')
            ->assertSee('menurut 3 pengunjung')
            ->assertSee('Mulai ±Rp25.000')
            ->assertSee('Harga mulai Rp18.000'); // isian per review tampil di review itu
        $this->get('/cari?q=kopi+wifi')->assertOk()->assertSee('Wi-Fi ngebut')->assertSee('Mulai ±Rp25.000');
    }

    public function test_median_is_rounded_to_500_and_ties_go_to_the_newest_choice(): void
    {
        $this->travelTo(now()->subHour());
        $this->postReview(User::factory()->create(), ['wifi_speed' => 'SLOW', 'price_from' => 12000])->assertOk();
        $this->travelBack();
        $this->postReview(User::factory()->create(), ['wifi_speed' => 'GOOD', 'price_from' => 15300])->assertOk();

        $place = $this->place->fresh();
        $this->assertSame('GOOD', $place->wifi_speed->value); // 1 lawan 1 → yang terbaru
        $this->assertSame(13500, $place->price_from); // median 13.650 → Rp13.500
    }

    public function test_validation_of_the_new_fields(): void
    {
        $user = User::factory()->create();

        $this->postReview($user, ['wifi_speed' => 'SUPER'])->assertUnprocessable()->assertJsonValidationErrors(['wifi_speed' => 'Pilih koneksi Wi-Fi: Ngebut, Cukup, atau Lemot.']);
        $this->postReview($user, ['price_from' => 500])->assertUnprocessable()->assertJsonValidationErrors(['price_from' => 'Harga mulai dari harus antara Rp1.000 dan Rp10.000.000.']);
        $this->postReview($user, ['price_from' => 20000000])->assertUnprocessable()->assertJsonValidationErrors('price_from');
        $this->postReview($user, ['price_from' => 'murah'])->assertUnprocessable()->assertJsonValidationErrors('price_from');
        $this->assertSame(0, DB::table('reviews')->count());

        $this->postReview($user, ['wifi_speed' => '', 'price_from' => ''])->assertOk(); // kosong = tidak diisi
        $this->assertNull(DB::table('reviews')->value('wifi_speed'));
        $this->assertNull(DB::table('reviews')->value('price_from'));
    }

    public function test_revising_archives_the_old_values_and_can_clear_them(): void
    {
        $user = User::factory()->create();
        $publicId = $this->postReview($user, ['wifi_speed' => 'GOOD', 'price_from' => 20000])->assertOk()->json('public_id');

        $this->actingAs($user)->putJson("/review/{$publicId}", ['rating' => 5, 'wifi_speed' => 'FAST', 'price_from' => 22000, 'submission_key' => (string) Str::uuid()])->assertOk();
        $version = DB::table('review_versions')->first();
        $this->assertSame('GOOD', $version->wifi_speed);
        $this->assertSame(20000, $version->price_from);
        $this->assertSame('FAST', $this->place->fresh()->wifi_speed->value);
        $this->assertSame(22000, $this->place->fresh()->price_from);

        $this->actingAs($user)->putJson("/review/{$publicId}", ['rating' => 5, 'wifi_speed' => null, 'price_from' => null, 'submission_key' => (string) Str::uuid()])->assertOk();
        $place = $this->place->fresh();
        $this->assertNull($place->wifi_speed);
        $this->assertSame(0, $place->wifi_votes);
        $this->assertNull($place->price_from);
        $this->assertNull($place->startingPrice());
    }

    public function test_review_form_shows_and_prefills_the_new_fields(): void
    {
        $user = User::factory()->create();
        $this->postReview($user, ['wifi_speed' => 'SLOW', 'price_from' => 35000])->assertOk();

        $this->actingAs($user)->get("/tempat/{$this->place->slug}")->assertOk()
            ->assertSee('Koneksi Wi-Fi (opsional)')
            ->assertSee('Lancar buat WFC, meeting online &amp; streaming', false)
            ->assertSee('Harga mulai dari (opsional)')
            ->assertSee("wifi: 'SLOW'", false)
            ->assertSee("price: '35.000'", false);
    }

    public function test_hidden_reviews_do_not_count_and_restore_brings_them_back(): void
    {
        $author = User::factory()->create();
        $publicId = $this->postReview($author, ['wifi_speed' => 'SLOW', 'price_from' => 50000])->assertOk()->json('public_id');
        $owner = User::factory()->owner()->create();
        DB::table('place_ownerships')->insert(['place_id' => $this->place->id, 'user_id' => $owner->id, 'status' => 'VERIFIED', 'evidence_path' => 'e.pdf', 'reviewed_by' => $owner->id, 'reviewed_at' => now()]);
        $admin = User::factory()->admin()->create();

        $this->actingAs($owner)->post("/pemilik/review/{$publicId}/laporkan", ['reason' => 'FAKE', 'note' => 'Bukan pelanggan kami.']);
        $case = ModerationCase::firstOrFail();
        $this->actingAs($admin)->post("/moderasi/kasus/{$case->id}/keputusan", ['decision' => 'TAKEDOWN'])->assertRedirect();
        $this->assertNull($this->place->fresh()->wifi_speed);
        $this->assertNull($this->place->fresh()->price_from);
    }

    public function test_official_price_wins_over_the_visitor_estimate(): void
    {
        $this->postReview(User::factory()->create(), ['price_from' => 40000])->assertOk();
        DB::table('place_prices')->insert(['place_id' => $this->place->id, 'min_price' => 15000, 'max_price' => 60000]);

        $this->assertSame(['amount' => 15000, 'estimated' => false, 'votes' => 0], $this->place->fresh()->startingPrice());
        $this->get('/cari?q=kopi+wifi')->assertOk()->assertSee('Mulai Rp15.000')->assertDontSee('Mulai ±Rp40.000');
    }

    public function test_submission_review_carries_wifi_and_price_into_the_published_review(): void
    {
        Storage::fake('local');
        $this->facilities();
        $submitter = User::factory()->create();
        $base = ['name' => 'Kafe Usulan Wifi', 'category_id' => $this->category('cafe'), 'lat' => -6.8800, 'lng' => 107.6000, 'submission_key' => (string) Str::uuid()];

        $this->actingAs($submitter)->postJson('/usulkan', $base + ['review_wifi_speed' => 'FAST'])
            ->assertUnprocessable()->assertJsonValidationErrors(['review_wifi_speed' => 'Pilih rating bintang lebih dulu bila ingin menilai Wi-Fi.']);
        $this->actingAs($submitter)->postJson('/usulkan', $base + ['review_rating' => 5, 'review_wifi_speed' => 'FAST', 'review_price_from' => '27.500'])->assertCreated();

        $submission = DB::table('place_submissions')->first();
        $this->assertSame('FAST', $submission->review_wifi_speed);
        $this->assertSame(27500, $submission->review_price_from);
        $this->actingAs(User::factory()->admin()->create())->get('/moderasi/tempat')->assertOk()->assertSee('Wi-Fi ngebut')->assertSee('Harga mulai Rp27.500');

        $this->actingAs(User::factory()->admin()->create())->post("/moderasi/usulan/{$submission->id}/keputusan", ['decision' => 'approve'])->assertRedirect();
        $placeId = DB::table('place_submissions')->value('place_id');
        $review = DB::table('reviews')->where('place_id', $placeId)->first();
        $this->assertSame('FAST', $review->wifi_speed);
        $this->assertSame(27500, $review->price_from);
        $this->assertSame('FAST', Place::find($placeId)->wifi_speed->value);
        $this->actingAs($submitter)->get('/usulan-saya')->assertOk()->assertSee('Wi-Fi ngebut');
    }

    public function test_map_points_and_detail_window_carry_wifi_and_starting_price(): void
    {
        $this->postReview(User::factory()->create(), ['wifi_speed' => 'GOOD', 'price_from' => 21000])->assertOk();

        $point = $this->getJson(route('map.points'))->assertOk()->json('points.0');
        $this->assertSame(['GOOD', 21000, 1], array_slice($point, 8));

        $json = $this->getJson(route('map.place', $this->place))->assertOk()->json();
        $this->assertSame(['value' => 'GOOD', 'label' => 'Cukup', 'hint' => 'Aman buat browsing & kerja ringan', 'bars' => 2, 'votes' => 1], $json['wifi']);
        $this->assertSame(['amount' => 21000, 'estimated' => true, 'votes' => 1], $json['starting_price']);
    }

    public function test_owner_dashboard_shows_the_summary_and_per_review_values(): void
    {
        $owner = User::factory()->owner()->create();
        DB::table('place_ownerships')->insert(['place_id' => $this->place->id, 'user_id' => $owner->id, 'status' => 'VERIFIED', 'evidence_path' => 'e.pdf', 'reviewed_by' => $owner->id, 'reviewed_at' => now()]);
        $this->postReview(User::factory()->create(), ['wifi_speed' => 'SLOW', 'price_from' => 10000])->assertOk();

        $this->actingAs($owner)->get('/pemilik')->assertOk()->assertSee('Wi-Fi lemot')->assertSee('Mulai ±Rp10.000')->assertSee('Harga mulai Rp10.000');
    }
}
