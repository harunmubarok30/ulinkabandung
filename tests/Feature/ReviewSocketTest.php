<?php

namespace Tests\Feature;

use App\Models\Place;
use App\Models\User;
use App\Services\PlaceAggregateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\Fixtures;
use Tests\TestCase;

/** Pertanyaan "Ada stopkontak?" di review: tersimpan per review, diringkas per tempat (suara terbanyak), dan dipakai pencarian. */
class ReviewSocketTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    private Place $place;

    protected function setUp(): void
    {
        parent::setUp();
        $this->facilities();
        $this->place = $this->place(['name' => 'Kopi Stopkontak Uji', 'slug' => 'kopi-colokan-uji']);
    }

    private function postReview(User $user, array $extra = []): TestResponse
    {
        return $this->actingAs($user)->postJson("/tempat/{$this->place->slug}/review", array_merge([
            'rating' => 4, 'submission_key' => (string) Str::uuid(),
        ], $extra));
    }

    public function test_answers_are_stored_and_the_place_summary_follows_the_majority(): void
    {
        $this->postReview(User::factory()->create(), ['has_socket' => true])->assertOk();
        $this->postReview(User::factory()->create(), ['has_socket' => true])->assertOk();
        $this->postReview(User::factory()->create(), ['has_socket' => false])->assertOk();
        $this->postReview(User::factory()->create())->assertOk(); // tidak dijawab: tidak ikut dihitung

        $this->assertSame(2, DB::table('reviews')->where('has_socket', true)->count());
        $this->assertSame(1, DB::table('reviews')->whereNull('has_socket')->count());
        $place = $this->place->fresh();
        $this->assertTrue($place->socket_available);
        $this->assertSame(3, $place->socket_votes);

        $this->get("/tempat/{$this->place->slug}")->assertOk()->assertSee('Ada stopkontak')->assertSee('Menurut 3 pengunjung')->assertSee('Tidak ada stopkontak');
        $this->get('/cari?needs[]=colokan')->assertOk()->assertSee('Kopi Stopkontak Uji')->assertSee('1 tempat ditemukan');
    }

    public function test_tie_goes_to_newest_answer_and_a_no_majority_is_not_found_by_the_filter(): void
    {
        $this->travelTo(now()->subHour());
        $this->postReview(User::factory()->create(), ['has_socket' => true])->assertOk();
        $this->travelBack();
        $this->postReview(User::factory()->create(), ['has_socket' => false])->assertOk();

        $this->assertFalse($this->place->fresh()->socket_available);
        $this->get('/cari?needs[]=colokan')->assertOk()->assertSee('0 tempat ditemukan');
        $this->getJson(route('search.preview', ['needs' => ['colokan']]))->assertJsonPath('total', 0);
    }

    public function test_update_archives_the_old_answer_and_hidden_reviews_do_not_count(): void
    {
        $user = User::factory()->create();
        $publicId = $this->postReview($user, ['has_socket' => true])->assertOk()->json('public_id');

        $this->actingAs($user)->putJson("/review/{$publicId}", ['rating' => 3, 'has_socket' => false, 'submission_key' => (string) Str::uuid()])->assertOk();
        $this->assertTrue((bool) DB::table('review_versions')->value('has_socket'));
        $this->assertFalse($this->place->fresh()->socket_available);

        DB::table('reviews')->where('public_id', $publicId)->update(['status' => 'HIDDEN']);
        app(PlaceAggregateService::class)->refresh($this->place->id);
        $place = $this->place->fresh();
        $this->assertNull($place->socket_available);
        $this->assertSame(0, $place->socket_votes);
    }

    public function test_invalid_answer_is_rejected_and_empty_string_means_not_answered(): void
    {
        $this->postReview(User::factory()->create(), ['has_socket' => 'mungkin'])->assertJsonValidationErrors('has_socket');
        $this->postReview(User::factory()->create(), ['has_socket' => ''])->assertOk();
        $this->assertSame(0, $this->place->fresh()->socket_votes);
    }

    public function test_review_form_asks_about_sockets_and_popup_enables_the_chip_once_data_exists(): void
    {
        $this->actingAs(User::factory()->create())->get("/tempat/{$this->place->slug}")->assertOk()->assertSee('Ada stopkontak untuk pengunjung?');
        $this->get('/')->assertSee('belum ada data');

        $this->postReview(User::factory()->create(), ['has_socket' => true])->assertOk();
        $this->get('/')->assertOk()->assertSee("toggleNeed('colokan')", false);
    }
}
