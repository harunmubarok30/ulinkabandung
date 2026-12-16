<?php

namespace Tests\Feature;

use App\Models\Place;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Fixtures;
use Tests\TestCase;

/** Penggabungan tempat ganda: data kembaran pindah ke tempat yang dipertahankan, lalu kembarannya dihapus. */
class PlaceMergeTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    private Place $keep;

    private Place $dup;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->facilities();
        $this->keep = $this->osmPlace('node', 1, null);
        $this->dup = $this->osmPlace('way', 2, 'Jalan Braga No. 11');
    }

    private function osmPlace(string $type, int $id, ?string $address): Place
    {
        $placeId = DB::selectOne(
            "INSERT INTO places (slug, name, category_id, district_id, address, location, source, osm_type, osm_id, status)
             VALUES (?, 'Kopi Kembar', ?, ?, ?, ST_GeogFromText('POINT(107.6107 -6.8915)'), 'OSM', ?, ?, 'ACTIVE') RETURNING id",
            ["kopi-kembar-$type$id", $this->category(), $this->district(), $address, $type, $id],
        )->id;
        DB::statement("INSERT INTO place_facilities (place_id, facility_id, status) SELECT ?, id, 'UNKNOWN' FROM facilities", [$placeId]);

        return Place::findOrFail($placeId);
    }

    public function test_merge_moves_everything_attached_to_the_duplicate_and_deletes_it(): void
    {
        $reviewer = User::factory()->create();
        $fan = User::factory()->create();
        $both = User::factory()->create();
        $owner = User::factory()->owner()->create();
        $review = $this->review($reviewer, $this->dup, 4, ['body' => 'Kopinya enak.']);
        DB::table('review_suitabilities')->insert(['review_id' => $review->id, 'tag' => 'NUGAS']);
        DB::table('favorites')->insert([['user_id' => $fan->id, 'place_id' => $this->dup->id], ['user_id' => $both->id, 'place_id' => $this->dup->id], ['user_id' => $both->id, 'place_id' => $this->keep->id]]);
        DB::table('place_ownerships')->insert(['place_id' => $this->dup->id, 'user_id' => $owner->id, 'status' => 'VERIFIED', 'evidence_path' => 'evidence/a.pdf', 'reviewed_by' => User::factory()->admin()->create()->id, 'reviewed_at' => now()]);
        DB::table('opening_hours')->insert(['place_id' => $this->dup->id, 'weekday' => 1, 'opens_at' => '08:00', 'closes_at' => '22:00']);
        DB::table('place_prices')->insert(['place_id' => $this->dup->id, 'min_price' => 15000, 'max_price' => 40000]);
        DB::table('place_facilities')->where('place_id', $this->dup->id)->where('facility_id', DB::table('facilities')->where('code', 'wifi')->value('id'))->update(['status' => 'AVAILABLE']);

        $this->artisan('places:merge', ['keep' => $this->keep->id, 'duplicates' => [$this->dup->id]])
            ->expectsOutputToContain("#{$this->dup->id} Kopi Kembar digabung ke #{$this->keep->id} Kopi Kembar. Dipindahkan: reviews 1, favorites 1, ownerships 1, opening_hours 1, facilities 1, price 1; 1 baris sudah ada di tujuan.")
            ->expectsOutputToContain('1 review, alias OSM ["way\/2"]')
            ->assertSuccessful();

        $this->assertNull(Place::find($this->dup->id));
        $keep = $this->keep->fresh();
        $this->assertSame(['way/2'], $keep->osm_aliases);
        $this->assertSame('Jalan Braga No. 11', $keep->address); // alamat kosong diisi dari kembaran
        $this->assertSame(1, (int) $keep->review_count);
        $this->assertSame(4, (int) $keep->rating_sum);
        $this->assertSame($keep->id, (int) DB::table('reviews')->where('id', $review->id)->value('place_id'));
        $this->assertSame(1, (int) DB::table('place_suitabilities')->where('place_id', $keep->id)->where('tag', 'NUGAS')->value('vote_count'));
        $this->assertSame(2, DB::table('favorites')->where('place_id', $keep->id)->count());
        $this->assertSame('VERIFIED', DB::table('place_ownerships')->where('place_id', $keep->id)->where('user_id', $owner->id)->value('status'));
        $this->assertSame(1, DB::table('opening_hours')->where('place_id', $keep->id)->count());
        $this->assertSame(15000, (int) DB::table('place_prices')->where('place_id', $keep->id)->value('min_price'));
        $this->assertSame('AVAILABLE', DB::table('place_facilities')->join('facilities', 'facilities.id', '=', 'facility_id')->where('place_id', $keep->id)->where('code', 'wifi')->value('status'));
        $this->assertSame(DB::table('facilities')->count(), DB::table('place_facilities')->where('place_id', $keep->id)->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'place.merged', 'subject_id' => $keep->id]);
        $this->get("/tempat/{$keep->slug}")->assertOk()->assertSee('Kopinya enak.');
    }

    public function test_keep_place_data_is_never_overwritten(): void
    {
        DB::table('opening_hours')->insert([
            ['place_id' => $this->keep->id, 'weekday' => 2, 'opens_at' => '10:00', 'closes_at' => '20:00'],
            ['place_id' => $this->dup->id, 'weekday' => 1, 'opens_at' => '08:00', 'closes_at' => '22:00'],
        ]);
        $wifi = DB::table('facilities')->where('code', 'wifi')->value('id');
        DB::table('place_facilities')->where('place_id', $this->keep->id)->where('facility_id', $wifi)->update(['status' => 'UNAVAILABLE']);
        DB::table('place_facilities')->where('place_id', $this->dup->id)->where('facility_id', $wifi)->update(['status' => 'AVAILABLE']);

        $this->artisan('places:merge', ['keep' => $this->keep->id, 'duplicates' => [$this->dup->id]])->assertSuccessful();

        $this->assertSame([2], DB::table('opening_hours')->where('place_id', $this->keep->id)->pluck('weekday')->all());
        $this->assertSame('UNAVAILABLE', DB::table('place_facilities')->where('place_id', $this->keep->id)->where('facility_id', $wifi)->value('status'));
    }

    public function test_merge_is_refused_when_one_user_reviewed_both_places(): void
    {
        $user = User::factory()->create();
        $this->review($user, $this->keep, 5);
        $this->review($user, $this->dup, 2);

        $this->artisan('places:merge', ['keep' => $this->keep->id, 'duplicates' => [$this->dup->id]])
            ->expectsOutputToContain('1 pengguna sudah mereview kedua tempat')
            ->assertFailed();

        $this->assertNotNull(Place::find($this->dup->id));
        $this->assertSame(2, DB::table('reviews')->count());
        $this->assertSame([], $this->keep->fresh()->osm_aliases);
    }

    public function test_unknown_ids_and_self_merge_are_reported(): void
    {
        $this->artisan('places:merge', ['keep' => 999999, 'duplicates' => [$this->dup->id]])->expectsOutputToContain('Tempat #999999 tidak ditemukan.')->assertFailed();
        $this->artisan('places:merge', ['keep' => $this->keep->id, 'duplicates' => [999999]])->expectsOutputToContain('Lewati #999999: tempat tidak ditemukan.')->assertFailed();
        $this->artisan('places:merge', ['keep' => $this->keep->id, 'duplicates' => [$this->keep->id]])->expectsOutputToContain('tidak dapat digabung dengan dirinya sendiri')->assertFailed();
        $this->assertSame(2, Place::count());
    }
}
