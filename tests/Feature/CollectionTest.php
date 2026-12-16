<?php

namespace Tests\Feature;

use App\Models\Collection;
use App\Models\User;
use App\Services\AccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\Fixtures;
use Tests\TestCase;

/** Koleksi pribadi: hanya pemilik yang bisa melihat/mengubah, nama unik per pengguna, batas jumlah, dan isi koleksi. */
class CollectionTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->facilities();
        $this->user = User::factory()->create();
    }

    private function make(string $name = 'Kopi Nugas', ?User $as = null): Collection
    {
        return Collection::create(['user_id' => ($as ?? $this->user)->id, 'name' => $name]);
    }

    public function test_saved_page_has_both_tabs_with_counts_and_empty_states(): void
    {
        $this->actingAs($this->user)->get(route('favorites.index'))->assertOk()->assertSee('Tersimpan &amp; koleksi', false)->assertSee('Semua tempat')->assertSee('Koleksi saya')->assertSee('Belum ada tempat tersimpan')->assertSee('Mulai jelajahi tempat');
        $this->actingAs($this->user)->get(route('favorites.index', ['tab' => 'koleksi']))->assertOk()->assertSee('Belum ada koleksi');
        $this->make('Akhir Pekan');
        $this->get(route('favorites.index', ['tab' => 'koleksi']))->assertOk()->assertSee('Akhir Pekan')->assertSee('0 tempat');
    }

    public function test_create_rename_and_delete_collection_with_unique_trimmed_names(): void
    {
        $this->actingAs($this->user)->post(route('collections.store'), ['name' => '  Kopi   Nugas  '])->assertRedirect();
        $c = Collection::firstOrFail();
        $this->assertSame('Kopi Nugas', $c->name);

        $this->post(route('collections.store'), ['name' => 'kopi nugas'])->assertSessionHasErrors('name');
        $this->post(route('collections.store'), ['name' => '   '])->assertSessionHasErrors('name');
        $this->assertSame(1, Collection::count());

        $this->put(route('collections.update', $c), ['name' => 'Wisata Akhir Pekan'])->assertSessionHasNoErrors();
        $this->assertSame('Wisata Akhir Pekan', $c->fresh()->name);

        $this->delete(route('collections.destroy', $c))->assertRedirect(route('favorites.index', ['tab' => 'koleksi']));
        $this->assertSame(0, Collection::count());
    }

    public function test_other_users_cannot_see_or_change_a_collection(): void
    {
        $c = $this->make();
        $stranger = User::factory()->create();
        $place = $this->place();

        $this->actingAs($stranger)->get(route('collections.show', $c))->assertNotFound();
        $this->put(route('collections.update', $c), ['name' => 'Dibajak'])->assertNotFound();
        $this->delete(route('collections.destroy', $c))->assertNotFound();
        $this->post(route('collections.places.add', [$c, $place]))->assertNotFound();
        $this->assertSame('Kopi Nugas', $c->fresh()->name);
        $this->assertSame(0, DB::table('collection_places')->count());

        auth()->logout();
        $this->get(route('collections.show', $c))->assertRedirect(route('login'));
    }

    public function test_add_and_remove_places_is_idempotent_and_shown_on_the_collection_page(): void
    {
        $c = $this->make();
        $place = $this->place(['name' => 'Kopi Koleksi']);
        DB::table('favorites')->insert(['user_id' => $this->user->id, 'place_id' => $place->id]);

        $this->actingAs($this->user)->get(route('favorites.index'))->assertOk()->assertSee('Simpan ke koleksi')->assertSee('Kopi Nugas');
        $this->post(route('collections.places.add', [$c, $place]))->assertSessionHas('status');
        $this->post(route('collections.places.add', [$c, $place]))->assertSessionHas('status', 'Kopi Koleksi sudah ada di koleksi ini.');
        $this->assertSame(1, DB::table('collection_places')->count());

        $this->get(route('collections.show', $c))->assertOk()->assertSee('Kopi Koleksi')->assertSee('Keluarkan dari koleksi');
        $this->get(route('favorites.index', ['tab' => 'koleksi']))->assertSee('1 tempat');

        $this->delete(route('collections.places.remove', [$c, $place]))->assertRedirect();
        $this->assertSame(0, DB::table('collection_places')->count());
        $this->assertTrue(DB::table('places')->where('id', $place->id)->exists());
    }

    public function test_collection_limit_is_enforced(): void
    {
        config(['ulinkabandung.max_collections' => 2]);
        $this->make('A');
        $this->make('B');

        $this->actingAs($this->user)->post(route('collections.store'), ['name' => 'C'])->assertSessionHas('error');

        $this->assertSame(2, Collection::count());
    }

    public function test_deleting_a_place_or_the_account_removes_collection_rows_without_touching_other_users(): void
    {
        $c = $this->make();
        $other = $this->make('Milik Lain', User::factory()->create());
        $place = $this->place();
        DB::table('collection_places')->insert([['collection_id' => $c->id, 'place_id' => $place->id], ['collection_id' => $other->id, 'place_id' => $place->id]]);

        DB::table('places')->where('id', $place->id)->delete();
        $this->assertSame(0, DB::table('collection_places')->count());
        $this->assertSame(2, Collection::count());

        app(AccountService::class)->anonymize($this->user);
        $this->assertSame(['Milik Lain'], Collection::pluck('name')->all());
    }
}
