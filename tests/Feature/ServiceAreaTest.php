<?php

namespace Tests\Feature;

use App\Models\District;
use App\Models\User;
use App\Services\GeoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\Fixtures;
use Tests\TestCase;

/**
 * Wilayah layanan: kecamatan asli, zona sekitar (boleh dengan peringatan), dan terlalu jauh (ditolak).
 * Kecamatan uji (Fixtures::district) berupa kotak 107,55-107,70 BT dan -7,00 sampai -6,85 LS.
 */
class ServiceAreaTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    private const INSIDE = [-6.8915, 107.6107];

    private const NEARBY_EAST = [-6.92, 107.74];   // sekitar 4 km di timur kotak

    private const LEMBANG = [-6.8120, 107.6180];

    private const SUBANG = [-6.5693, 107.7608];

    private const GARUT = [-7.2139, 107.9068];

    private function geo(): GeoService
    {
        $this->district();
        $geo = app(GeoService::class);
        $geo->rebuildNearbyZone();

        return $geo;
    }

    private function submission(array $at): array
    {
        return [
            'name' => 'Kopi Perbatasan',
            'category_id' => $this->category('cafe'),
            'lat' => $at[0],
            'lng' => $at[1],
            'address' => 'Jl. Contoh',
            'submission_key' => (string) Str::uuid(),
        ];
    }

    public function test_coverage_has_three_levels(): void
    {
        $geo = $this->geo();

        $this->assertSame('inside', $geo->coverageAt(...self::INSIDE)['status']);
        foreach ([self::NEARBY_EAST, self::LEMBANG, self::SUBANG] as $point) {
            $this->assertSame('nearby', $geo->coverageAt(...$point)['status'], json_encode($point));
        }

        $far = $geo->coverageAt(...self::GARUT);
        $this->assertSame('far', $far['status']);
        $this->assertGreaterThan(config('ulinkabandung.nearby_zone_km'), $far['distance_km']);
        $this->assertStringContainsString('terlalu jauh', $far['message']);
        $this->assertStringContainsString('Garut', $far['message']);
    }

    public function test_zone_never_overlaps_real_districts_and_rebuild_is_stable(): void
    {
        $geo = $this->geo();
        $first = DB::selectOne('SELECT ST_Area(boundary) AS a FROM districts WHERE bps_code = ?', [$geo->zoneCode()])->a;
        $geo->rebuildNearbyZone();

        $this->assertSame(1, DB::table('districts')->where('bps_code', $geo->zoneCode())->count());
        $this->assertEqualsWithDelta($first, DB::selectOne('SELECT ST_Area(boundary) AS a FROM districts WHERE bps_code = ?', [$geo->zoneCode()])->a, 1.0);
        $this->assertSame(0, (int) DB::selectOne(
            'SELECT count(*) AS c FROM districts a JOIN districts b ON a.id < b.id AND ST_Intersects(a.boundary::geometry, b.boundary::geometry)
             WHERE ST_Area(ST_Intersection(a.boundary::geometry, b.boundary::geometry)::geography) > 0',
        )->c);
    }

    public function test_real_district_wins_over_zone_at_a_point(): void
    {
        $geo = $this->geo();

        $this->assertNotSame($geo->zoneCode(), District::find($geo->districtIdAt(...self::INSIDE))->bps_code);
        $this->assertSame($geo->zoneCode(), District::find($geo->districtIdAt(...self::LEMBANG))->bps_code);
    }

    public function test_submission_in_zone_is_accepted_and_far_one_is_rejected_with_distance(): void
    {
        $geo = $this->geo();
        $user = User::factory()->create();

        $this->actingAs($user)->postJson('/usulkan', $this->submission(self::LEMBANG))->assertCreated();
        $this->assertSame(
            District::where('bps_code', $geo->zoneCode())->value('id'),
            (int) DB::table('place_submissions')->value('district_id'),
        );

        $this->postJson('/usulkan', $this->submission(self::GARUT))
            ->assertUnprocessable()
            ->assertJsonFragment(['message' => $geo->outsideMessage(...self::GARUT)]);
        $this->assertSame(1, DB::table('place_submissions')->count());
    }

    public function test_pin_check_endpoint_reports_zone_and_message(): void
    {
        $this->geo();
        $this->actingAs(User::factory()->create());

        $this->getJson('/usulkan/cek-duplikat?lat='.self::INSIDE[0].'&lng='.self::INSIDE[1])
            ->assertOk()->assertJson(['in_city' => true, 'zone' => 'inside', 'message' => null]);

        $nearby = $this->getJson('/usulkan/cek-duplikat?lat='.self::LEMBANG[0].'&lng='.self::LEMBANG[1])
            ->assertOk()->assertJson(['in_city' => true, 'zone' => 'nearby']);
        $this->assertStringContainsString('di luar Kota Bandung', $nearby->json('message'));

        $this->getJson('/usulkan/cek-duplikat?lat='.self::GARUT[0].'&lng='.self::GARUT[1])
            ->assertOk()->assertJson(['in_city' => false, 'zone' => 'far'])
            ->assertJsonPath('distance_km', fn ($km) => $km > 12);
    }

    public function test_admin_cannot_create_overlapping_district_but_can_add_one_inside_the_zone(): void
    {
        $geo = $this->geo();
        $admin = User::factory()->admin()->create();

        $overlap = '{"type":"Polygon","coordinates":[[[107.60,-6.90],[107.62,-6.90],[107.62,-6.92],[107.60,-6.92],[107.60,-6.90]]]}';
        $this->actingAs($admin)->post('/admin/kecamatan', ['bps_code' => '9990001', 'name' => 'Menimpa', 'lat' => -6.91, 'lng' => 107.61, 'boundary' => $overlap])
            ->assertSessionHas('error');
        $this->assertDatabaseMissing('districts', ['bps_code' => '9990001']);

        // Area baru di zona (timur kotak uji): zona menyusut, dan tempat di dalamnya pindah ke kecamatan baru.
        $place = $this->place(['lat' => -6.92, 'lng' => 107.73]);
        DB::table('places')->where('id', $place->id)->update(['district_id' => District::where('bps_code', $geo->zoneCode())->value('id')]);

        $inZone = '{"type":"Polygon","coordinates":[[[107.72,-6.90],[107.76,-6.90],[107.76,-6.94],[107.72,-6.94],[107.72,-6.90]]]}';
        $this->post('/admin/kecamatan', ['bps_code' => '9990002', 'name' => 'Kecamatan Baru', 'lat' => -6.92, 'lng' => 107.74, 'boundary' => $inZone])
            ->assertRedirect(route('admin.districts.index'));

        $newId = (int) District::where('bps_code', '9990002')->value('id');
        $this->assertSame($newId, $geo->districtIdAt(-6.92, 107.73));
        $this->assertSame($newId, (int) DB::table('places')->where('id', $place->id)->value('district_id'));
        $this->assertSame('inside', $geo->coverageAt(-6.92, 107.73)['status']);
        $this->assertSame(0, (int) DB::selectOne(
            'SELECT count(*) AS c FROM districts a JOIN districts b ON a.id < b.id AND ST_Intersects(a.boundary::geometry, b.boundary::geometry)
             WHERE ST_Area(ST_Intersection(a.boundary::geometry, b.boundary::geometry)::geography) > 0',
        )->c);
    }

    public function test_zone_district_cannot_be_edited_or_deleted_from_admin(): void
    {
        $geo = $this->geo();
        $zone = District::where('bps_code', $geo->zoneCode())->firstOrFail();
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->delete("/admin/kecamatan/{$zone->id}")->assertSessionHas('error');
        $this->put("/admin/kecamatan/{$zone->id}", ['bps_code' => 'X1', 'name' => 'Ganti', 'lat' => -6.9, 'lng' => 107.6, 'boundary' => ''])
            ->assertSessionHas('error');

        $this->assertDatabaseHas('districts', ['id' => $zone->id, 'bps_code' => $geo->zoneCode()]);
        $this->get('/admin/kecamatan')->assertOk()->assertSee('Zona otomatis');
    }

    public function test_district_boundary_cannot_be_changed_to_leave_existing_places_outside(): void
    {
        $this->geo();
        $admin = User::factory()->admin()->create();
        $districtId = $this->district();
        $this->place(); // di -6.8915, 107.6107 (dalam kotak uji)

        $smallElsewhere = '{"type":"Polygon","coordinates":[[[107.56,-6.99],[107.57,-6.99],[107.57,-6.98],[107.56,-6.98],[107.56,-6.99]]]}';
        $before = DB::selectOne('SELECT ST_Area(boundary) AS a FROM districts WHERE id = ?', [$districtId])->a;

        $this->actingAs($admin)
            ->put("/admin/kecamatan/{$districtId}", ['bps_code' => '3273230', 'name' => 'Coblong', 'lat' => -6.985, 'lng' => 107.565, 'boundary' => $smallElsewhere])
            ->assertSessionHas('error');

        $this->assertEqualsWithDelta($before, DB::selectOne('SELECT ST_Area(boundary) AS a FROM districts WHERE id = ?', [$districtId])->a, 1.0);
        $this->assertSame(0, (int) DB::selectOne(
            'SELECT count(*) AS c FROM places p JOIN districts d ON d.id = p.district_id WHERE NOT ST_Covers(d.boundary, p.location)',
        )->c);
    }
}
