<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\Fixtures;
use Tests\TestCase;

/** Pop-up preferensi (filter kebutuhan + pratinjau jumlah) dan halaman Bantuan & FAQ untuk pengguna baru/tamu. */
class PreferenceAndHelpTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    private function facility(int $placeId, string $code, string $status = 'AVAILABLE'): void
    {
        $facilityId = DB::table('facilities')->where('code', $code)->value('id');
        DB::table('place_facilities')->updateOrInsert(['place_id' => $placeId, 'facility_id' => $facilityId], ['status' => $status]);
    }

    public function test_needs_filter_uses_available_facilities_and_wifi_from_reviews(): void
    {
        $this->facilities();
        $wifiFacility = $this->place(['name' => 'Kopi Wifi Fasilitas']);
        $wifiReview = $this->place(['name' => 'Kopi Wifi Review']);
        $parking = $this->place(['name' => 'Bakso Parkir Mobil']);
        $this->place(['name' => 'Warung Tanpa Apa']);
        $this->facility($wifiFacility->id, 'wifi');
        DB::table('places')->where('id', $wifiReview->id)->update(['wifi_speed' => 'FAST', 'wifi_votes' => 1]);
        $this->facility($parking->id, 'parkir_mobil');
        $this->facility($parking->id, 'wifi', 'UNKNOWN');

        $this->get('/cari?needs[]=wifi')->assertOk()->assertSee('Kopi Wifi Fasilitas')->assertSee('Kopi Wifi Review')
            ->assertDontSee('Bakso Parkir Mobil')->assertDontSee('Warung Tanpa Apa')->assertSee('2 tempat ditemukan')->assertSee('Ada Wi-Fi');
        $this->get('/cari?needs[]=parkir')->assertOk()->assertSee('Bakso Parkir Mobil')->assertSee('1 tempat ditemukan');
        $this->get('/cari?needs[]=wifi&needs[]=parkir')->assertOk()->assertSee('0 tempat ditemukan');
        $this->get('/cari?needs[]=stopkontak')->assertRedirect();
    }

    public function test_search_form_has_no_need_chips_and_result_cards_summarise_amenities(): void
    {
        $this->facilities();
        $cafe = $this->place(['name' => 'Kopi Lengkap']);
        $this->facility($cafe->id, 'wifi');
        $this->facility($cafe->id, 'parkir', 'UNAVAILABLE');
        DB::table('places')->where('id', $cafe->id)->update(['socket_available' => true, 'socket_votes' => 2]);

        $page = $this->get('/cari?q=Kopi')->assertOk()->assertSee('Kopi Lengkap');
        $page->assertDontSee('name="needs[]"', false);
        $page->assertSee('Wi-Fi tersedia')->assertSee('Stopkontak tersedia')->assertSee('Tidak ada parkir');

        $cafe->refresh()->load('quickFacilities');
        $this->assertSame(['wifi' => true, 'colokan' => true, 'parkir' => false], $cafe->amenities());
        $this->assertSame(['wifi' => null, 'colokan' => null, 'parkir' => null], $this->place(['name' => 'Kopi Kosong'])->amenities());

        // Kebutuhan dari pop-up preferensi tetap terbawa saat pencarian diperbarui lewat formulir.
        $this->get('/cari?needs[]=wifi')->assertOk()->assertSee('<input type="hidden" name="needs[]" value="wifi">', false);
    }

    public function test_colokan_filter_and_popup_marks_needs_without_data(): void
    {
        $this->facilities();
        $withSocket = $this->place(['name' => 'Kopi Banyak Stopkontak']);
        $this->place(['name' => 'Kopi Tanpa Data']);

        $this->get('/')->assertOk()->assertSee('Ada stopkontak')->assertSee('belum ada data');

        $this->facility($withSocket->id, 'colokan');
        $this->get('/cari?needs[]=colokan')->assertOk()->assertSee('Kopi Banyak Stopkontak')->assertDontSee('Kopi Tanpa Data')->assertSee('1 tempat ditemukan');
        $this->getJson(route('search.preview', ['needs' => ['colokan']]))->assertOk()->assertJsonPath('total', 1);
        $this->get('/')->assertOk()->assertSee("toggleNeed('colokan')", false);
    }

    public function test_colokan_migration_gives_every_place_one_unknown_row(): void
    {
        $this->facilities();
        $place = $this->place();
        DB::table('place_facilities')->where('place_id', $place->id)->delete();

        (require database_path('migrations/2026_11_24_000002_add_colokan_facility.php'))->up();
        (require database_path('migrations/2026_11_24_000002_add_colokan_facility.php'))->up();

        $colokan = DB::table('facilities')->where('code', 'colokan')->value('id');
        $this->assertSame(1, DB::table('place_facilities')->where('place_id', $place->id)->where('facility_id', $colokan)->where('status', 'UNKNOWN')->count());
    }

    public function test_preview_returns_the_same_total_and_order_as_the_results_page(): void
    {
        $this->facilities();
        $top = $this->place(['name' => 'Kopi Juara']);
        $second = $this->place(['name' => 'Kopi Kedua']);
        $this->place(['name' => 'Wisata Lain', 'category' => 'wisata']);
        DB::table('places')->where('id', $top->id)->update(['review_count' => 3, 'rating_sum' => 15]);
        DB::table('places')->where('id', $second->id)->update(['review_count' => 2, 'rating_sum' => 8]);

        $this->getJson(route('search.preview', ['category' => 'cafe']))->assertOk()
            ->assertJsonPath('total', 2)
            ->assertJsonPath('places.0.name', 'Kopi Juara')
            ->assertJsonPath('places.0.rating', 5)
            ->assertJsonPath('places.1.name', 'Kopi Kedua')
            ->assertJsonPath('url', route('search', ['category' => 'cafe']));
        $this->getJson(route('search.preview', ['needs' => ['wifi']]))->assertOk()->assertJsonPath('total', 0)->assertJsonCount(0, 'places');
        $this->getJson(route('search.preview', ['category' => 'tidak-ada']))->assertUnprocessable();
    }

    public function test_home_auto_opens_popup_and_search_offers_it_on_demand(): void
    {
        $this->facilities();
        $this->place();

        $this->get('/')->assertOk()->assertSee('Cari tempat yang cocok buatmu')->assertSee('autoOpen: true', false)->assertSee('data-pref-auto', false)->assertSee('Pilih Berdasarkan Kategori')->assertDontSee('1. Kategori tempat')->assertSee('Bantu pilihkan tempat')->assertSee('cari\/pratinjau', false);
        $this->get('/cari?category=cafe')->assertOk()->assertSee('autoOpen: false', false)->assertDontSee('data-pref-auto', false)->assertSee('Atur preferensi');
    }

    public function test_help_page_is_public_and_linked_for_guests_and_members(): void
    {
        $this->facilities();
        $this->get(route('help'))->assertOk()->assertSee('Bantuan &amp; FAQ', false)->assertSee('Panduan singkat')->assertSee('Satu review per tempat')
            ->assertSee(config('ulinkabandung.contribution.points.submission_approved').' poin')->assertSee('Daftar akun gratis');
        $this->get('/')->assertSee('href="'.route('help').'"', false);
    }

    public function test_stopkontak_migration_renames_facility_and_demo_sentences_only(): void
    {
        $place = $this->place(['name' => 'Kopi Ganti Istilah']);
        $demo = $this->review(User::factory()->create(), $place, 5);
        $visitor = $this->review(User::factory()->create(), $place, 4);
        DB::table('reviews')->where('id', $demo->id)->update(['body' => 'Enak. Colokan tersedia di banyak meja.']);
        DB::table('reviews')->where('id', $visitor->id)->update(['body' => 'Colokan saya ketinggalan di sini.']);

        (require database_path('migrations/2026_12_17_000001_rename_colokan_to_stopkontak.php'))->up();

        $this->assertSame('Stopkontak', DB::table('facilities')->where('code', 'colokan')->value('name'));
        $this->assertSame('Enak. Stopkontak tersedia di banyak meja.', DB::table('reviews')->where('id', $demo->id)->value('body'));
        $this->assertSame('Colokan saya ketinggalan di sini.', DB::table('reviews')->where('id', $visitor->id)->value('body'));
    }
}
