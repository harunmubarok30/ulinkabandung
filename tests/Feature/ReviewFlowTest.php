<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\Fixtures;
use Tests\TestCase;

/** FC-4 · FC-5 · FC-3C · tulis, perbarui, foto, dan "Membantu" (US3). */
class ReviewFlowTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    private function payload(array $extra = []): array
    {
        return array_merge(['rating' => 5, 'submission_key' => (string) Str::uuid()], $extra);
    }

    public function test_rating_only_review_is_saved_and_aggregates_updated(): void
    {
        $user = User::factory()->create();
        $place = $this->place();

        $this->actingAs($user)->postJson("/tempat/{$place->slug}/review", $this->payload(['rating' => 4]))
            ->assertOk()->assertJsonStructure(['public_id', 'update_url', 'html', 'review_count']);

        $place->refresh();
        $this->assertSame(1, $place->review_count);
        $this->assertSame(4, $place->rating_sum);
        $this->assertSame(1, AuditLog::where('action', 'review.created')->count());
        $this->assertNull(DB::table('reviews')->value('body'));
    }

    public function test_full_review_with_chips_and_text(): void
    {
        $user = User::factory()->create();
        $place = $this->place();

        $this->actingAs($user)->postJson("/tempat/{$place->slug}/review", $this->payload([
            'body' => 'Suasananya tenang, cocok untuk mengerjakan tugas.',
            'suitability' => ['NUGAS', 'KELUARGA'],
        ]))->assertOk();

        $this->assertSame(2, DB::table('review_suitabilities')->count());
        $this->assertSame(1, DB::table('place_suitabilities')->where('tag', 'NUGAS')->value('vote_count'));
    }

    public function test_same_submission_key_is_idempotent(): void
    {
        $user = User::factory()->create();
        $place = $this->place();
        $data = $this->payload();

        $first = $this->actingAs($user)->postJson("/tempat/{$place->slug}/review", $data)->assertOk()->json('public_id');
        $second = $this->actingAs($user)->postJson("/tempat/{$place->slug}/review", $data);

        // Kirim ulang kunci yang sama: tidak ada review ganda; kebijakan menolak karena review sudah ada.
        $this->assertSame(1, DB::table('reviews')->count());
        $this->assertContains($second->status(), [200, 403]);
        $this->assertSame($first, DB::table('reviews')->value('public_id'));
    }

    public function test_second_review_for_same_place_is_forbidden(): void
    {
        $user = User::factory()->create();
        $place = $this->place();
        $this->review($user, $place);

        $this->actingAs($user)->postJson("/tempat/{$place->slug}/review", $this->payload())->assertForbidden();
        $this->assertSame(1, DB::table('reviews')->count());
    }

    public function test_validation_rules(): void
    {
        $user = User::factory()->create();
        $place = $this->place();
        $this->actingAs($user);

        $this->postJson("/tempat/{$place->slug}/review", ['submission_key' => (string) Str::uuid()])->assertUnprocessable()->assertJsonValidationErrors('rating');
        $this->postJson("/tempat/{$place->slug}/review", $this->payload(['rating' => 6]))->assertUnprocessable();
        $this->postJson("/tempat/{$place->slug}/review", $this->payload(['body' => 'abc']))->assertUnprocessable()->assertJsonValidationErrors('body');
        $this->postJson("/tempat/{$place->slug}/review", $this->payload(['suitability' => ['ASAL']]))->assertUnprocessable();
        $this->assertSame(0, DB::table('reviews')->count());
    }

    public function test_guest_is_redirected_to_login_and_cannot_write(): void
    {
        $place = $this->place();

        $this->post("/tempat/{$place->slug}/review", $this->payload())->assertRedirect(route('login'));
        $this->assertSame(0, DB::table('reviews')->count());
    }

    public function test_cannot_review_draft_place(): void
    {
        $place = $this->place(['status' => 'DRAFT']);

        $this->actingAs(User::factory()->create())->postJson("/tempat/{$place->slug}/review", $this->payload())->assertNotFound();
    }

    public function test_verified_owner_cannot_review_own_place(): void
    {
        $owner = User::factory()->create();
        $place = $this->place();
        DB::table('place_ownerships')->insert(['place_id' => $place->id, 'user_id' => $owner->id, 'status' => 'VERIFIED', 'evidence_path' => 'e.pdf', 'reviewed_at' => now()]);

        $this->actingAs($owner)->postJson("/tempat/{$place->slug}/review", $this->payload())->assertForbidden();
    }

    public function test_revision_archives_old_version_and_recomputes_rating(): void
    {
        $user = User::factory()->create();
        $place = $this->place();
        $review = $this->review($user, $place, 2, ['body' => 'Versi pertama dari review ini.']);

        $this->actingAs($user)->putJson("/review/{$review->public_id}", $this->payload(['rating' => 5, 'body' => 'Versi kedua sudah jauh lebih baik.']))->assertOk();

        $review->refresh();
        $this->assertSame(2, $review->version_no);
        $this->assertSame(5, $review->rating);
        $version = DB::table('review_versions')->where('review_id', $review->id)->first();
        $this->assertSame(1, $version->version_no);
        $this->assertSame(2, $version->rating);
        $this->assertSame('Versi pertama dari review ini.', $version->body);
        $this->assertSame(5, $place->fresh()->rating_sum);
    }

    public function test_cannot_update_under_moderation_or_someone_elses_review(): void
    {
        $user = User::factory()->create();
        $place = $this->place();
        $moderated = $this->review($user, $place, 3, ['status' => 'UNDER_MODERATION']);
        $other = $this->review(User::factory()->create(), $this->place());

        $this->actingAs($user)->putJson("/review/{$moderated->public_id}", $this->payload())->assertForbidden();
        $this->actingAs($user)->putJson("/review/{$other->public_id}", $this->payload())->assertForbidden();
    }

    public function test_helpful_vote_is_idempotent_and_blocked_for_author_and_owner(): void
    {
        $author = User::factory()->create();
        $voter = User::factory()->create();
        $owner = User::factory()->create();
        $place = $this->place();
        $review = $this->review($author, $place);
        DB::table('place_ownerships')->insert(['place_id' => $place->id, 'user_id' => $owner->id, 'status' => 'VERIFIED', 'evidence_path' => 'e.pdf', 'reviewed_at' => now()]);

        $this->actingAs($voter)->postJson("/review/{$review->public_id}/membantu")->assertOk()->assertJson(['helpful_count' => 1]);
        $this->actingAs($voter)->postJson("/review/{$review->public_id}/membantu")->assertOk()->assertJson(['helpful_count' => 1]);
        $this->actingAs($author)->postJson("/review/{$review->public_id}/membantu")->assertForbidden();
        $this->actingAs($owner)->postJson("/review/{$review->public_id}/membantu")->assertForbidden();
        $this->assertSame(1, DB::table('helpful_votes')->count());
    }

    public function test_helpful_button_only_shows_for_people_allowed_to_vote(): void
    {
        $author = User::factory()->create();
        $owner = User::factory()->create(['role' => 'OWNER']);
        $place = $this->place();
        $this->review($author, $place);
        DB::table('place_ownerships')->insert(['place_id' => $place->id, 'user_id' => $owner->id, 'status' => 'VERIFIED', 'evidence_path' => 'e.pdf', 'reviewed_at' => now()]);

        $this->get("/tempat/{$place->slug}")->assertOk()->assertSee('Tandai membantu')
            ->assertSee(route('login', ['next' => "/tempat/{$place->slug}"]))
            ->assertDontSee(route('auth.google', ['next' => "/tempat/{$place->slug}"]));
        $this->actingAs(User::factory()->create())->get("/tempat/{$place->slug}")->assertOk()->assertSee('Tandai membantu');
        $this->actingAs($owner)->get("/tempat/{$place->slug}")->assertOk()
            ->assertDontSee('Tandai membantu')
            ->assertSee('Pemilik tempat tidak dapat menandai review tempatnya.')
            ->assertSee(route('owner.dashboard'));
        $this->actingAs($author)->get("/tempat/{$place->slug}")->assertOk()->assertDontSee('Tandai membantu');
    }

    public function test_photo_upload_attach_and_verified_visitor_label(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();
        $place = $this->place();

        $token = $this->actingAs($user)
            ->postJson('/foto', ['photo' => UploadedFile::fake()->image('kunjungan.jpg', 1200, 900)])
            ->assertCreated()->json('token');
        $this->assertSame(40, strlen($token));
        Storage::disk('public')->assertExists("photos/staging/{$user->id}/{$token}.jpg");

        $this->actingAs($user)->postJson("/tempat/{$place->slug}/review", $this->payload(['photo_tokens' => [$token]]))->assertOk();

        $photo = DB::table('review_photos')->first();
        $this->assertSame(1, $photo->position);
        $this->assertSame('image/jpeg', $photo->mime_type);
        Storage::disk('public')->assertExists($photo->storage_path);
        Storage::disk('public')->assertExists($photo->storage_path.'.thumb.jpg');
        Storage::disk('public')->assertMissing("photos/staging/{$user->id}/{$token}.jpg");

        $this->get("/tempat/{$place->slug}")->assertSee('Pengunjung Terverifikasi');
        $this->get('/media/'.$photo->storage_path)->assertOk();
    }

    public function test_upload_rejects_non_images_and_oversize_and_spoofed_content(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->postJson('/foto', ['photo' => UploadedFile::fake()->create('bukti.pdf', 100, 'application/pdf')])->assertUnprocessable();
        $this->postJson('/foto', ['photo' => UploadedFile::fake()->image('besar.jpg')->size(6000)])->assertUnprocessable();
        // Ekstensi .jpg tetapi isinya bukan gambar (magic bytes dicek di server).
        $this->postJson('/foto', ['photo' => UploadedFile::fake()->createWithContent('palsu.jpg', 'ini teks biasa, bukan gambar')])->assertUnprocessable();
    }

    public function test_more_than_five_photos_and_foreign_tokens_are_rejected(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();
        $intruder = User::factory()->create();
        $place = $this->place();

        $token = $this->actingAs($intruder)->postJson('/foto', ['photo' => UploadedFile::fake()->image('a.jpg')])->json('token');

        // Token milik pengguna lain tidak dapat dipakai (path staging memuat id pemilik).
        $this->actingAs($user)->postJson("/tempat/{$place->slug}/review", $this->payload(['photo_tokens' => [$token]]))->assertUnprocessable();
        $this->assertSame(0, DB::table('reviews')->count()); // transaksi dibatalkan utuh

        $tokens = array_map(fn () => Str::random(40), range(1, 6));
        $this->actingAs($user)->postJson("/tempat/{$place->slug}/review", $this->payload(['photo_tokens' => $tokens]))->assertUnprocessable();
    }

    public function test_media_route_serves_only_photo_folder(): void
    {
        $this->get('/media/../.env')->assertNotFound();
        $this->get('/media/evidence/rahasia.pdf')->assertNotFound();
        $this->get('/media/photos/tidak/ada.jpg')->assertNotFound();
    }

    public function test_staged_files_older_than_24_hours_are_purged(): void
    {
        Storage::fake('public');
        $disk = Storage::disk('public');
        $disk->put('photos/staging/1/lama.jpg', 'x');
        touch($disk->path('photos/staging/1/lama.jpg'), now()->subHours(30)->getTimestamp());
        $disk->put('photos/staging/1/baru.jpg', 'x');

        $this->artisan('photos:purge-staged')->assertSuccessful();

        $disk->assertMissing('photos/staging/1/lama.jpg');
        $disk->assertExists('photos/staging/1/baru.jpg');
    }
}
