<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\GeoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\Fixtures;
use Tests\TestCase;

/** FC-9 · FC-10 · usulan tempat baru, laporan info, klaim pemilik, dan keputusan moderator. */
class PlaceContributionTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->facilities();
    }

    private function submission(array $extra = []): array
    {
        return array_merge([
            'name' => 'Kopi Baru Coblong',
            'category_id' => $this->category('cafe'),
            'lat' => -6.8915,
            'lng' => 107.6107,
            'address' => 'Jl. Dipati Ukur 12',
            'submission_key' => (string) Str::uuid(),
        ], $extra);
    }

    // ---- FC-9 ----

    public function test_submission_is_saved_as_pending_without_touching_places(): void
    {
        $user = User::factory()->create();
        $this->district();
        $placesBefore = DB::table('places')->count();

        $this->actingAs($user)->postJson('/usulkan', $this->submission([
            'opening_hours' => [['weekday' => 1, 'opens_at' => '08:00', 'closes_at' => '22:00']],
            'facility_codes' => ['wifi'],
        ]))->assertCreated();

        $s = DB::table('place_submissions')->first();
        $this->assertSame('PENDING', $s->status);
        $this->assertNotNull($s->district_id); // dari ST_Covers, bukan pilihan pengguna
        $this->assertSame($placesBefore, DB::table('places')->count());
        $this->assertSame(1, AuditLog::where('action', 'submission.created')->count());
    }

    public function test_pin_outside_city_is_rejected(): void
    {
        $this->district();

        $this->actingAs(User::factory()->create())->postJson('/usulkan', $this->submission(['lat' => -6.2, 'lng' => 106.8]))
            ->assertUnprocessable()->assertJsonFragment(['message' => app(GeoService::class)->outsideMessage(-6.2, 106.8)]);
        $this->assertSame(0, DB::table('place_submissions')->count());
    }

    public function test_resubmission_with_same_key_does_not_duplicate(): void
    {
        $user = User::factory()->create();
        $this->district();
        $data = $this->submission();

        $this->actingAs($user)->postJson('/usulkan', $data)->assertCreated();
        $this->actingAs($user)->postJson('/usulkan', $data)->assertCreated();

        $this->assertSame(1, DB::table('place_submissions')->count());
    }

    public function test_limit_of_five_pending_submissions(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class); // throttle:5,60 diuji terpisah
        $user = User::factory()->create();
        $this->district();
        foreach (range(1, 5) as $i) {
            $this->actingAs($user)->postJson('/usulkan', $this->submission(['name' => "Tempat Usulan $i", 'lat' => -6.89 - $i * 0.01]))->assertCreated();
        }

        $this->actingAs($user)->postJson('/usulkan', $this->submission(['name' => 'Usulan Keenam']))->assertForbidden();
        $this->actingAs($user)->get('/usulkan')->assertForbidden();
        $this->assertSame(5, DB::table('place_submissions')->count());
    }

    public function test_validation_rules_for_submission(): void
    {
        $this->district();
        $this->actingAs(User::factory()->create());

        $this->postJson('/usulkan', $this->submission(['name' => 'AB']))->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->postJson('/usulkan', $this->submission(['category_id' => 9999]))->assertUnprocessable()->assertJsonValidationErrors('category_id');
        $this->postJson('/usulkan', $this->submission(['opening_hours' => [['weekday' => 8, 'opens_at' => '08:00', 'closes_at' => '22:00']]]))->assertUnprocessable();
        $this->postJson('/usulkan', $this->submission(['opening_hours' => [['weekday' => 1, 'opens_at' => '08:00', 'closes_at' => '08:00']]]))->assertUnprocessable();
        $this->postJson('/usulkan', $this->submission(['is_owner' => true]))->assertUnprocessable()->assertJsonValidationErrors('evidence');
        $this->assertSame(0, DB::table('place_submissions')->count());
    }

    public function test_owner_claim_requires_evidence_stored_privately(): void
    {
        $this->district();

        $this->actingAs(User::factory()->create())->post('/usulkan', $this->submission([
            'is_owner' => 1,
            'evidence' => UploadedFile::fake()->create('nib.pdf', 200, 'application/pdf'),
        ]), ['Accept' => 'application/json'])->assertCreated();

        $s = DB::table('place_submissions')->first();
        $this->assertTrue((bool) $s->is_owner);
        Storage::disk('local')->assertExists($s->evidence_path);
    }

    public function test_duplicate_candidates_within_100m_and_similar_name(): void
    {
        $user = User::factory()->create();
        $this->place(['name' => 'Kopi Baru Coblong', 'lat' => -6.8915, 'lng' => 107.6107]);
        $this->place(['name' => 'Kopi Baru Coblong Jauh', 'lat' => -6.90, 'lng' => 107.62]); // > 100 m
        $this->place(['name' => 'Bakso Berbeda Sekali', 'lat' => -6.8915, 'lng' => 107.6107]); // nama tak mirip
        $this->place(['name' => 'Kopi Baru Coblong Draft', 'lat' => -6.8915, 'lng' => 107.6107, 'status' => 'DRAFT']);

        $json = $this->actingAs($user)->getJson('/usulkan/cek-duplikat?name='.urlencode('Kopi Baru Coblong').'&lat=-6.8916&lng=107.6107')
            ->assertOk()->assertJson(['in_city' => true])->json();

        $names = array_column($json['candidates'], 'name');
        $this->assertSame(['Kopi Baru Coblong'], $names);
        $this->assertLessThan(100, $json['candidates'][0]['distance_m']);
    }

    public function test_possible_duplicate_flag_is_set_when_candidates_exist(): void
    {
        $this->place(['name' => 'Kopi Baru Coblong Lama', 'lat' => -6.8915, 'lng' => 107.6107]); // mirip, bukan sama persis

        $this->actingAs(User::factory()->create())->postJson('/usulkan', $this->submission())->assertCreated();

        $this->assertTrue((bool) DB::table('place_submissions')->value('possible_duplicate'));
    }

    public function test_same_place_at_same_location_cannot_be_submitted_again(): void
    {
        $this->place(['name' => 'Kopi Baru Coblong', 'lat' => -6.8915, 'lng' => 107.6107]);

        $json = $this->actingAs(User::factory()->create())
            ->getJson('/usulkan/cek-duplikat?name='.urlencode('kopi baru  coblong').'&lat=-6.8916&lng=107.6107')->assertOk()->json();
        $this->assertTrue($json['candidates'][0]['blocking']);
        $this->assertNotNull($json['candidates'][0]['url']);

        $this->postJson('/usulkan', $this->submission(['name' => 'kopi baru coblong', 'lat' => -6.8916]))
            ->assertUnprocessable()->assertJsonFragment(['message' => '"Kopi Baru Coblong" sudah terdaftar di lokasi ini (11 m dari pin). Buka halamannya untuk memberi review, atau klaim bila Anda pemiliknya.']);
        $this->assertSame(0, DB::table('place_submissions')->count());
    }

    public function test_place_already_submitted_by_someone_else_cannot_be_submitted_twice(): void
    {
        $this->district();
        $this->actingAs(User::factory()->create())->postJson('/usulkan', $this->submission())->assertCreated();

        $this->actingAs(User::factory()->create())->postJson('/usulkan', $this->submission(['lat' => -6.8916]))
            ->assertUnprocessable()->assertJsonFragment(['message' => '"Kopi Baru Coblong" di lokasi ini sudah diusulkan dan sedang ditinjau Admin. Tunggu hasilnya; tidak perlu mengusulkan lagi.']);
        $this->assertSame(1, DB::table('place_submissions')->count());
    }

    public function test_same_name_elsewhere_is_only_a_warning(): void
    {
        $this->district();
        $this->place(['name' => 'Kopi Baru Coblong', 'lat' => -6.90, 'lng' => 107.62]); // ± 1,4 km: cabang lain atau pin meleset

        $json = $this->actingAs(User::factory()->create())
            ->getJson('/usulkan/cek-duplikat?name='.urlencode('Kopi Baru Coblong').'&lat=-6.8915&lng=107.6107')->assertOk()->json();
        $this->assertCount(1, $json['candidates']);
        $this->assertFalse($json['candidates'][0]['blocking']);
        $this->assertFalse($json['candidates'][0]['nearby']);
        $this->assertGreaterThan(1000, $json['candidates'][0]['distance_m']);

        $this->postJson('/usulkan', $this->submission())->assertCreated();
        $this->assertTrue((bool) DB::table('place_submissions')->value('possible_duplicate'));
    }

    public function test_approval_is_refused_when_the_same_place_appeared_meanwhile(): void
    {
        $this->district();
        $id = $this->pendingSubmission(User::factory()->create());
        $this->place(['name' => 'Kopi Baru Coblong', 'lat' => -6.8915, 'lng' => 107.6107]); // mis. ditambahkan Admin
        $placesBefore = DB::table('places')->count();

        $this->actingAs(User::factory()->admin()->create())->post("/moderasi/usulan/$id/keputusan", ['decision' => 'approve'])
            ->assertRedirect()->assertSessionHas('error', '"Kopi Baru Coblong" sudah terdaftar di lokasi ini. Tolak usulan ini sebagai duplikat dari tempat tersebut.');

        $this->assertSame('PENDING', DB::table('place_submissions')->where('id', $id)->value('status'));
        $this->assertSame($placesBefore, DB::table('places')->count());
    }

    // ---- FC-10B ----

    private function pendingSubmission(User $by, array $extra = []): int
    {
        $this->actingAs($by)->postJson('/usulkan', $this->submission($extra))->assertCreated();

        return (int) DB::table('place_submissions')->orderByDesc('id')->value('id');
    }

    public function test_moderator_approves_creating_active_community_place_with_facilities(): void
    {
        $this->district();
        $submitter = User::factory()->create();
        $id = $this->pendingSubmission($submitter, [
            'opening_hours' => [['weekday' => 2, 'opens_at' => '09:00', 'closes_at' => '21:00']],
            'facility_codes' => ['wifi', 'parkir'],
        ]);

        $this->actingAs(User::factory()->admin()->create())->post("/moderasi/usulan/$id/keputusan", ['decision' => 'approve'])->assertRedirect();

        $s = DB::table('place_submissions')->find($id);
        $this->assertSame('APPROVED', $s->status);
        $place = DB::table('places')->find($s->place_id);
        $this->assertSame('ACTIVE', $place->status);
        $this->assertSame('KOMUNITAS', $place->source);
        $this->assertSame('kopi-baru-coblong', $place->slug);
        $this->assertSame(DB::table('facilities')->count(), DB::table('place_facilities')->where('place_id', $place->id)->count());
        $this->assertSame(2, DB::table('place_facilities')->where('place_id', $place->id)->where('status', 'AVAILABLE')->count());
        $this->assertSame(1, DB::table('opening_hours')->where('place_id', $place->id)->count());
        $this->assertSame(1, AuditLog::where('action', 'submission.approved')->count());
        $this->get('/cari?q=kopi+baru')->assertSee('Kopi Baru Coblong'); // sekarang tayang
    }

    public function test_approved_owner_submission_creates_pending_claim(): void
    {
        $this->district();
        $submitter = User::factory()->create();
        $this->actingAs($submitter)->post('/usulkan', $this->submission([
            'is_owner' => 1, 'evidence' => UploadedFile::fake()->create('nib.pdf', 50, 'application/pdf'),
        ]), ['Accept' => 'application/json'])->assertCreated();
        $id = DB::table('place_submissions')->value('id');

        $this->actingAs(User::factory()->admin()->create())->post("/moderasi/usulan/$id/keputusan", ['decision' => 'approve']);

        $claim = DB::table('place_ownerships')->first();
        $this->assertSame('PENDING', $claim->status);
        $this->assertSame($submitter->id, $claim->user_id);
        $this->assertSame($id, (int) $claim->submission_id);
    }

    public function test_submitter_review_is_stored_pending_and_not_visible_before_approval(): void
    {
        $this->district();
        $user = User::factory()->create();

        $this->actingAs($user)->postJson('/usulkan', $this->submission([
            'review_rating' => 4,
            'review_body' => 'Tempatnya nyaman untuk nugas, wifi kencang dan stopkontak banyak.',
            'review_suitability' => ['NUGAS'],
        ]))->assertCreated()->assertJsonPath('message', fn ($m) => str_contains($m, 'review'));

        $s = DB::table('place_submissions')->first();
        $this->assertSame(4, (int) $s->review_rating);
        $this->assertSame(['NUGAS'], json_decode($s->review_suitability, true));
        $this->assertSame(0, DB::table('reviews')->count()); // belum ada tempat, belum ada review tayang
        $this->assertSame(0, DB::table('places')->where('name', 'Kopi Baru Coblong')->count());
    }

    public function test_approval_publishes_submitter_review_on_the_new_place(): void
    {
        $this->district();
        $submitter = User::factory()->create();
        $this->actingAs($submitter)->postJson('/usulkan', $this->submission([
            'review_rating' => 5,
            'review_body' => 'Kopinya enak dan suasananya tenang, cocok untuk berdua.',
            'review_suitability' => ['PASANGAN'],
        ]))->assertCreated();
        $id = DB::table('place_submissions')->value('id');

        $this->actingAs(User::factory()->admin()->create())->post("/moderasi/usulan/$id/keputusan", ['decision' => 'approve'])->assertRedirect();

        $placeId = DB::table('place_submissions')->where('id', $id)->value('place_id');
        $review = DB::table('reviews')->where('place_id', $placeId)->first();
        $this->assertNotNull($review);
        $this->assertSame($submitter->id, (int) $review->user_id);
        $this->assertSame('PUBLISHED', $review->status);
        $this->assertSame(5, (int) $review->rating);
        $this->assertSame(['PASANGAN'], DB::table('review_suitabilities')->where('review_id', $review->id)->pluck('tag')->all());
        $place = DB::table('places')->find($placeId);
        $this->assertSame(1, (int) $place->review_count);
        $this->assertSame(5, (int) $place->rating_sum);
    }

    public function test_submission_without_review_publishes_no_review_and_rejection_never_does(): void
    {
        $this->district();
        $mod = User::factory()->admin()->create();
        $plain = $this->pendingSubmission(User::factory()->create(), []);
        $this->actingAs($mod)->post("/moderasi/usulan/$plain/keputusan", ['decision' => 'approve'])->assertRedirect();
        $this->assertSame(0, DB::table('reviews')->count());

        $rejected = User::factory()->create();
        $this->actingAs($rejected)->postJson('/usulkan', $this->submission(['name' => 'Warung Ditolak', 'review_rating' => 1]))->assertCreated();
        $id = DB::table('place_submissions')->where('name', 'Warung Ditolak')->value('id');
        $this->actingAs($mod)->post("/moderasi/usulan/$id/keputusan", ['decision' => 'reject', 'note' => 'Bukan tempat umum'])->assertRedirect();

        $this->assertSame(0, DB::table('reviews')->count());
    }

    public function test_submission_review_validation_rules(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class); // 6 permintaan > batas 5 per jam
        $this->district();
        $user = User::factory()->create();

        $this->actingAs($user)->postJson('/usulkan', $this->submission(['review_rating' => 9]))->assertJsonValidationErrors('review_rating');
        $this->actingAs($user)->postJson('/usulkan', $this->submission(['review_rating' => 4, 'review_body' => 'abc']))->assertJsonValidationErrors('review_body');
        $this->actingAs($user)->postJson('/usulkan', $this->submission(['review_body' => 'Teks review tanpa rating sama sekali.']))->assertJsonValidationErrors('review_body');
        $this->actingAs($user)->postJson('/usulkan', $this->submission(['review_suitability' => ['NUGAS']]))->assertJsonValidationErrors('review_suitability');
        $this->actingAs($user)->postJson('/usulkan', $this->submission(['review_rating' => 3, 'review_suitability' => ['ACAK']]))->assertJsonValidationErrors('review_suitability.0');
        $this->actingAs($user)->post('/usulkan', $this->submission([
            'is_owner' => 1, 'evidence' => UploadedFile::fake()->create('nib.pdf', 50, 'application/pdf'), 'review_rating' => 5,
        ]), ['Accept' => 'application/json'])->assertJsonValidationErrors('review_rating'); // pemilik tidak mereview tempatnya sendiri
        $this->assertSame(0, DB::table('place_submissions')->count());
    }

    public function test_moderator_queue_and_my_submissions_show_the_review(): void
    {
        $this->district();
        $submitter = User::factory()->create();
        $this->actingAs($submitter)->postJson('/usulkan', $this->submission([
            'review_rating' => 4, 'review_body' => 'Porsinya besar dan harganya masuk akal sekali.',
        ]))->assertCreated();

        $this->actingAs(User::factory()->admin()->create())->get('/moderasi/tempat')
            ->assertOk()->assertSee('Review pengusul')->assertSee('Porsinya besar');
        $this->actingAs($submitter)->get('/usulan-saya')->assertOk()->assertSee('tayang setelah usulan disetujui');
    }

    public function test_after_submitting_the_user_lands_on_the_confirmation_page_with_the_review_path(): void
    {
        $this->district();
        $user = User::factory()->create(['name' => 'Harun Contoh']);

        $redirect = $this->actingAs($user)->postJson('/usulkan', $this->submission([
            'facility_codes' => ['wifi'], 'review_rating' => 5, 'review_body' => 'Tempatnya nyaman sekali untuk nugas.',
            'review_wifi_speed' => 'FAST', 'review_price_from' => 20000,
        ]))->assertCreated()->json('redirect');

        $id = DB::table('place_submissions')->value('id');
        $this->assertSame(route('submissions.sent', $id), $redirect);

        $this->actingAs($user)->get($redirect)->assertOk()
            ->assertSee('Usulan berhasil terkirim!')->assertSee('Terima kasih, Harun!')
            ->assertSee('UKB-'.str_pad((string) $id, 5, '0', STR_PAD_LEFT))
            ->assertSee('TAHAP 2 DARI 3')->assertSee('Kopi Baru Coblong')->assertSee('Tempatnya nyaman sekali')
            ->assertSee('Wi-Fi ngebut')->assertSee('1 fasilitas terdata')->assertSee('Target tinjauan');
    }

    public function test_confirmation_page_is_private_and_follows_the_decision(): void
    {
        $this->district();
        $user = User::factory()->create();
        $this->actingAs($user)->postJson('/usulkan', $this->submission())->assertCreated();
        $id = DB::table('place_submissions')->value('id');

        auth()->logout();
        $this->get(route('submissions.sent', $id))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get(route('submissions.sent', $id))->assertNotFound();

        DB::table('place_submissions')->where('id', $id)->update(['status' => 'REJECTED', 'review_note' => 'Lokasi tidak sesuai.', 'reviewed_by' => User::factory()->admin()->create()->id, 'reviewed_at' => now()]);
        $this->actingAs($user)->get(route('submissions.sent', $id))->assertOk()
            ->assertSee('Usulan belum dapat disetujui')->assertSee('Lokasi tidak sesuai.')->assertDontSee('Terima kasih, Harun!');
    }

    public function test_reject_requires_note_and_can_point_to_original_place(): void
    {
        $this->district();
        $original = $this->place(['name' => 'Tempat Asli']);
        $id = $this->pendingSubmission(User::factory()->create());
        $mod = User::factory()->admin()->create();

        $this->actingAs($mod)->post("/moderasi/usulan/$id/keputusan", ['decision' => 'reject'])->assertSessionHasErrors('note');
        $this->actingAs($mod)->post("/moderasi/usulan/$id/keputusan", ['decision' => 'reject', 'note' => 'Sudah terdaftar.', 'duplicate_of' => $original->id])->assertSessionDoesntHaveErrors();

        $s = DB::table('place_submissions')->find($id);
        $this->assertSame('REJECTED', $s->status);
        $this->assertSame($original->id, (int) $s->place_id);
        $this->assertSame('Sudah terdaftar.', $s->review_note);
    }

    public function test_submission_cannot_be_decided_twice_nor_by_its_author_nor_by_users(): void
    {
        User::factory()->admin()->create(); // ada peninjau lain, jadi aturan empat mata berlaku
        $this->district();
        $mod = User::factory()->admin()->create();
        $id = $this->pendingSubmission($mod);
        $this->actingAs($mod)->post("/moderasi/usulan/$id/keputusan", ['decision' => 'approve'])->assertForbidden();
        $this->actingAs($mod)->get('/moderasi/tempat')->assertOk()->assertDontSee('Kopi Baru Coblong');

        $id2 = $this->pendingSubmission(User::factory()->create(), ['name' => 'Tempat Lain Lagi', 'lat' => -6.93]);
        $other = User::factory()->admin()->create();
        $this->actingAs($other)->post("/moderasi/usulan/$id2/keputusan", ['decision' => 'approve'])->assertRedirect();
        $this->actingAs($other)->post("/moderasi/usulan/$id2/keputusan", ['decision' => 'approve'])->assertForbidden();
        $this->actingAs(User::factory()->create())->post("/moderasi/usulan/$id2/keputusan", ['decision' => 'approve'])->assertForbidden();
        $this->assertSame(1, DB::table('places')->where('name', 'Tempat Lain Lagi')->count());
    }

    public function test_my_submissions_page_shows_status_and_rejection_reason(): void
    {
        $this->district();
        $u = User::factory()->create();
        $id = $this->pendingSubmission($u);
        $this->actingAs(User::factory()->admin()->create())->post("/moderasi/usulan/$id/keputusan", ['decision' => 'reject', 'note' => 'Lokasi tidak sesuai.']);

        $this->actingAs($u)->get('/usulan-saya')->assertOk()->assertSee('Ditolak')->assertSee('Lokasi tidak sesuai.');
    }

    // ---- FC-10A / FC-10C ----

    public function test_place_report_rules(): void
    {
        $user = User::factory()->create();
        $place = $this->place();
        $this->actingAs($user);

        $this->post("/tempat/{$place->slug}/laporan-info", ['kind' => 'WRONG_INFO'])->assertSessionHasErrors('note');
        $this->post("/tempat/{$place->slug}/laporan-info", ['kind' => 'CLOSED'])->assertRedirect()->assertSessionHas('status');
        $this->post("/tempat/{$place->slug}/laporan-info", ['kind' => 'CLOSED'])->assertForbidden(); // sudah ada laporan OPEN
        $this->assertSame(1, DB::table('place_reports')->count());
        $this->assertSame('ACTIVE', $place->fresh()->status->value); // laporan tidak mengubah data otomatis
    }

    public function test_moderator_closes_place_and_all_open_reports_resolve(): void
    {
        $place = $this->place();
        $a = User::factory()->create();
        $b = User::factory()->create();
        foreach ([$a, $b] as $u) {
            $this->actingAs($u)->post("/tempat/{$place->slug}/laporan-info", ['kind' => 'CLOSED']);
        }
        $reportId = DB::table('place_reports')->orderBy('id')->value('id');

        $this->actingAs(User::factory()->admin()->create())->post("/moderasi/laporan-info/$reportId/keputusan", ['decision' => 'close'])->assertRedirect();

        $this->assertSame('CLOSED', $place->fresh()->status->value);
        $this->assertSame(2, DB::table('place_reports')->where('status', 'RESOLVED')->count());
        $this->get("/tempat/{$place->slug}")->assertSee('Tempat sudah tutup');
    }

    public function test_moderator_dismisses_report_and_cannot_decide_own(): void
    {
        User::factory()->admin()->create(); // ada peninjau lain, jadi aturan empat mata berlaku
        $place = $this->place();
        $mod = User::factory()->admin()->create();
        $this->actingAs($mod)->post("/tempat/{$place->slug}/laporan-info", ['kind' => 'CLOSED']);
        $own = DB::table('place_reports')->value('id');
        $this->actingAs($mod)->post("/moderasi/laporan-info/$own/keputusan", ['decision' => 'dismiss'])->assertForbidden();

        $reporter = User::factory()->create();
        $this->actingAs($reporter)->post("/tempat/{$place->slug}/laporan-info", ['kind' => 'DUPLICATE']);
        $id = DB::table('place_reports')->where('reporter_id', $reporter->id)->value('id');
        $this->actingAs($mod)->post("/moderasi/laporan-info/$id/keputusan", ['decision' => 'dismiss'])->assertRedirect();

        $this->assertSame('DISMISSED', DB::table('place_reports')->find($id)->status);
        $this->assertSame('ACTIVE', $place->fresh()->status->value);
    }

    public function test_claim_verification_grants_owner_management_rights(): void
    {
        $place = $this->place();
        $claimant = User::factory()->create();

        $this->actingAs($claimant)->get("/pemilik/tempat/{$place->slug}")->assertForbidden();
        $this->actingAs($claimant)->post("/pemilik/tempat/{$place->slug}/klaim", ['evidence' => UploadedFile::fake()->create('izin.pdf', 100, 'application/pdf')])->assertRedirect();
        $this->actingAs($claimant)->get("/pemilik/tempat/{$place->slug}")->assertForbidden(); // PENDING belum memberi hak
        $this->actingAs($claimant)->post("/pemilik/tempat/{$place->slug}/klaim", ['evidence' => UploadedFile::fake()->create('izin.pdf', 100, 'application/pdf')])->assertForbidden();

        $claimId = DB::table('place_ownerships')->value('id');
        $this->actingAs($claimant)->post("/moderasi/klaim/$claimId/keputusan", ['decision' => 'valid'])->assertForbidden(); // bukan moderator
        $this->actingAs(User::factory()->admin()->create())->post("/moderasi/klaim/$claimId/keputusan", ['decision' => 'valid'])->assertRedirect();

        $row = DB::table('place_ownerships')->find($claimId);
        $this->assertSame('VERIFIED', $row->status);
        $this->assertNotNull($row->reviewed_by);
        $this->actingAs($claimant)->get("/pemilik/tempat/{$place->slug}")->assertOk();
    }

    public function test_rejected_claim_can_be_resubmitted_and_moderator_cannot_verify_own_claim(): void
    {
        User::factory()->admin()->create(); // ada peninjau lain, jadi aturan empat mata berlaku
        $place = $this->place();
        $mod = User::factory()->admin()->create();
        $claimant = User::factory()->create();
        $file = fn () => UploadedFile::fake()->create('izin.pdf', 100, 'application/pdf');

        $this->actingAs($claimant)->post("/pemilik/tempat/{$place->slug}/klaim", ['evidence' => $file()]);
        $id = DB::table('place_ownerships')->value('id');
        $this->actingAs($mod)->post("/moderasi/klaim/$id/keputusan", ['decision' => 'invalid']);
        $this->assertSame('REJECTED', DB::table('place_ownerships')->find($id)->status);

        $this->actingAs($claimant)->post("/pemilik/tempat/{$place->slug}/klaim", ['evidence' => $file()])->assertRedirect()->assertSessionHas('status');
        $this->assertSame(2, DB::table('place_ownerships')->count());

        $this->actingAs($mod)->post("/pemilik/tempat/{$place->slug}/klaim", ['evidence' => $file()]);
        $own = DB::table('place_ownerships')->where('user_id', $mod->id)->value('id');
        $this->actingAs($mod)->post("/moderasi/klaim/$own/keputusan", ['decision' => 'valid'])->assertForbidden();
    }

    public function test_evidence_is_private_to_moderators(): void
    {
        $place = $this->place();
        $claimant = User::factory()->create();
        $this->actingAs($claimant)->post("/pemilik/tempat/{$place->slug}/klaim", ['evidence' => UploadedFile::fake()->create('izin.pdf', 100, 'application/pdf')]);
        $id = DB::table('place_ownerships')->value('id');

        $this->actingAs($claimant)->get("/moderasi/bukti/klaim/$id")->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())->get("/moderasi/bukti/klaim/$id")->assertOk();
        $this->get('/media/'.DB::table('place_ownerships')->value('evidence_path'))->assertNotFound();
    }
}
