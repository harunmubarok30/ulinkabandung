<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\ModerationCase;
use App\Models\Place;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\Fixtures;
use Tests\TestCase;

/**
 * Peran: USER, OWNER (Pemilik Tempat), ADMIN. Usulan tempat, laporan info, dan klaim hanya diputus Admin.
 * Pemilik Tempat memantau review tempatnya dan memutus laporan review di tempat itu saja.
 */
class PlaceOwnerRoleTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    /** Pengguna menjadi pemilik terverifikasi tempat ini lewat klaim yang disetujui Admin. */
    private function ownerOf(Place $place): User
    {
        $owner = User::factory()->create();
        $this->actingAs($owner)->post("/pemilik/tempat/{$place->slug}/klaim", ['evidence' => UploadedFile::fake()->create('izin.pdf', 50, 'application/pdf')])->assertRedirect();
        $claimId = DB::table('place_ownerships')->where('user_id', $owner->id)->value('id');
        $this->actingAs($this->admin())->post("/moderasi/klaim/$claimId/keputusan", ['decision' => 'valid'])->assertRedirect();

        return $owner->fresh();
    }

    private ?User $adminUser = null;

    private function admin(): User
    {
        return $this->adminUser ??= User::factory()->admin()->create();
    }

    /** Tiga laporan unik membuka kasus moderasi atas review itu. */
    private function reportThreeTimes(Review $review): ModerationCase
    {
        foreach (range(1, 3) as $i) {
            $this->actingAs(User::factory()->create())->post("/review/{$review->public_id}/laporan", ['reason' => 'SPAM']);
        }

        return ModerationCase::where('review_id', $review->id)->firstOrFail();
    }

    public function test_roles_are_user_owner_and_admin_with_indonesian_labels(): void
    {
        $this->assertSame(['USER', 'OWNER', 'ADMIN'], array_column(UserRole::cases(), 'value'));
        $this->assertSame('Pemilik Tempat', UserRole::OWNER->label());

        User::factory()->create(['name' => 'Calon Pemilik']);
        $this->actingAs($this->admin())->get('/admin/pengguna')->assertOk()->assertSee('Calon Pemilik')->assertSee('Pemilik Tempat');
    }

    public function test_approved_claim_turns_a_user_into_place_owner_but_rejected_does_not(): void
    {
        $owner = $this->ownerOf($this->place(['name' => 'Kopi Pak Budi']));
        $this->assertSame(UserRole::OWNER, $owner->role);

        $other = User::factory()->create();
        $place = $this->place(['name' => 'Warung Ditolak']);
        $this->actingAs($other)->post("/pemilik/tempat/{$place->slug}/klaim", ['evidence' => UploadedFile::fake()->create('izin.pdf', 50, 'application/pdf')]);
        $claimId = DB::table('place_ownerships')->where('user_id', $other->id)->value('id');
        $this->actingAs($this->admin())->post("/moderasi/klaim/$claimId/keputusan", ['decision' => 'invalid'])->assertRedirect();
        $this->assertSame(UserRole::USER, $other->fresh()->role);
    }

    public function test_admin_claim_keeps_admin_role(): void
    {
        $place = $this->place();
        $otherAdmin = User::factory()->admin()->create();
        $this->actingAs($otherAdmin)->post("/pemilik/tempat/{$place->slug}/klaim", ['evidence' => UploadedFile::fake()->create('izin.pdf', 50, 'application/pdf')]);
        $claimId = DB::table('place_ownerships')->value('id');
        $this->actingAs($this->admin())->post("/moderasi/klaim/$claimId/keputusan", ['decision' => 'valid'])->assertRedirect();

        $this->assertSame(UserRole::ADMIN, $otherAdmin->fresh()->role);
    }

    public function test_place_owner_cannot_decide_new_places_reports_or_claims(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $owner = $this->ownerOf($this->place());
        $this->district();
        $submitter = User::factory()->create();
        $this->actingAs($submitter)->postJson('/usulkan', [
            'name' => 'Tempat Baru Diusulkan', 'category_id' => $this->category('cafe'), 'lat' => -6.8915, 'lng' => 107.6107,
            'submission_key' => (string) Str::uuid(),
        ])->assertCreated();
        $submissionId = DB::table('place_submissions')->value('id');

        $this->actingAs($owner)->get('/moderasi/tempat')->assertForbidden();
        $this->actingAs($owner)->post("/moderasi/usulan/$submissionId/keputusan", ['decision' => 'approve'])->assertForbidden();
        $this->assertSame('PENDING', DB::table('place_submissions')->value('status'));

        $this->actingAs($this->admin())->post("/moderasi/usulan/$submissionId/keputusan", ['decision' => 'approve'])->assertRedirect();
        $this->assertSame('APPROVED', DB::table('place_submissions')->value('status'));
    }

    public function test_owner_dashboard_shows_only_reviews_of_owned_places_with_filters(): void
    {
        $mine = $this->place(['name' => 'Tempat Saya']);
        $theirs = $this->place(['name' => 'Tempat Orang Lain']);
        $owner = $this->ownerOf($mine);
        $budi = User::factory()->create(['name' => 'Budi Pelanggan']);
        $this->review($budi, $mine, 5, ['body' => 'Kopinya mantap sekali.']);
        $this->review(User::factory()->create(['name' => 'Sari Pelanggan']), $mine, 2, ['body' => 'Antrenya lama.']);
        $this->review(User::factory()->create(['name' => 'Orang Asing']), $theirs, 4, ['body' => 'Review tempat lain.']);

        $this->actingAs($owner)->get('/pemilik')->assertOk()
            ->assertSee('Tempat Saya')->assertSee('Kopinya mantap sekali.')->assertSee('Antrenya lama.')
            ->assertSee('Budi Pelanggan')->assertSee('Reviewer teraktif')
            ->assertDontSee('Review tempat lain.')->assertDontSee('Orang Asing');

        $this->actingAs($owner)->get('/pemilik?bintang=5')->assertSee('Kopinya mantap sekali.')->assertDontSee('Antrenya lama.');
        $this->actingAs($owner)->get('/pemilik?tempat='.$theirs->slug)->assertDontSee('Review tempat lain.'); // tempat orang lain diabaikan
        $this->actingAs($owner)->get('/')->assertSee('Tempat saya')->assertSee('Laporan Penilaian Tempat')->assertDontSee('Antrean tempat');
    }

    public function test_users_cannot_open_the_owner_menu(): void
    {
        $this->get('/pemilik')->assertRedirect(route('login')); // tamu, sebelum actingAs
        $this->actingAs(User::factory()->create())->get('/pemilik')->assertForbidden();
        $this->actingAs(User::factory()->create())->get('/moderasi')->assertForbidden();
    }

    public function test_owner_resolves_reported_reviews_only_on_own_places(): void
    {
        $mine = $this->place(['name' => 'Tempat Saya']);
        $theirs = $this->place(['name' => 'Tempat Orang Lain']);
        $owner = $this->ownerOf($mine);
        $myCase = $this->reportThreeTimes($this->review(User::factory()->create(), $mine, 1, ['body' => 'Review dilaporkan di tempat saya.']));
        $otherCase = $this->reportThreeTimes($this->review(User::factory()->create(), $theirs, 1, ['body' => 'Review dilaporkan di tempat lain.']));

        $this->actingAs($owner)->get('/moderasi')->assertOk()
            ->assertSee('Review dilaporkan di tempat saya.')->assertDontSee('Review dilaporkan di tempat lain.');
        $this->actingAs($owner)->post("/moderasi/kasus/{$otherCase->id}/keputusan", ['decision' => 'RESTORE'])->assertForbidden();
        $this->actingAs($owner)->post("/moderasi/kasus/{$myCase->id}/keputusan", ['decision' => 'RESTORE'])->assertRedirect();
        $this->assertSame('RESOLVED', $myCase->fresh()->status->value);

        // Admin tetap melihat dan memutus semua kasus.
        $this->actingAs($this->admin())->get('/moderasi')->assertSee('Review dilaporkan di tempat lain.');
    }

    public function test_navbar_shows_owner_links_with_open_report_count_only_for_owners(): void
    {
        $mine = $this->place(['name' => 'Tempat Saya']);
        $owner = $this->ownerOf($mine);
        $this->reportThreeTimes($this->review(User::factory()->create(), $mine, 1, ['body' => 'Review yang dilaporkan.']));

        $html = $this->actingAs($owner)->get('/')->assertOk()->assertSee('1 laporan terbuka')->getContent();
        $nav = substr($html, strpos($html, '<nav'), strpos($html, '</header>') - strpos($html, '<nav'));
        $this->assertStringContainsString('xl:inline-flex', $nav); // di bawah 1280 px lewat menu akun agar navbar (kini dengan Kabar) tidak meluap
        $this->assertSame(2, substr_count($nav, 'href="'.route('owner.dashboard').'"')); // navbar + menu akun (HP)

        $this->actingAs(User::factory()->create())->get('/')->assertDontSee('Tempat saya')->assertDontSee('Laporan Penilaian Tempat');
        $this->actingAs($this->admin())->get('/')->assertDontSee('Tempat saya')->assertDontSee('laporan terbuka');
    }

    public function test_business_rule_rejections_are_shown_to_the_user_but_not_logged_as_errors(): void
    {
        Log::spy();
        $place = $this->place(['category' => 'cafe']);
        $categoryId = $place->category_id;

        // Menghapus kategori yang masih dipakai melanggar aturan bisnis (DomainRuleException): pesan untuk pengguna.
        $this->actingAs($this->admin())->from('/admin/kategori')->delete("/admin/kategori/{$categoryId}")
            ->assertRedirect('/admin/kategori')->assertSessionHas('error', fn ($m) => str_contains($m, 'masih dipakai'));

        Log::shouldNotHaveReceived('error');
    }

    public function test_owner_reports_a_review_to_admin_who_decides_while_the_review_stays_visible(): void
    {
        $mine = $this->place(['name' => 'Tempat Saya']);
        $owner = $this->ownerOf($mine);
        $review = $this->review(User::factory()->create(['name' => 'Pengulas Nakal']), $mine, 1, ['body' => 'Review fitnah tanpa pernah datang.']);

        $this->actingAs($owner)->get('/pemilik')->assertSee('Laporkan ke Admin');
        $this->actingAs($owner)->from('/pemilik')->post("/pemilik/review/{$review->public_id}/laporkan", ['reason' => 'FAKE', 'note' => 'Tidak ada transaksi atas nama ini.'])
            ->assertRedirect('/pemilik')->assertSessionHas('status');

        $case = ModerationCase::where('review_id', $review->id)->firstOrFail();
        $this->assertSame($owner->id, $case->owner_reporter_id);
        $this->assertSame('OPEN', $case->status->value);
        $this->assertSame('PUBLISHED', $review->fresh()->status->value); // tetap tayang selama ditinjau
        $this->assertSame(1, (int) DB::table('places')->where('id', $mine->id)->value('review_count'));

        // Pemilik tidak memutus laporannya sendiri; kasusnya tidak muncul di "Laporan Penilaian Tempat" miliknya.
        $this->actingAs($owner)->get('/moderasi')->assertDontSee('Review fitnah tanpa pernah datang.');
        $this->actingAs($owner)->post("/moderasi/kasus/{$case->id}/keputusan", ['decision' => 'TAKEDOWN'])->assertForbidden();
        $this->actingAs($owner)->get('/pemilik')->assertSee('Sudah dilaporkan ke Admin')->assertDontSee('Laporkan ke Admin');

        // Admin melihat penanda dan alasan, lalu menyembunyikan review.
        $this->actingAs($this->admin())->get('/moderasi')->assertSee('Dilaporkan pemilik tempat')->assertSee('Tidak ada transaksi atas nama ini.');
        $this->actingAs($this->admin())->post("/moderasi/kasus/{$case->id}/keputusan", ['decision' => 'TAKEDOWN'])->assertRedirect();
        $this->assertSame('HIDDEN', $review->fresh()->status->value);
        $this->assertSame(0, (int) DB::table('places')->where('id', $mine->id)->value('review_count'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'case.owner_reported', 'actor_id' => $owner->id]);
    }

    public function test_owner_report_rules(): void
    {
        $mine = $this->place(['name' => 'Tempat Saya']);
        $theirs = $this->place(['name' => 'Tempat Lain']);
        $owner = $this->ownerOf($mine);
        $onMine = $this->review(User::factory()->create(), $mine, 2);
        $onTheirs = $this->review(User::factory()->create(), $theirs, 2);
        $ok = ['reason' => 'SPAM', 'note' => 'Isinya iklan tempat lain.'];

        $this->actingAs($owner)->post("/pemilik/review/{$onMine->public_id}/laporkan", ['reason' => 'SPAM', 'note' => 'pendek'])->assertSessionHasErrors('note');
        $this->actingAs($owner)->post("/pemilik/review/{$onMine->public_id}/laporkan", ['note' => 'Isinya iklan tempat lain.'])->assertSessionHasErrors('reason');
        $this->actingAs($owner)->post("/pemilik/review/{$onTheirs->public_id}/laporkan", $ok)->assertForbidden(); // bukan tempatnya
        $this->actingAs(User::factory()->create())->post("/pemilik/review/{$onMine->public_id}/laporkan", $ok)->assertForbidden(); // bukan pemilik
        $this->assertSame(0, ModerationCase::count());

        $this->actingAs($owner)->post("/pemilik/review/{$onMine->public_id}/laporkan", $ok)->assertSessionHasNoErrors();
        $this->actingAs($owner)->from('/pemilik')->post("/pemilik/review/{$onMine->public_id}/laporkan", $ok)
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'sudah Anda laporkan'));
        $this->assertSame(1, ModerationCase::count());
    }

    public function test_owner_report_escalates_an_open_visitor_case_to_admin_only(): void
    {
        $mine = $this->place(['name' => 'Tempat Saya']);
        $owner = $this->ownerOf($mine);
        $review = $this->review(User::factory()->create(), $mine, 1, ['body' => 'Dilaporkan pengunjung dulu.']);
        $case = $this->reportThreeTimes($review); // kasus pengunjung: pemilik bisa memutusnya

        $this->actingAs($owner)->get('/moderasi')->assertSee('Dilaporkan pengunjung dulu.');
        $this->actingAs($owner)->post("/pemilik/review/{$review->public_id}/laporkan", ['reason' => 'SARA', 'note' => 'Bahasanya menghina karyawan kami.'])->assertSessionHasNoErrors();

        $this->assertSame(1, ModerationCase::count()); // kasus yang sama dinaikkan, bukan kasus baru
        $this->assertSame($owner->id, $case->fresh()->owner_reporter_id);
        $this->actingAs($owner)->post("/moderasi/kasus/{$case->id}/keputusan", ['decision' => 'RESTORE'])->assertForbidden();
        $this->actingAs($this->admin())->post("/moderasi/kasus/{$case->id}/keputusan", ['decision' => 'RESTORE'])->assertRedirect();
        $this->assertSame('PUBLISHED', $review->fresh()->status->value);
    }

    public function test_visitor_reports_still_hide_a_review_already_reported_by_the_owner(): void
    {
        $mine = $this->place();
        $owner = $this->ownerOf($mine);
        $review = $this->review(User::factory()->create(), $mine, 1);
        $this->actingAs($owner)->post("/pemilik/review/{$review->public_id}/laporkan", ['reason' => 'FAKE', 'note' => 'Bukan pelanggan kami.']);
        $this->assertSame('PUBLISHED', $review->fresh()->status->value);

        foreach (range(1, 3) as $i) {
            $this->actingAs(User::factory()->create())->post("/review/{$review->public_id}/laporan", ['reason' => 'SPAM']);
        }

        $this->assertSame('UNDER_MODERATION', $review->fresh()->status->value);
        $this->assertSame(1, ModerationCase::count());
    }

    public function test_navbar_has_home_and_no_longer_has_nearby(): void
    {
        $html = $this->actingAs(User::factory()->create())->get('/cari')->assertOk()->getContent();
        $header = substr($html, strpos($html, '<header'), strpos($html, '</header>') - strpos($html, '<header'));

        $this->assertStringContainsString('>Beranda</a>', $header);
        $this->assertStringNotContainsString('href="'.route('nearby').'"', $header);
        // Terdekat tidak lagi di navigasi bawah (5 menu), tetapi tetap terjangkau dari Jelajah, Beranda, dan pintasan Akun.
        foreach (['/jelajah', '/', '/akun'] as $page) {
            $this->assertStringContainsString('href="'.route('nearby').'"', $this->get($page)->assertOk()->getContent(), $page);
        }
    }

    public function test_review_text_allows_four_characters_up_to_two_hundred_words(): void
    {
        $place = $this->place();
        $payload = fn (string $body) => ['rating' => 4, 'body' => $body, 'submission_key' => (string) Str::uuid()];

        $this->actingAs(User::factory()->create())->postJson("/tempat/{$place->slug}/review", $payload('Enak'))->assertSuccessful();
        $this->actingAs(User::factory()->create())->postJson("/tempat/{$place->slug}/review", $payload('Oke'))->assertJsonValidationErrors('body');
        $this->actingAs(User::factory()->create())->postJson("/tempat/{$place->slug}/review", $payload(trim(str_repeat('kata ', 200))))->assertSuccessful();
        $this->actingAs(User::factory()->create())->postJson("/tempat/{$place->slug}/review", $payload(trim(str_repeat('kata ', 201))))
            ->assertJsonValidationErrors(['body' => 'paling banyak 200 kata']);
    }

    public function test_review_form_shows_all_fields_and_an_upload_button_without_expanding(): void
    {
        $place = $this->place();

        $this->actingAs(User::factory()->create())->get("/tempat/{$place->slug}")->assertOk()
            ->assertDontSee('+ Tambah detail')
            ->assertSee('Ceritakan pengalamanmu')->assertSee('opsional, 4 karakter sampai 200 kata')
            ->assertSee('Unggah foto');
    }
}
