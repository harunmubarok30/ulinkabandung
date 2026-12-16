<?php

namespace Tests\Feature;

use App\Jobs\PurgeUserFilesJob;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Facility;
use App\Models\Place;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Support\Fixtures;
use Tests\TestCase;

/** Admin · dashboard, CRUD data master, hapus tempat/pengguna, audit log, dan akses per peran. */
class AdminPanelTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    public function test_only_admin_reaches_admin_pages(): void
    {
        foreach (['/admin', '/admin/kategori', '/admin/kecamatan', '/admin/fasilitas', '/admin/audit-log', '/admin/pengguna/baru'] as $url) {
            $this->actingAs(User::factory()->create())->get($url)->assertForbidden();
            $this->actingAs(User::factory()->owner()->create())->get($url)->assertForbidden();
            $this->actingAs($this->admin())->get($url)->assertOk();
        }
    }

    public function test_menu_differs_per_role(): void
    {
        $this->actingAs(User::factory()->owner()->create())->get('/')->assertSee('Tempat saya')->assertSee('Laporan Penilaian Tempat')->assertDontSee('Antrean tempat')->assertDontSee('Panel admin');
        $this->actingAs(User::factory()->create())->get('/')->assertDontSee('Panel admin')->assertDontSee('Laporan Penilaian Tempat')->assertDontSee('Tempat saya');
        $this->actingAs($this->admin())->get('/')->assertSee('Laporan Penilaian Tempat')->assertSee('Laporan Postingan Komunitas')->assertSee('Panel admin');
    }

    public function test_admin_has_a_panel_admin_link_in_the_navbar_that_lights_up_on_admin_and_moderation_pages(): void
    {
        $nav = function (string $html): string {
            $start = strpos($html, '<nav');

            return substr($html, $start, strpos($html, 'id="menu-akun"') - $start);
        };
        $link = 'href="'.route('admin.dashboard').'" ';
        $admin = $this->admin();

        $this->assertStringContainsString($link, $nav($this->actingAs($admin)->get('/')->getContent()));
        $this->assertStringNotContainsString($link, $nav($this->actingAs(User::factory()->owner()->create())->get('/')->getContent()));
        $this->assertStringNotContainsString($link, $nav($this->actingAs(User::factory()->create())->get('/')->getContent()));

        foreach (['/admin', '/moderasi', '/moderasi/tempat', '/moderasi/kabar'] as $url) {
            $html = $nav($this->actingAs($admin)->get($url)->assertOk()->getContent());
            $this->assertSame(1, substr_count($html, 'aria-current="page"'), $url);
            $this->assertMatchesRegularExpression('#'.preg_quote($link, '#').'\s*aria-current="page"#', $html, $url);
        }
    }

    public function test_category_crud_with_audit_and_in_use_guard(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post('/admin/kategori', ['code' => 'taman_bermain', 'name' => 'Taman bermain'])
            ->assertRedirect(route('admin.categories.index'));
        $category = Category::where('code', 'taman_bermain')->firstOrFail();

        $this->post('/admin/kategori', ['code' => 'taman_bermain', 'name' => 'Lagi'])->assertSessionHasErrors('code');
        $this->post('/admin/kategori', ['code' => 'Huruf Besar', 'name' => 'X'])->assertSessionHasErrors('code');

        $this->put("/admin/kategori/{$category->id}", ['name' => 'Taman', 'code' => 'diabaikan'])->assertRedirect();
        $this->assertSame('Taman', $category->fresh()->name);
        $this->assertSame('taman_bermain', $category->fresh()->code);

        $used = $this->category('cafe');
        $this->place(['category' => 'cafe']);
        $this->delete("/admin/kategori/{$used}")->assertSessionHas('error');
        $this->assertDatabaseHas('categories', ['id' => $used]);

        $this->delete("/admin/kategori/{$category->id}")->assertRedirect(route('admin.categories.index'));
        $this->assertDatabaseMissing('categories', ['id' => $category->id]);
        $this->assertEqualsCanonicalizing(
            ['category.created', 'category.updated', 'category.deleted'],
            AuditLog::where('subject_type', 'Category')->where('subject_id', $category->id)->pluck('action')->all(),
        );
    }

    public function test_new_facility_is_backfilled_to_existing_places_and_used_one_cannot_be_deleted(): void
    {
        $this->facilities();
        $place = $this->place();

        $this->actingAs($this->admin())->post('/admin/fasilitas', ['code' => 'ruang_vip', 'name' => 'Ruang VIP', 'group' => 'UMUM'])
            ->assertRedirect(route('admin.facilities.index'));
        $facility = Facility::where('code', 'ruang_vip')->firstOrFail();

        $this->assertDatabaseHas('place_facilities', ['place_id' => $place->id, 'facility_id' => $facility->id, 'status' => 'UNKNOWN']);

        DB::table('place_facilities')->where('place_id', $place->id)->where('facility_id', $facility->id)->update(['status' => 'AVAILABLE']);
        $this->delete("/admin/fasilitas/{$facility->id}")->assertSessionHas('error');
        $this->assertDatabaseHas('facilities', ['id' => $facility->id]);

        DB::table('place_facilities')->where('facility_id', $facility->id)->update(['status' => 'UNKNOWN']);
        $this->delete("/admin/fasilitas/{$facility->id}")->assertRedirect(route('admin.facilities.index'));
        $this->assertDatabaseMissing('facilities', ['id' => $facility->id]);
        $this->assertDatabaseMissing('place_facilities', ['facility_id' => $facility->id]);
    }

    public function test_district_crud_keeps_boundary_when_blank_and_blocks_delete_when_used(): void
    {
        $polygon = '{"type":"Polygon","coordinates":[[[107.60,-6.90],[107.62,-6.90],[107.62,-6.92],[107.60,-6.92],[107.60,-6.90]]]}';

        $this->actingAs($this->admin())->post('/admin/kecamatan', [
            'bps_code' => '9999999', 'name' => 'Uji', 'lat' => -6.91, 'lng' => 107.61, 'boundary' => $polygon,
        ])->assertRedirect(route('admin.districts.index'));
        $id = (int) DB::table('districts')->where('bps_code', '9999999')->value('id');

        $this->post('/admin/kecamatan', ['bps_code' => '8888888', 'name' => 'Rusak', 'lat' => -6.91, 'lng' => 107.61, 'boundary' => '{"type":"Point","coordinates":[1,2]}'])
            ->assertSessionHasErrors('boundary');

        $this->put("/admin/kecamatan/{$id}", ['bps_code' => '9999999', 'name' => 'Uji Baru', 'lat' => -6.915, 'lng' => 107.615, 'boundary' => ''])
            ->assertRedirect(route('admin.districts.index'));
        $this->assertSame('Uji Baru', DB::table('districts')->where('id', $id)->value('name'));
        $this->assertTrue((bool) DB::selectOne('SELECT ST_Covers(boundary, ST_SetSRID(ST_MakePoint(107.61, -6.91), 4326)::geography) AS ok FROM districts WHERE id = ?', [$id])->ok);

        $this->place();
        $this->delete('/admin/kecamatan/'.$this->district())->assertSessionHas('error');

        $this->delete("/admin/kecamatan/{$id}")->assertRedirect(route('admin.districts.index'));
        $this->assertDatabaseMissing('districts', ['id' => $id]);
    }

    public function test_place_without_reviews_can_be_deleted_but_reviewed_place_cannot(): void
    {
        $this->facilities();
        $admin = $this->admin();
        $empty = $this->place(['name' => 'Kosong']);
        $reviewed = $this->place(['name' => 'Ramai']);
        $this->review(User::factory()->create(), $reviewed);

        $this->actingAs($admin)->delete("/admin/tempat/{$reviewed->slug}")->assertSessionHas('error');
        $this->assertDatabaseHas('places', ['id' => $reviewed->id]);

        $this->delete("/admin/tempat/{$empty->slug}")->assertRedirect(route('admin.places.index'));
        $this->assertNull(Place::find($empty->id));
        $this->assertDatabaseHas('audit_logs', ['action' => 'place.deleted', 'subject_id' => $empty->id, 'actor_id' => $admin->id]);

        $this->actingAs(User::factory()->owner()->create())->delete("/admin/tempat/{$reviewed->slug}")->assertForbidden();
    }

    public function test_admin_creates_account_for_any_role_who_can_then_log_in(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post('/admin/pengguna', [
            'name' => 'Mod Baru', 'email' => 'mod@example.test', 'role' => 'OWNER',
            'password' => 'Rahasia#2026x', 'password_confirmation' => 'Rahasia#2026x',
        ])->assertRedirect(route('admin.users.index'));

        $moderator = User::where('email', 'mod@example.test')->firstOrFail();
        $this->assertTrue($moderator->isPlaceOwner());
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.created', 'subject_id' => $moderator->id]);

        $this->post('/keluar');
        $this->post('/masuk', ['email' => 'mod@example.test', 'password' => 'Rahasia#2026x'])->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($moderator);
    }

    public function test_place_owner_cannot_create_accounts(): void
    {
        $this->actingAs(User::factory()->owner()->create())->post('/admin/pengguna', [
            'name' => 'X', 'email' => 'x@example.test', 'role' => 'ADMIN', 'password' => 'Rahasia#2026x', 'password_confirmation' => 'Rahasia#2026x',
        ])->assertForbidden();
    }

    public function test_admin_anonymizes_other_user_but_not_self(): void
    {
        $admin = $this->admin();
        $target = User::factory()->withPassword()->create();

        $this->actingAs($admin)->delete("/admin/pengguna/{$admin->id}")->assertForbidden();

        $this->delete("/admin/pengguna/{$target->id}")->assertRedirect(route('admin.users.index'));
        $fresh = $target->fresh();
        $this->assertTrue($fresh->isAnonymized());
        $this->assertNull($fresh->password);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.anonymized', 'subject_id' => $target->id, 'actor_id' => $admin->id]);
    }

    public function test_dashboard_and_audit_log_render_with_filters(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post('/admin/kategori', ['code' => 'baru', 'name' => 'Baru']);

        $this->get('/admin')->assertOk()->assertSee('Dashboard admin')->assertSee('category.created');
        $this->get('/admin/audit-log?action=category.created')->assertOk()->assertSee('category.created');
        $this->get('/admin/audit-log?action=place.deleted')->assertOk()->assertSee('Tidak ada catatan.');
    }

    public function test_deleting_a_place_queues_removal_of_ownership_evidence_files(): void
    {
        Queue::fake();
        $admin = User::factory()->admin()->create();
        $place = $this->place();
        DB::table('place_ownerships')->insert([
            'place_id' => $place->id, 'user_id' => User::factory()->create()->id, 'status' => 'PENDING', 'evidence_path' => 'evidence/bukti.pdf',
        ]);

        $this->actingAs($admin)->delete("/admin/tempat/{$place->slug}")->assertRedirect(route('admin.places.index'));

        $this->assertDatabaseMissing('places', ['id' => $place->id]);
        Queue::assertPushed(PurgeUserFilesJob::class, fn ($job) => $job->evidencePaths === ['evidence/bukti.pdf']);
    }
}
