<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Fixtures;
use Tests\TestCase;

/** Halaman Jelajah peta, filter peran di Manajemen pengguna, dan tata letak hasil pencarian/kosong gaya Stitch. */
class ExploreAndAdminUsersTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    public function test_explore_page_is_public_and_has_map_search_and_sheet(): void
    {
        $this->get(route('explore'))->assertOk()->assertSee('id="home-map"', false)->assertSee('data-sheet="1"', false)->assertSee('Petunjuk arah')->assertSee('Cari tempat atau kawasan')->assertSee('href="'.route('nearby').'"', false);
    }

    public function test_bottom_navigation_links_to_explore(): void
    {
        $this->get('/')->assertOk()->assertSee('href="'.route('explore').'"', false);
    }

    public function test_admin_users_page_shows_stats_role_filter_and_contribution(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Admin Satu']);
        User::factory()->create(['name' => 'Warga Biasa']);
        User::factory()->owner()->create(['name' => 'Pemilik Toko']);

        $this->actingAs($admin)->get(route('admin.users.index'))->assertOk()
            ->assertSee('Manajemen pengguna &amp; peran', false)->assertSee('Total pengguna')->assertSee('Standar tingkat warga')->assertSee('Warga Biasa')->assertSee('Pemilik Toko');

        $this->get(route('admin.users.index', ['role' => 'OWNER']))->assertOk()->assertSee('Pemilik Toko')->assertDontSee('Warga Biasa');
        $this->get(route('admin.users.index', ['role' => 'BUKAN-PERAN']))->assertOk()->assertSee('Warga Biasa');
    }

    public function test_search_page_shows_category_tiles_and_stitch_empty_state(): void
    {
        $this->facilities();
        $this->place(['name' => 'Kopi Hasil']);

        $this->get('/cari?category=cafe')->assertOk()->assertSee('Filter terpasang')->assertSee('Lihat Detail')->assertSee('Sebaran titik terbanyak')->assertSee('Reset semua');
        $this->get('/cari?q=tidakadanama&category=cafe')->assertOk()->assertSee('Tidak ada tempat yang cocok')->assertSee('Reset semua filter')->assertSee('Usulkan tempat ini');
    }
}
