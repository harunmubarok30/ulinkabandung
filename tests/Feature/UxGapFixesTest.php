<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\Fixtures;
use Tests\TestCase;

/**
 * Perbaikan celah UX: pencarian kawasan, pemberitahuan keputusan usulan, navigasi bawah 5 menu,
 * nomor halaman gaya Stitch, serta halaman Kebijakan Privasi dan Syarat Penggunaan.
 */
class UxGapFixesTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    private function decidedSubmission(User $user, string $status, $reviewedAt): void
    {
        DB::table('place_submissions')->insert([
            'submitted_by' => $user->id, 'name' => 'Usulan '.Str::random(4), 'category_id' => $this->category('cafe'), 'district_id' => $this->district(),
            'location' => DB::raw("ST_GeogFromText('POINT(107.61 -6.89)')"), 'status' => $status, 'submission_key' => (string) Str::uuid(),
            'reviewed_by' => User::factory()->admin()->create()->id, 'reviewed_at' => $reviewedAt,
            'review_note' => $status === 'REJECTED' ? 'Tidak sesuai.' : null, 'place_id' => $status === 'APPROVED' ? $this->place()->id : null,
        ]);
    }

    public function test_search_finds_places_by_district_and_address_with_name_matches_first(): void
    {
        $this->facilities();
        $this->place(['name' => 'Warung Biasa', 'address' => 'Jl. Dago Atas No. 5']);
        $this->place(['name' => 'Kopi Dago']);
        $this->place(['name' => 'Bakso Sebelah']); // kecamatan fixture = Coblong

        $html = $this->get('/cari?q=dago')->assertOk()->assertSee('2 tempat ditemukan')->getContent();
        $this->assertLessThan(strpos($html, 'Warung Biasa'), strpos($html, 'Kopi Dago'));
        $this->get('/cari?q=coblong')->assertOk()->assertSee('3 tempat ditemukan')->assertSee('Bakso Sebelah');
        $this->get('/cari?q=50%25')->assertOk()->assertSee('0 tempat ditemukan'); // wildcard tetap harfiah
    }

    public function test_decided_submissions_are_announced_until_the_user_opens_their_submissions(): void
    {
        $this->facilities();
        $user = User::factory()->create(['submissions_seen_at' => now()->subDay()]);
        $this->decidedSubmission($user, 'APPROVED', now()->subDays(3)); // sudah dilihat sebelumnya
        $this->decidedSubmission($user, 'APPROVED', now()->subHour());
        $this->decidedSubmission($user, 'REJECTED', now()->subMinutes(5));

        $this->assertSame(2, $user->fresh()->unseenSubmissionDecisions());
        $this->actingAs($user)->get('/')->assertOk()->assertSee('2 keputusan usulan baru');
        $this->get('/akun')->assertOk()->assertSee('2 usulan tempat Anda sudah diputuskan Admin');

        $page = $this->get(route('submissions.index'))->assertOk()->getContent();
        $this->assertSame(2, substr_count($page, '>Baru</span>'));

        $this->assertSame(0, $user->fresh()->unseenSubmissionDecisions());
        $this->get('/')->assertOk()->assertDontSee('keputusan usulan baru');
    }

    public function test_bottom_navigation_has_five_items_and_nearby_is_still_reachable(): void
    {
        $html = $this->get('/')->assertOk()->getContent();
        $nav = substr($html, strpos($html, 'aria-label="Navigasi utama"'));
        $nav = substr($nav, 0, strpos($nav, '</nav>'));

        $this->assertSame(5, substr_count($nav, '<li>'));
        $this->assertStringContainsString('grid-cols-5', $nav);
        $this->assertStringNotContainsString(route('nearby'), $nav);
    }

    public function test_pagination_uses_the_stitch_style_with_large_tap_targets(): void
    {
        $this->facilities();
        foreach (range(1, 22) as $i) {
            $this->place(['name' => "Kopi Halaman {$i}"]);
        }

        $this->get('/cari?category=cafe')->assertOk()
            ->assertSee('aria-label="Navigasi halaman"', false)
            ->assertSee('Menampilkan')->assertSee('Halaman berikutnya')
            ->assertSee('min-h-10 min-w-10', false);
        $this->get('/cari?category=cafe&page=2')->assertOk()->assertSee('aria-current="page" class="inline-flex min-h-10', false);
    }

    public function test_privacy_and_terms_pages_are_public_and_linked(): void
    {
        $this->get(route('privacy'))->assertOk()->assertSee('Kebijakan Privasi')->assertSee('tidak disimpan di server')->assertSee('90 hari');
        $this->get(route('terms'))->assertOk()->assertSee('Syarat Penggunaan')->assertSee('Satu review per tempat');
        $this->get('/')->assertOk()->assertSee('href="'.route('privacy').'"', false)->assertSee('href="'.route('terms').'"', false);
        $this->get(route('register'))->assertOk()->assertSee('Dengan mendaftar, Anda menyetujui');
    }
}
