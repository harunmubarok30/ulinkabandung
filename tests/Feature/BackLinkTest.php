<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Support\Fixtures;
use Tests\TestCase;

/** Tombol "Kembali" di setiap halaman: kembali ke menu sebelumnya, melewati formulir, dan tidak bolak-balik. */
class BackLinkTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    private function backHref(TestResponse $response): ?string
    {
        $response->assertOk();

        return preg_match('/<a href="([^"]+)" data-back-link/', $response->getContent(), $m) === 1 ? html_entity_decode($m[1]) : null;
    }

    public function test_home_has_no_back_link_and_popup_header_is_short(): void
    {
        $response = $this->get('/');

        $this->assertNull($this->backHref($response));
        $response->assertSee('Cari tempat yang cocok buatmu')->assertDontSee('Kurasi cepat')->assertDontSee('Tiga ketukan cepat');
    }

    public function test_place_detail_goes_back_to_previous_results_with_filters(): void
    {
        $place = $this->place();
        $results = url('/cari?category=cafe&suitability=NUGAS');

        $this->assertSame($results, $this->backHref($this->get(route('places.show', $place), ['Referer' => $results])));
    }

    public function test_direct_visit_or_external_referer_uses_parent_page(): void
    {
        $place = $this->place();

        $this->assertSame(route('home'), $this->backHref($this->get(route('help'))));
        $this->assertSame(route('search'), $this->backHref($this->get(route('places.show', $place), ['Referer' => 'https://contoh.example/halaman'])));
    }

    public function test_returning_to_a_page_does_not_bounce_back_and_forth(): void
    {
        $place = $this->place();
        $results = url('/cari?category=cafe');
        $placeUrl = route('places.show', $place);

        $this->get($placeUrl, ['Referer' => $results]);
        $this->assertSame($placeUrl, $this->backHref($this->get(route('posts.index'), ['Referer' => $placeUrl])));

        // Kembali ke detail tempat dari Postingan Komunitas: tombol Kembali di detail tetap ke hasil pencarian, bukan ke Postingan lagi.
        $this->assertSame($results, $this->backHref($this->get($placeUrl, ['Referer' => route('posts.index')])));
    }

    public function test_form_pages_are_skipped_after_the_action(): void
    {
        $place = $this->place();
        $placeUrl = route('places.show', $place);

        $this->get(route('login'), ['Referer' => $placeUrl]);
        $this->actingAs(User::factory()->create());

        // Sesudah masuk, Kembali menuju halaman sebelum formulir Masuk, bukan ke formulir itu.
        $this->assertSame($placeUrl, $this->backHref($this->get(route('favorites.index'), ['Referer' => route('login')])));
    }

    public function test_admin_menu_goes_back_to_panel_and_keeps_target_after_an_action(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->assertSame(route('admin.dashboard'), $this->backHref($this->get(route('moderation.index'))));
        $this->assertSame(route('admin.dashboard'), $this->backHref($this->get(route('posts.moderation.index'), ['Referer' => route('admin.dashboard')])));

        // Setelah memutus laporan, halaman yang sama dimuat ulang: tujuan Kembali tidak berubah.
        $this->assertSame(route('admin.dashboard'), $this->backHref($this->get(route('posts.moderation.index'), ['Referer' => route('posts.moderation.index')])));
        $this->assertSame(route('admin.categories.index'), $this->backHref($this->get(route('admin.categories.create'), ['Referer' => 'https://contoh.example'])));
    }

    public function test_owner_on_review_reports_goes_back_to_owner_dashboard(): void
    {
        $this->actingAs(User::factory()->owner()->create());

        $this->assertSame(route('owner.dashboard'), $this->backHref($this->get(route('moderation.index'))));
    }

    public function test_explore_map_has_compact_back_button(): void
    {
        $this->get(route('explore'))->assertOk()->assertSee('data-back-link', false)->assertSee('aria-label="Kembali ke halaman sebelumnya"', false);
    }
}
