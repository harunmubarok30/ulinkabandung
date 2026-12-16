<?php

namespace Tests\Feature;

use Database\Seeders\PresentasiDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Fixtures;
use Tests\TestCase;

/** Data dummy presentasi: mengisi data kosong lewat aturan aplikasi, lalu bisa dikembalikan persis seperti semula. */
class PresentasiDemoSeederTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    private function snapshot(): array
    {
        return [
            'reviews' => DB::table('reviews')->count(),
            'facilities' => DB::table('place_facilities')->orderBy('place_id')->orderBy('facility_id')->pluck('status')->implode(','),
            'hours' => DB::table('opening_hours')->count(),
            'suitabilities' => DB::table('place_suitabilities')->count(),
            'users' => DB::table('users')->count(),
            'places' => DB::table('places')->orderBy('id')->get(['review_count', 'rating_sum', 'wifi_speed', 'socket_available', 'price_from'])->toJson(),
        ];
    }

    public function test_seeder_fills_empty_data_consistently_and_removal_restores_everything(): void
    {
        Storage::fake(config('ulinkabandung.evidence_disk'));
        $this->facilities();
        foreach (['cafe' => 6, 'kuliner' => 4, 'wisata' => 3, 'nongkrong' => 4] as $code => $n) {
            foreach (range(1, $n) as $i) {
                $place = $this->place(['name' => ucfirst($code)." Demo {$i}", 'category' => $code]);
                DB::statement("INSERT INTO place_facilities (place_id, facility_id, status) SELECT ?, id, 'UNKNOWN' FROM facilities", [$place->id]);
            }
        }
        $progo = $this->place(['name' => 'Kopi Progo', 'slug' => 'kopi-progo-n4320715786']);
        $before = $this->snapshot();

        $this->seed(PresentasiDemoSeeder::class);

        $this->assertSame(0, DB::table('reviews')->where('place_id', $progo->id)->count()); // tempat demo langsung tidak disentuh
        $this->assertGreaterThanOrEqual(3 * 17, DB::table('reviews')->count());
        $this->assertTrue(DB::table('place_suitabilities')->where('vote_count', '>=', 3)->exists());
        $this->assertTrue(DB::table('places')->whereNotNull('wifi_speed')->exists());
        $this->assertTrue(DB::table('places')->where('socket_available', true)->exists());
        $this->assertTrue(DB::table('places')->whereNotNull('price_from')->exists());
        $this->assertSame(0, DB::table('places')->where('status', 'ACTIVE')->where('slug', '<>', 'kopi-progo-n4320715786')
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('opening_hours')->whereColumn('opening_hours.place_id', 'places.id'))->count());
        $this->assertSame(1, DB::table('moderation_cases')->where('status', 'OPEN')->count());
        // Ringkasan tempat = review PUBLISHED (aturan yang sama dengan review asli).
        $this->assertSame(0, DB::table('places as p')->whereRaw('p.review_count <> (SELECT count(*) FROM reviews r WHERE r.place_id = p.id AND r.status = ?)', ['PUBLISHED'])->count());

        // Filter yang tadinya kosong kini punya hasil.
        $this->get('/cari?category=cafe&suitability=NUGAS')->assertOk()->assertDontSee('0 tempat ditemukan');
        $this->get('/cari?needs[]=colokan')->assertOk()->assertDontSee('0 tempat ditemukan');

        $this->seed(PresentasiDemoSeeder::class); // dijalankan ulang tidak berlipat
        $this->assertSame(1, DB::table('moderation_cases')->where('status', 'OPEN')->count());

        $this->artisan('presentasi:hapus-demo')->assertSuccessful();
        $this->assertSame($before, $this->snapshot());
    }
}
