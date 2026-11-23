<?php

namespace Tests\Feature;

use App\Models\Place;
use App\Models\User;
use App\Services\OsmImportService;
use App\Services\PlaceAdminService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Support\Fixtures;
use Tests\TestCase;

/** places:trim — pangkas tempat per kategori: data pengguna aman, yang lengkap dan merata dipertahankan, titik OSM diblokir. */
class PlaceTrimTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    private int $west;

    private int $east;

    /** @var array<string, Place> */
    private array $p = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->west = $this->district('Barat', '3273901', 107.55, 107.62);
        $this->east = $this->district('Timur', '3273902', 107.62, 107.70);
        $this->facilities();

        // Urutan id sengaja: tanpa pembagian per kecamatan, "alamat2-barat" (id lebih kecil) akan dipilih sebelum "alamat-timur".
        $this->p['komunitas'] = $this->osmPlace('komunitas', $this->west, source: 'ADMIN');
        $this->p['favorit'] = $this->osmPlace('favorit', $this->west);
        $this->p['lengkap'] = $this->osmPlace('lengkap', $this->west, address: 'Jl. Lengkap', hours: true);
        $this->p['alamat-barat'] = $this->osmPlace('alamat-barat', $this->west, address: 'Jl. Barat 1');
        $this->p['alamat2-barat'] = $this->osmPlace('alamat2-barat', $this->west, address: 'Jl. Barat 2');
        $this->p['alamat-timur'] = $this->osmPlace('alamat-timur', $this->east, address: 'Jl. Timur');
        $this->p['kosong'] = $this->osmPlace('kosong', $this->east, aliases: ['way/9001']);
        $this->p['kuliner'] = $this->osmPlace('kuliner', $this->east, category: 'kuliner');

        DB::table('favorites')->insert(['user_id' => User::factory()->create()->id, 'place_id' => $this->p['favorit']->id]);
    }

    /** @param list<string> $aliases */
    private function osmPlace(string $name, int $district, string $category = 'cafe', ?string $address = null, bool $hours = false, string $source = 'OSM', array $aliases = []): Place
    {
        static $osmId = 5000;
        $osm = $source === 'OSM' ? ++$osmId : null;

        $id = DB::selectOne(
            "INSERT INTO places (slug, name, category_id, district_id, address, location, source, osm_type, osm_id, osm_aliases, status)
             VALUES (?, ?, ?, ?, ?, ST_GeogFromText(?), ?, ?, ?, ?::jsonb, 'ACTIVE') RETURNING id",
            [Str::slug($name).'-'.Str::lower(Str::random(4)), $name, $this->category($category), $district, $address,
                $district === $this->west ? 'POINT(107.58 -6.90)' : 'POINT(107.66 -6.90)', $source, $osm ? 'node' : null, $osm, json_encode($aliases)],
        )->id;
        if ($hours) {
            DB::table('opening_hours')->insert(['place_id' => $id, 'weekday' => 1, 'opens_at' => '08:00', 'closes_at' => '22:00']);
        }

        return Place::findOrFail($id);
    }

    /** @return list<string> */
    private function remaining(): array
    {
        return DB::table('places')->orderBy('id')->pluck('name')->all();
    }

    public function test_preview_changes_nothing_and_shows_the_plan(): void
    {
        $this->artisan('places:trim', ['targets' => ['cafe=5']])
            ->expectsOutputToContain('Pratinjau saja: 2 tempat akan dihapus')
            ->assertSuccessful();

        $this->assertCount(8, $this->remaining());
        $this->assertSame(0, DB::table('osm_exclusions')->count());
    }

    public function test_trim_keeps_user_data_then_complete_places_spread_over_districts(): void
    {
        $this->artisan('places:trim', ['targets' => ['cafe=5'], '--force' => true])
            ->expectsOutputToContain('2 tempat dihapus')
            ->assertSuccessful();

        $this->assertSame(['komunitas', 'favorit', 'lengkap', 'alamat-barat', 'alamat-timur', 'kuliner'], $this->remaining());

        // Titik OSM yang dihapus, termasuk kembaran yang pernah digabung (osm_aliases), diblokir dari impor ulang.
        $this->assertSame(
            ['node/'.$this->p['alamat2-barat']->osm_id, 'node/'.$this->p['kosong']->osm_id, 'way/9001'],
            DB::table('osm_exclusions')->orderBy('osm_type')->orderBy('osm_id')->get()->map(fn ($r) => "$r->osm_type/$r->osm_id")->all(),
        );
        $this->assertSame(['TRIMMED'], DB::table('osm_exclusions')->distinct()->pluck('reason')->all());

        $audit = DB::table('audit_logs')->where('action', 'place.trimmed')->first();
        $this->assertSame(2, json_decode($audit->payload, true)['hasil']['cafe']['delete']);
        $this->assertSame(0, DB::table('opening_hours')->whereNotIn('place_id', DB::table('places')->select('id'))->count());
    }

    public function test_places_with_user_data_stay_even_above_the_target(): void
    {
        $this->artisan('places:trim', ['targets' => ['cafe=0'], '--force' => true])
            ->expectsOutputToContain('2 tempat punya data pengguna')
            ->assertSuccessful();

        $this->assertSame(['komunitas', 'favorit', 'kuliner'], $this->remaining());
    }

    public function test_unknown_category_or_bad_format_is_refused(): void
    {
        $this->artisan('places:trim', ['targets' => ['kopi=5']])->expectsOutputToContain('Kategori "kopi" tidak dikenal')->assertFailed();
        $this->artisan('places:trim', ['targets' => ['cafe']])->expectsOutputToContain('Format "cafe" salah')->assertExitCode(2);
        $this->assertCount(8, $this->remaining());
    }

    public function test_osm_import_skips_trimmed_and_admin_deleted_points(): void
    {
        config(['ulinkabandung.overpass_retry_ms' => [0, 0, 0], 'ulinkabandung.osm_import_bps_prefix' => '3273']);
        $this->artisan('places:trim', ['targets' => ['cafe=5'], '--force' => true])->assertSuccessful();
        app(PlaceAdminService::class)->delete($this->p['kuliner'], User::factory()->admin()->create());
        $this->assertSame('DELETED', DB::table('osm_exclusions')->where('osm_id', $this->p['kuliner']->osm_id)->value('reason'));

        Http::fake(fn () => Http::response(['elements' => [
            ['type' => 'node', 'id' => $this->p['alamat2-barat']->osm_id, 'lat' => -6.90, 'lon' => 107.58, 'tags' => ['name' => 'alamat2-barat']],
            ['type' => 'node', 'id' => $this->p['kuliner']->osm_id, 'lat' => -6.90, 'lon' => 107.66, 'tags' => ['name' => 'kuliner']],
            ['type' => 'way', 'id' => 9001, 'center' => ['lat' => -6.91, 'lon' => 107.66], 'tags' => ['name' => 'Kembaran lama']],
            ['type' => 'node', 'id' => 7777, 'lat' => -6.92, 'lon' => 107.60, 'tags' => ['name' => 'Kopi Baru Sungguhan']],
        ]]));

        $summary = app(OsmImportService::class)->run();

        $this->assertSame(1, $summary->added);
        $this->assertSame(3, $summary->skippedExcluded);
        $this->assertSame(0, $summary->skippedDuplicate);
        $this->assertTrue(DB::table('places')->where('name', 'Kopi Baru Sungguhan')->exists());
        $this->assertFalse(DB::table('places')->whereIn('name', ['alamat2-barat', 'Kembaran lama'])->exists());
    }
}
