<?php

namespace Tests\Feature;

use App\Models\ModerationCase;
use App\Models\Place;
use App\Models\Review;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Fixtures;
use Tests\TestCase;

/**
 * Review yang dihapus lewat moderasi: langsung hilang dari publik, tampil berstatus "Dihapus" di menu pemilik
 * selama 3 jam, lalu dihapus permanen beserta foto dan datanya oleh reviews:purge-deleted.
 */
class DeletedReviewPurgeTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    private User $admin;

    private User $owner;

    private Place $place;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake(config('ulinkabandung.photo_disk'));
        $this->admin = User::factory()->admin()->create();
        $this->place = $this->place(['name' => 'Kopi Toko Uji']);
        $this->owner = User::factory()->owner()->create();
        DB::table('place_ownerships')->insert([
            'place_id' => $this->place->id, 'user_id' => $this->owner->id, 'status' => 'VERIFIED',
            'evidence_path' => 'e.pdf', 'reviewed_by' => $this->admin->id, 'reviewed_at' => now(),
        ]);
    }

    /** Review berfoto yang dilaporkan pemilik lalu dihapus Admin. */
    private function deletedReview(): Review
    {
        $author = User::factory()->create(['name' => 'Penulis Review']);
        $review = $this->review($author, $this->place, 1, ['body' => 'Isi review yang melanggar aturan.']);
        $disk = Storage::disk(config('ulinkabandung.photo_disk'));
        $disk->put('reviews/uji/foto1.jpg', 'x');
        $disk->put('reviews/uji/foto1.jpg.thumb.jpg', 'x');
        DB::table('review_photos')->insert(['review_id' => $review->id, 'position' => 1, 'storage_path' => 'reviews/uji/foto1.jpg', 'mime_type' => 'image/jpeg', 'size_bytes' => 1]);
        DB::table('review_suitabilities')->insert(['review_id' => $review->id, 'tag' => 'NUGAS']);
        DB::table('helpful_votes')->insert(['review_id' => $review->id, 'user_id' => User::factory()->create()->id]);

        $this->actingAs($this->owner)->post("/pemilik/review/{$review->public_id}/laporkan", ['reason' => 'SARA', 'note' => 'Bahasanya menghina karyawan.']);
        $case = ModerationCase::where('review_id', $review->id)->firstOrFail();
        $this->actingAs($this->admin)->post("/moderasi/kasus/{$case->id}/keputusan", ['decision' => 'TAKEDOWN'])->assertRedirect();

        return $review->fresh();
    }

    public function test_deleted_review_disappears_publicly_but_shows_as_deleted_to_the_owner_for_three_hours(): void
    {
        $this->travelTo(now()->setTime(10, 0));
        $review = $this->deletedReview();

        $this->assertSame('HIDDEN', $review->status->value);
        $this->get("/tempat/{$this->place->slug}")->assertOk()->assertDontSee('Isi review yang melanggar aturan.');
        $this->assertSame(0, (int) $this->place->fresh()->review_count);

        $this->actingAs($this->owner)->get('/pemilik')->assertOk()
            ->assertSee('Dihapus')
            ->assertSee('Komentar ini sudah dihapus')
            ->assertSee('Informasi ini hilang pukul '.now()->addHours(3)->timezone('Asia/Jakarta')->format('H.i'))
            ->assertDontSee('Isi review yang melanggar aturan.')
            ->assertDontSee('Laporkan ke Admin');

        // Dalam 3 jam, perintah pembersih tidak menyentuh review ini.
        $this->travel(2)->hours();
        $this->artisan('reviews:purge-deleted')->expectsOutputToContain('0 review dihapus permanen')->assertSuccessful();
        $this->assertNotNull(Review::find($review->id));
        $this->actingAs($this->owner)->get('/pemilik')->assertSee('Komentar ini sudah dihapus');
    }

    public function test_after_three_hours_the_notice_disappears_and_the_review_is_permanently_deleted(): void
    {
        $review = $this->deletedReview();
        $caseId = ModerationCase::where('review_id', $review->id)->value('id');

        $this->travel(3)->hours();
        $this->travel(1)->minutes();
        $this->actingAs($this->owner)->get('/pemilik')->assertOk()->assertDontSee('Komentar ini sudah dihapus')->assertDontSee('Penulis Review');

        $this->artisan('reviews:purge-deleted')->expectsOutputToContain('1 review dihapus permanen')->assertSuccessful();

        $this->assertNull(Review::find($review->id));
        foreach (['review_photos', 'review_suitabilities', 'helpful_votes', 'review_reports', 'review_versions'] as $table) {
            $this->assertSame(0, DB::table($table)->where('review_id', $review->id)->count(), $table);
        }
        $this->assertNull(ModerationCase::find($caseId));
        $disk = Storage::disk(config('ulinkabandung.photo_disk'));
        $this->assertFalse($disk->exists('reviews/uji/foto1.jpg'));
        $this->assertFalse($disk->exists('reviews/uji/foto1.jpg.thumb.jpg'));
        $this->assertSame(0, (int) $this->place->fresh()->review_count);
        $this->assertDatabaseHas('audit_logs', ['action' => 'review.purged', 'subject_id' => $review->id]);
        $this->assertSame(0, DB::table('place_suitabilities')->where('place_id', $this->place->id)->count());

        // Penulisnya boleh menulis review baru untuk tempat ini.
        $this->assertSame(0, DB::table('reviews')->where('user_id', $review->user_id)->where('place_id', $this->place->id)->count());
    }

    public function test_purge_never_touches_visible_reported_or_restored_reviews(): void
    {
        $visible = $this->review(User::factory()->create(), $this->place, 5);
        $restored = $this->review(User::factory()->create(), $this->place, 3);
        $this->actingAs($this->owner)->post("/pemilik/review/{$restored->public_id}/laporkan", ['reason' => 'FAKE', 'note' => 'Sepertinya bukan pelanggan.']);
        $restoredCase = ModerationCase::where('review_id', $restored->id)->firstOrFail();
        $this->actingAs($this->admin)->post("/moderasi/kasus/{$restoredCase->id}/keputusan", ['decision' => 'RESTORE']);
        $pending = $this->review(User::factory()->create(), $this->place, 1);
        $this->actingAs($this->owner)->post("/pemilik/review/{$pending->public_id}/laporkan", ['reason' => 'SPAM', 'note' => 'Isinya iklan tempat lain.']);

        $this->travel(10)->hours();
        $this->artisan('reviews:purge-deleted')->expectsOutputToContain('0 review dihapus permanen');

        foreach ([$visible, $restored, $pending] as $review) {
            $this->assertNotNull(Review::find($review->id));
        }
        $this->assertSame(3, (int) $this->place->fresh()->review_count);
    }

    public function test_purge_runs_on_the_scheduler_every_five_minutes(): void
    {
        $this->artisan('schedule:list')->expectsOutputToContain('reviews:purge-deleted')->assertSuccessful();

        $event = collect(app(Schedule::class)->events())
            ->first(fn ($e) => str_contains((string) $e->command, 'reviews:purge-deleted'));
        $this->assertSame('*/5 * * * *', $event?->expression);
    }

    public function test_admin_takedown_button_explains_the_permanent_deletion(): void
    {
        $review = $this->review(User::factory()->create(), $this->place, 1);
        $this->actingAs($this->owner)->post("/pemilik/review/{$review->public_id}/laporkan", ['reason' => 'SPAM', 'note' => 'Isinya iklan tempat lain.']);

        $this->actingAs($this->admin)->get('/moderasi')->assertOk()
            ->assertSee('Melanggar &mdash; hapus review', false)
            ->assertSee('terhapus permanen setelah 3 jam');
    }

    public function test_review_without_photos_is_purged_too(): void
    {
        // Review tanpa foto juga terhapus bersih.
        $author = User::factory()->create();
        $review = $this->review($author, $this->place, 2, ['body' => 'Tanpa foto.']);
        $this->actingAs($this->owner)->post("/pemilik/review/{$review->public_id}/laporkan", ['reason' => 'FAKE', 'note' => 'Bukan pelanggan kami.']);
        $case = ModerationCase::where('review_id', $review->id)->firstOrFail();
        $this->actingAs($this->admin)->post("/moderasi/kasus/{$case->id}/keputusan", ['decision' => 'TAKEDOWN']);

        $this->travel(4)->hours();
        $this->artisan('reviews:purge-deleted')->assertSuccessful();
        $this->assertNull(Review::find($review->id));
    }
}
