<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Services\OsmImportService;
use App\Support\OsmHoursParser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\Fixtures;
use Tests\TestCase;

/** FC-11 · impor OSM: pemetaan, penyaringan, idempotensi, dan kegagalan tanpa efek samping. */
class OsmImportTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ulinkabandung.overpass_retry_ms' => [0, 0, 0]]);
        $this->district(); // kotak 107,55–107,70 BT dan 6,85–7,00 LS
        foreach (['cafe', 'kuliner', 'wisata', 'nongkrong'] as $c) {
            $this->category($c);
        }
        $this->facilities();
    }

    /** @param array<string, list<array<string, mixed>>> $byFilter potongan kueri → elemen */
    private function fakeOverpass(array $byFilter): void
    {
        Http::fake(function ($request) use ($byFilter) {
            foreach ($byFilter as $needle => $elements) {
                if (str_contains($request['data'], $needle)) {
                    return Http::response(['elements' => $elements]);
                }
            }

            return Http::response(['elements' => []]);
        });
    }

    /** @return array<string, list<array<string, mixed>>> */
    private function elements(): array
    {
        return [
            '"amenity"="cafe"' => [
                ['type' => 'node', 'id' => 101, 'lat' => -6.8915, 'lon' => 107.6107, 'tags' => [
                    'name' => 'Kopi Tag Lengkap', 'addr:street' => 'Jl. Ir. H. Juanda', 'addr:housenumber' => '12', 'addr:suburb' => 'Lebak Siliwangi',
                    'opening_hours' => 'Mo-Fr 08:00-22:00; Sa,Su 09:00-23:00', 'internet_access' => 'wlan', 'toilets' => 'no',
                ]],
                ['type' => 'way', 'id' => 202, 'center' => ['lat' => -6.90, 'lon' => 107.62], 'tags' => ['name' => 'Kafé Way Tengah']],
                ['type' => 'node', 'id' => 303, 'lat' => -6.89, 'lon' => 107.61, 'tags' => ['amenity' => 'cafe']],            // tanpa nama
                ['type' => 'node', 'id' => 404, 'lat' => -6.20, 'lon' => 106.80, 'tags' => ['name' => 'Kopi Jakarta']],       // di luar kota
            ],
            '"amenity"~' => [
                ['type' => 'node', 'id' => 101, 'lat' => -6.8915, 'lon' => 107.6107, 'tags' => ['name' => 'Kopi Tag Lengkap']], // ganda: kategori cafe menang
                ['type' => 'node', 'id' => 505, 'lat' => -6.91, 'lon' => 107.60, 'tags' => ['name' => "Warung Bu Siti's"]],
            ],
            '"leisure"="park"' => [
                ['type' => 'relation', 'id' => 606, 'center' => ['lat' => -6.89, 'lon' => 107.63], 'tags' => ['name' => 'Taman Kota']],
            ],
        ];
    }

    public function test_import_maps_filters_and_stores_new_places(): void
    {
        $this->fakeOverpass($this->elements());

        $summary = app(OsmImportService::class)->run();

        $this->assertSame(4, DB::table('places')->count());
        $this->assertSame(5, $summary->named);
        $this->assertSame(4, $summary->insideCity);
        $this->assertSame(4, $summary->added);
        $this->assertSame(0, $summary->alreadyExisting);
        $this->assertSame(1, $summary->skippedOutside);
        $this->assertSame(1, $summary->skippedNoName);

        $cafe = DB::table('places')->where('osm_id', 101)->first();
        $this->assertSame('kopi-tag-lengkap-n101', $cafe->slug);
        $this->assertSame('OSM', $cafe->source);
        $this->assertSame('ACTIVE', $cafe->status);
        $this->assertSame('Jl. Ir. H. Juanda No. 12, Lebak Siliwangi', $cafe->address);
        $this->assertSame('cafe', DB::table('categories')->find($cafe->category_id)->code);
        $this->assertSame('way', DB::table('places')->where('osm_id', 202)->value('osm_type')); // titik tengah dipakai
        $this->assertSame('kafe-way-tengah-w202', DB::table('places')->where('osm_id', 202)->value('slug'));
        $this->assertSame('nongkrong', DB::table('categories')->find(DB::table('places')->where('osm_id', 606)->value('category_id'))->code); // taman = tempat nongkrong
        $this->assertSame(0, DB::table('places')->where('osm_id', 404)->count());
        $this->assertSame(0, DB::table('places')->where('osm_id', 303)->count());
        $this->assertSame(1, DB::table('places')->where('name', "Warung Bu Siti's")->count());
    }

    public function test_facilities_and_hours_come_from_tags_otherwise_unknown(): void
    {
        $this->fakeOverpass($this->elements());
        app(OsmImportService::class)->run();

        $id = DB::table('places')->where('osm_id', 101)->value('id');
        $status = fn (string $code) => DB::table('place_facilities')->join('facilities', 'facilities.id', '=', 'facility_id')
            ->where('place_id', $id)->where('code', $code)->value('status');

        $this->assertSame(DB::table('facilities')->count(), DB::table('place_facilities')->where('place_id', $id)->count());
        $this->assertSame('AVAILABLE', $status('wifi'));
        $this->assertSame('UNAVAILABLE', $status('toilet'));
        $this->assertSame('UNKNOWN', $status('parkir'));
        $this->assertSame(7, DB::table('opening_hours')->where('place_id', $id)->count());
        $this->assertSame(0, DB::table('opening_hours')->where('place_id', DB::table('places')->where('osm_id', 505)->value('id'))->count());
    }

    public function test_second_run_is_idempotent_and_never_overwrites_edits(): void
    {
        $this->fakeOverpass($this->elements());
        app(OsmImportService::class)->run();

        $id = DB::table('places')->where('osm_id', 101)->value('id');
        DB::table('places')->where('id', $id)->update(['name' => 'Nama Diperbaiki Pemilik']);
        DB::table('opening_hours')->where('place_id', $id)->delete();

        $summary = app(OsmImportService::class)->run();

        $this->assertSame(0, $summary->added);
        $this->assertSame(4, $summary->alreadyExisting);
        $this->assertSame(0, $summary->facilityRows);
        $this->assertSame(0, $summary->hourRows);
        $this->assertSame(4, DB::table('places')->count());
        $this->assertSame('Nama Diperbaiki Pemilik', DB::table('places')->find($id)->name); // tidak ditimpa
        $this->assertSame(0, DB::table('opening_hours')->where('place_id', $id)->count()); // tidak ditambahkan ulang
        $this->assertSame(1, AuditLog::where('action', 'osm.imported')->count()); // hanya dicatat saat ada tempat baru
    }

    public function test_same_name_within_30m_and_merged_elements_are_skipped(): void
    {
        // Sudah ada: tempat komunitas "Kopi Sudah Ada", dan tempat yang pernah menggabung way/900.
        $this->place(['name' => 'Kopi Sudah Ada', 'lat' => -6.8800, 'lng' => 107.6000]);
        $merged = $this->place(['name' => 'Kopi Hasil Gabung', 'lat' => -6.8700, 'lng' => 107.6500]);
        DB::table('places')->where('id', $merged->id)->update(['osm_aliases' => json_encode(['way/900'])]);

        $this->fakeOverpass(['"amenity"="cafe"' => [
            // node + way kembar ±11 m: yang beralamat dipertahankan walaupun way.
            ['type' => 'node', 'id' => 700, 'lat' => -6.8900, 'lon' => 107.6100, 'tags' => ['name' => 'Kopi Kembar']],
            ['type' => 'way', 'id' => 701, 'center' => ['lat' => -6.8901, 'lon' => 107.6100], 'tags' => ['name' => 'kopi  kembar', 'addr:street' => 'Jl. Kembar']],
            // nama sama ±40 m: dianggap cabang lain, keduanya masuk.
            ['type' => 'node', 'id' => 702, 'lat' => -6.9000, 'lon' => 107.6200, 'tags' => ['name' => 'Kopi Cabang']],
            ['type' => 'node', 'id' => 703, 'lat' => -6.90036, 'lon' => 107.6200, 'tags' => ['name' => 'Kopi Cabang']],
            // ±11 m dari tempat yang sudah ada dengan nama sama.
            ['type' => 'node', 'id' => 704, 'lat' => -6.8801, 'lon' => 107.6000, 'tags' => ['name' => 'Kopi Sudah Ada']],
            // pernah digabung: tidak dimasukkan lagi walaupun barisnya sudah dihapus.
            ['type' => 'way', 'id' => 900, 'center' => ['lat' => -6.9500, 'lon' => 107.6800], 'tags' => ['name' => 'Kopi Lama Dihapus']],
        ]]);

        $summary = app(OsmImportService::class)->run();

        $this->assertSame([701, 702, 703], DB::table('places')->whereNotNull('osm_id')->orderBy('osm_id')->pluck('osm_id')->map(fn ($id) => (int) $id)->all());
        $this->assertSame(3, $summary->added);
        $this->assertSame(3, $summary->skippedDuplicate);
        $this->assertSame(0, $summary->alreadyExisting);
        $this->assertSame(6, $summary->insideCity);

        // Impor ulang: tidak ada yang bertambah; yang sudah masuk dihitung "sudah ada", sisanya tetap dilewati.
        $again = app(OsmImportService::class)->run();
        $this->assertSame(0, $again->added);
        $this->assertSame(3, $again->alreadyExisting);
        $this->assertSame(3, $again->skippedDuplicate);
    }

    public function test_failed_fetch_aborts_with_no_changes(): void
    {
        Http::fake(['*' => Http::sequence()->push(['elements' => $this->elements()['"amenity"="cafe"']])->push('Bad Gateway', 502)]);
        Http::preventStrayRequests();

        $this->artisan('places:import-osm', ['--endpoint' => 'https://overpass.test/api'])->assertFailed();

        $this->assertSame(0, DB::table('places')->count());
        $this->assertSame(0, AuditLog::count());
    }

    public function test_command_prints_summary_and_uses_custom_endpoint(): void
    {
        $this->fakeOverpass($this->elements());

        $this->artisan('places:import-osm', ['--endpoint' => 'https://mirror.test/api/interpreter'])->assertSuccessful()->expectsOutputToContain('Ditambahkan (baru)');

        Http::assertSent(fn ($r) => str_starts_with($r->url(), 'https://mirror.test/api/interpreter') && str_contains($r['data'], '[out:json]'));
        $this->assertSame(4, DB::table('places')->count());
    }

    public function test_hours_parser_handles_simple_patterns_and_refuses_to_guess(): void
    {
        $this->assertCount(7, OsmHoursParser::parse('24/7'));
        $this->assertSame([[1, '08:00', '22:00'], [2, '08:00', '22:00'], [3, '08:00', '22:00']], OsmHoursParser::parse('Mo-We 08:00-22:00'));
        $this->assertSame([[5, '18:00', '02:00']], OsmHoursParser::parse('Fr 18:00-02:00'));
        $this->assertSame([[1, '09:00', '12:00'], [1, '13:00', '17:00']], OsmHoursParser::parse('Mo 09:00-12:00,13:00-17:00'));
        $this->assertCount(7, OsmHoursParser::parse('08:00-17:00'));
        $this->assertSame([[1, '08:00', '17:00']], OsmHoursParser::parse('Mo 08:00-17:00; PH off'));
        // aturan akhir menggantikan aturan awal untuk hari yang sama
        $this->assertSame([[1, '10:00', '12:00']], OsmHoursParser::parse('Mo 08:00-17:00; Mo 10:00-12:00'));
        // tidak dikenali → null (tidak menebak)
        $this->assertNull(OsmHoursParser::parse('sunrise-sunset'));
        $this->assertNull(OsmHoursParser::parse('Mo-Fr 08:00-17:00; Sa off'));
        $this->assertNull(OsmHoursParser::parse('Mo 25:00-26:00'));
    }
}
