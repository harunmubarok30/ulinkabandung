<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\Fixtures;
use Tests\TestCase;

/** FC-3D · favorit pribadi. */
class FavoriteTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    public function test_toggle_adds_then_removes(): void
    {
        $user = User::factory()->create();
        $place = $this->place(['name' => 'Kopi Favorit']);

        $this->actingAs($user)->postJson("/tempat/{$place->slug}/favorit")->assertOk()->assertJson(['favorited' => true]);
        $this->assertSame(1, DB::table('favorites')->count());

        $this->get('/favorit')->assertOk()->assertSee('Kopi Favorit');

        $this->actingAs($user)->postJson("/tempat/{$place->slug}/favorit")->assertOk()->assertJson(['favorited' => false]);
        $this->assertSame(0, DB::table('favorites')->count());
    }

    public function test_guest_must_login_and_draft_places_cannot_be_favorited(): void
    {
        $place = $this->place();
        $draft = $this->place(['status' => 'DRAFT']);

        $this->post("/tempat/{$place->slug}/favorit")->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->postJson("/tempat/{$draft->slug}/favorit")->assertNotFound();
    }

    public function test_favorites_are_private_per_user(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        $place = $this->place(['name' => 'Rahasia A']);
        DB::table('favorites')->insert(['user_id' => $a->id, 'place_id' => $place->id]);

        $this->actingAs($b)->get('/favorit')->assertOk()->assertDontSee('Rahasia A');
    }
}
