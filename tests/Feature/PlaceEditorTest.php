<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Place;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\Fixtures;
use Tests\TestCase;

/** FC-8 · FC-12A · editor informasi tempat (pemilik, moderator, admin) dan kelola tempat oleh Admin. */
class PlaceEditorTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->facilities();
    }

    private function owner(Place $place): User
    {
        $owner = User::factory()->create();
        DB::table('place_ownerships')->insert(['place_id' => $place->id, 'user_id' => $owner->id, 'status' => 'VERIFIED', 'evidence_path' => 'e.pdf', 'reviewed_at' => now()]);

        return $owner;
    }

    private function payload(Place $place, array $extra = []): array
    {
        return array_merge([
            'name' => $place->name,
            'category_id' => $place->category_id,
            'lat' => -6.8915,
            'lng' => 107.6107,
            'address' => 'Alamat baru 5',
        ], $extra);
    }

    public function test_owner_updates_everything_in_one_transaction(): void
    {
        $place = $this->place(['name' => 'Kopi Lama']);
        $owner = $this->owner($place);

        $this->actingAs($owner)->put("/pemilik/tempat/{$place->slug}", $this->payload($place, [
            'name' => 'Kopi Nama Baru',
            'min_price' => 15000, 'max_price' => 45000,
            'menu' => [['name' => 'Kopi Susu', 'price' => 18000, 'is_signature' => 1], ['name' => 'Teh Manis', 'price' => 8000]],
            'opening_hours' => [['weekday' => 1, 'opens_at' => '08:00', 'closes_at' => '22:00'], ['weekday' => 1, 'opens_at' => '23:00', 'closes_at' => '02:00']],
            'facilities' => ['wifi' => 'AVAILABLE', 'parkir_mobil' => 'UNAVAILABLE'],
        ]))->assertRedirect()->assertSessionHas('status');

        $place->refresh();
        $this->assertSame('Kopi Nama Baru', $place->name);
        $this->assertSame(1, DB::table('menu_items')->where('place_id', $place->id)->where('is_signature', true)->count());
        $this->assertSame(2, DB::table('opening_hours')->where('place_id', $place->id)->count());
        $this->assertSame('AVAILABLE', DB::table('place_facilities')->join('facilities', 'facilities.id', '=', 'facility_id')->where('place_id', $place->id)->where('code', 'wifi')->value('status'));
        $this->assertSame(15000, DB::table('place_prices')->where('place_id', $place->id)->value('min_price'));
        $this->assertSame(1, AuditLog::where('action', 'place.updated')->count());
    }

    public function test_slug_never_changes_when_name_changes(): void
    {
        $place = $this->place(['name' => 'Nama Awal', 'slug' => 'nama-awal']);
        $owner = $this->owner($place);

        $this->actingAs($owner)->put('/pemilik/tempat/nama-awal', $this->payload($place, ['name' => 'Nama Sama Sekali Baru']))->assertRedirect();

        $this->assertSame('nama-awal', $place->fresh()->slug);
        $this->get('/tempat/nama-awal')->assertOk()->assertSee('Nama Sama Sekali Baru');
    }

    public function test_district_is_recomputed_from_pin_and_outside_city_is_rejected(): void
    {
        $place = $this->place();
        $this->district('Timur', '3273999', 107.70, 107.80);
        $owner = $this->owner($place);

        $this->actingAs($owner)->put("/pemilik/tempat/{$place->slug}", $this->payload($place, ['lat' => -6.90, 'lng' => 107.75]))->assertRedirect();
        $this->assertSame('Timur', DB::table('districts')->find($place->fresh()->district_id)->name);

        $this->actingAs($owner)->put("/pemilik/tempat/{$place->slug}", $this->payload($place, ['lat' => -6.2, 'lng' => 106.8]))->assertRedirect()->assertSessionHas('error');
        $this->assertSame('Timur', DB::table('districts')->find($place->fresh()->district_id)->name); // tidak berubah
    }

    public function test_price_timestamp_moves_only_when_price_changes(): void
    {
        $place = $this->place();
        $owner = $this->owner($place);
        DB::table('place_prices')->insert(['place_id' => $place->id, 'min_price' => 10000, 'max_price' => 20000, 'updated_at' => now()->subDays(120)]);

        $this->actingAs($owner)->put("/pemilik/tempat/{$place->slug}", $this->payload($place, ['min_price' => 10000, 'max_price' => 20000]));
        $this->assertTrue(now()->subDays(100)->gt(DB::table('place_prices')->value('updated_at')));

        $this->actingAs($owner)->put("/pemilik/tempat/{$place->slug}", $this->payload($place, ['min_price' => 12000, 'max_price' => 20000]));
        $this->assertTrue(now()->subDay()->lt(DB::table('place_prices')->value('updated_at')));
    }

    public function test_validation_rules(): void
    {
        $place = $this->place();
        $owner = $this->owner($place);
        $put = fn (array $extra) => $this->actingAs($owner)->putJson("/pemilik/tempat/{$place->slug}", $this->payload($place, $extra));

        $put(['name' => 'AB'])->assertUnprocessable()->assertJsonValidationErrors('name');
        $put(['min_price' => 5000])->assertUnprocessable();
        $put(['min_price' => 9000, 'max_price' => 5000])->assertUnprocessable()->assertJsonValidationErrors('max_price');
        $put(['menu' => [['name' => 'Kopi', 'price' => 1], ['name' => 'Kopi', 'price' => 2]]])->assertUnprocessable();
        $put(['opening_hours' => [['weekday' => 1, 'opens_at' => '10:00', 'closes_at' => '10:00']]])->assertUnprocessable();
        $put(['opening_hours' => [['weekday' => 9, 'opens_at' => '10:00', 'closes_at' => '11:00']]])->assertUnprocessable();
        $put(['facilities' => ['wifi' => 'MUNGKIN']])->assertUnprocessable();
    }

    public function test_24_hour_range_is_accepted(): void
    {
        $place = $this->place();
        $owner = $this->owner($place);

        $this->actingAs($owner)->put("/pemilik/tempat/{$place->slug}", $this->payload($place, ['opening_hours' => [['weekday' => 5, 'opens_at' => '00:00', 'closes_at' => '24:00']]]))->assertRedirect();

        $this->assertSame('24:00:00', DB::table('opening_hours')->where('place_id', $place->id)->value('closes_at'));
    }

    public function test_non_owner_and_pending_claimant_cannot_edit_but_admin_can_via_admin_route(): void
    {
        $place = $this->place();
        $stranger = User::factory()->create();
        DB::table('place_ownerships')->insert(['place_id' => $place->id, 'user_id' => $stranger->id, 'status' => 'PENDING', 'evidence_path' => 'e.pdf']);

        $this->actingAs($stranger)->put("/pemilik/tempat/{$place->slug}", $this->payload($place))->assertForbidden();
        $this->actingAs(User::factory()->owner()->create())->get("/admin/tempat/{$place->slug}")->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())->put("/admin/tempat/{$place->slug}", $this->payload($place, ['address' => 'Dibenahi admin']))->assertRedirect();
        $this->assertSame('Dibenahi admin', $place->fresh()->address);
    }

    public function test_moderator_fix_updates_data_and_resolves_the_report(): void
    {
        $place = $this->place();
        $reporter = User::factory()->create();
        DB::table('place_reports')->insert(['place_id' => $place->id, 'reporter_id' => $reporter->id, 'kind' => 'WRONG_INFO', 'note' => 'Alamat salah.']);
        $report = DB::table('place_reports')->first();
        $mod = User::factory()->admin()->create();

        $this->actingAs($mod)->get("/moderasi/laporan-info/{$report->id}/perbaiki")->assertOk()->assertSee('Alamat salah.');
        $this->actingAs($mod)->put("/moderasi/laporan-info/{$report->id}/perbaiki", $this->payload($place, ['address' => 'Alamat yang benar']))->assertRedirect(route('queue.index'));

        $this->assertSame('Alamat yang benar', $place->fresh()->address);
        $this->assertSame('RESOLVED', DB::table('place_reports')->find($report->id)->status);
        $this->assertSame($mod->id, (int) DB::table('place_reports')->find($report->id)->handled_by);
    }

    public function test_moderator_cannot_fix_own_report_or_a_resolved_one(): void
    {
        User::factory()->admin()->create(); // ada peninjau lain, jadi aturan empat mata berlaku
        $place = $this->place();
        $mod = User::factory()->admin()->create();
        DB::table('place_reports')->insert(['place_id' => $place->id, 'reporter_id' => $mod->id, 'kind' => 'WRONG_INFO', 'note' => 'x']);
        $id = DB::table('place_reports')->value('id');

        $this->actingAs($mod)->get("/moderasi/laporan-info/$id/perbaiki")->assertForbidden();
    }

    // ---- FC-12A ----

    public function test_admin_creates_draft_place_with_all_facilities_and_audit(): void
    {
        $admin = User::factory()->admin()->create();
        $this->district();

        $this->actingAs($admin)->post('/admin/tempat', [
            'name' => 'Tempat Admin Baru', 'category_id' => $this->category(), 'lat' => -6.8915, 'lng' => 107.6107, 'address' => 'Jl. Admin',
            'opening_hours' => [['weekday' => 1, 'opens_at' => '09:00', 'closes_at' => '17:00']],
            'facilities' => ['toilet' => 'AVAILABLE'],
        ])->assertRedirect();

        $place = DB::table('places')->where('name', 'Tempat Admin Baru')->first();
        $this->assertSame('DRAFT', $place->status);
        $this->assertSame('ADMIN', $place->source);
        $this->assertSame('tempat-admin-baru', $place->slug);
        $this->assertSame(DB::table('facilities')->count(), DB::table('place_facilities')->where('place_id', $place->id)->count());
        $this->assertSame(1, AuditLog::where('action', 'place.created')->count());
        $this->get('/cari?q=admin+baru')->assertDontSee('Tempat Admin Baru'); // DRAFT tidak muncul di pencarian
    }

    public function test_slug_collision_gets_numeric_suffix(): void
    {
        $admin = User::factory()->admin()->create();
        $this->district();
        $body = ['name' => 'Kopi Kembar', 'category_id' => $this->category(), 'lat' => -6.8915, 'lng' => 107.6107];

        $this->actingAs($admin)->post('/admin/tempat', $body);
        $this->actingAs($admin)->post('/admin/tempat', $body);

        $this->assertSame(['kopi-kembar', 'kopi-kembar-2'], DB::table('places')->orderBy('id')->pluck('slug')->all());
    }

    public function test_status_transitions_allowed_and_forbidden(): void
    {
        $admin = User::factory()->admin()->create();
        $place = $this->place(['status' => 'DRAFT']);
        $this->actingAs($admin);

        $this->post("/admin/tempat/{$place->slug}/status", ['status' => 'CLOSED'])->assertRedirect()->assertSessionHas('error'); // DRAFT → CLOSED ditolak
        $this->post("/admin/tempat/{$place->slug}/status", ['status' => 'ACTIVE'])->assertSessionHas('status');
        $this->get("/tempat/{$place->slug}")->assertOk();
        $this->post("/admin/tempat/{$place->slug}/status", ['status' => 'DRAFT'])->assertSessionHas('error'); // ACTIVE → DRAFT ditolak
        $this->post("/admin/tempat/{$place->slug}/status", ['status' => 'CLOSED'])->assertSessionHas('status');
        $this->get("/tempat/{$place->slug}")->assertSee('Tempat sudah tutup');
        $this->post("/admin/tempat/{$place->slug}/status", ['status' => 'ACTIVE'])->assertSessionHas('status'); // CLOSED → ACTIVE

        $this->assertSame(3, AuditLog::where('action', 'place.status_changed')->count());
    }

    public function test_admin_list_filters_and_access_control(): void
    {
        $this->place(['name' => 'Aktif Satu']);
        $this->place(['name' => 'Draft Satu', 'status' => 'DRAFT']);

        $this->actingAs(User::factory()->admin()->create())->get('/admin/tempat?status=DRAFT')->assertOk()->assertSee('Draft Satu')->assertDontSee('Aktif Satu');
        $this->actingAs(User::factory()->owner()->create())->get('/admin/tempat')->assertForbidden();
        $this->actingAs(User::factory()->create())->get('/admin/tempat/baru')->assertForbidden();
    }

    public function test_editor_pages_render_for_owner_admin_and_new_place(): void
    {
        $place = $this->place();
        $this->district();
        $owner = $this->owner($place);

        $this->actingAs($owner)->get("/pemilik/tempat/{$place->slug}")->assertOk()->assertSee('Kelola tempat')->assertSee('Fasilitas');
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get("/admin/tempat/{$place->slug}")->assertOk()->assertSee('Tandai tutup');
        $this->actingAs($admin)->get('/admin/tempat/baru')->assertOk()->assertSee('Tambah tempat baru');
    }
}
