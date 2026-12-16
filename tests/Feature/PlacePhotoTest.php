<?php

namespace Tests\Feature;

use App\Jobs\PurgeUserFilesJob;
use App\Models\Place;
use App\Models\User;
use App\Services\PlaceAdminService;
use App\Services\PlaceMergeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Fixtures;
use Tests\TestCase;

/** Foto resmi tempat (sampul + galeri): hak akses, batas jumlah, urutan sampul, tampilan, penggabungan, dan pembersihan berkas. */
class PlacePhotoTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    private Place $place;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(config('ulinkabandung.photo_disk'));
        $this->facilities();
        $this->place = $this->place(['name' => 'Kopi Berfoto']);
        $this->owner = User::factory()->create(['role' => 'OWNER']);
        DB::table('place_ownerships')->insert(['place_id' => $this->place->id, 'user_id' => $this->owner->id, 'status' => 'VERIFIED', 'evidence_path' => 'e.pdf', 'reviewed_by' => $this->owner->id, 'reviewed_at' => now()]);
    }

    private function upload(User $as, int $count = 1, ?Place $place = null)
    {
        $place ??= $this->place;
        $files = array_map(fn ($i) => UploadedFile::fake()->image("foto$i.jpg", 1200, 900), range(1, $count));

        return $this->actingAs($as)->post(route('place-photos.store', $place), ['photos' => $files]);
    }

    private function positions(?Place $place = null): array
    {
        return DB::table('place_photos')->where('place_id', ($place ?? $this->place)->id)->orderBy('position')->pluck('position')->map(fn ($p) => (int) $p)->all();
    }

    public function test_owner_uploads_photos_first_one_becomes_the_cover_and_files_are_clean(): void
    {
        $this->upload($this->owner, 2)->assertRedirect();

        $this->assertSame([1, 2], $this->positions());
        $row = DB::table('place_photos')->orderBy('position')->first();
        $this->assertSame($this->owner->id, (int) $row->uploaded_by);
        $this->assertSame('image/jpeg', $row->mime_type);
        $disk = Storage::disk(config('ulinkabandung.photo_disk'));
        $disk->assertExists($row->storage_path);
        $disk->assertExists($row->storage_path.'.thumb.jpg');
        $this->assertStringStartsWith("photos/places/{$this->place->id}/", $row->storage_path);
        $this->assertDatabaseHas('audit_logs', ['action' => 'place.photo_added', 'subject_id' => $this->place->id, 'actor_id' => $this->owner->id]);
    }

    public function test_only_the_verified_owner_or_admin_may_manage_photos(): void
    {
        $this->upload(User::factory()->create())->assertForbidden();
        $pending = User::factory()->create(['role' => 'OWNER']);
        DB::table('place_ownerships')->insert(['place_id' => $this->place->id, 'user_id' => $pending->id, 'status' => 'PENDING', 'evidence_path' => 'e.pdf']);
        $this->upload($pending)->assertForbidden();
        auth()->logout();
        $this->post(route('place-photos.store', $this->place))->assertRedirect(route('login'));
        $this->assertSame([], $this->positions());

        $this->upload(User::factory()->admin()->create())->assertRedirect();
        $this->assertSame([1], $this->positions());
    }

    public function test_limit_per_place_and_invalid_files_are_refused_without_leaving_files(): void
    {
        $max = (int) config('ulinkabandung.max_place_photos');
        $this->upload($this->owner, $max)->assertRedirect();
        $this->upload($this->owner, 1)->assertSessionHas('error');
        $this->assertCount($max, $this->positions());

        $other = $this->place(['name' => 'Tempat Lain']);
        DB::table('place_ownerships')->insert(['place_id' => $other->id, 'user_id' => $this->owner->id, 'status' => 'VERIFIED', 'evidence_path' => 'e.pdf', 'reviewed_by' => $this->owner->id, 'reviewed_at' => now()]);
        $this->actingAs($this->owner)->post(route('place-photos.store', $other), ['photos' => [UploadedFile::fake()->create('palsu.jpg', 20, 'text/plain')]])
            ->assertSessionHasErrors('photos.0');
        $this->assertSame([], $this->positions($other));
        $this->assertSame([], Storage::disk(config('ulinkabandung.photo_disk'))->allFiles("photos/places/{$other->id}"));
    }

    public function test_make_cover_and_remove_keep_positions_compact(): void
    {
        $this->upload($this->owner, 3);
        $ids = DB::table('place_photos')->orderBy('position')->pluck('id')->map(fn ($i) => (int) $i)->all();
        Queue::fake();

        $this->actingAs($this->owner)->post(route('place-photos.cover', [$this->place, $ids[2]]))->assertRedirect();
        $this->assertSame([$ids[2], $ids[0], $ids[1]], DB::table('place_photos')->orderBy('position')->pluck('id')->map(fn ($i) => (int) $i)->all());
        $this->assertSame([1, 2, 3], $this->positions());

        $gone = DB::table('place_photos')->where('id', $ids[0])->value('storage_path');
        $this->actingAs($this->owner)->delete(route('place-photos.destroy', [$this->place, $ids[0]]))->assertRedirect();
        $this->assertSame([1, 2], $this->positions());
        Queue::assertPushed(PurgeUserFilesJob::class, fn ($job) => $job->photoPaths === [$gone]);

        // Foto milik tempat lain tidak bisa dimanipulasi lewat tempat ini.
        $other = $this->place(['name' => 'Tempat Lain']);
        $foreign = DB::table('place_photos')->insertGetId(['place_id' => $other->id, 'position' => 1, 'storage_path' => 'photos/places/x/a.jpg', 'mime_type' => 'image/jpeg', 'size_bytes' => 10]);
        $this->actingAs($this->owner)->delete(route('place-photos.destroy', [$this->place, $foreign]))->assertNotFound();
    }

    public function test_official_photos_show_on_the_page_cards_and_map_dialog_instead_of_the_category_illustration(): void
    {
        $this->get('/')->assertOk()->assertSee('Ilustrasi kategori');
        $this->upload($this->owner, 2);
        $cover = DB::table('place_photos')->where('position', 1)->first();

        $home = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString(e(route('media', ['path' => $cover->storage_path.'.thumb.jpg'])), $home);
        $this->assertStringNotContainsString('Ilustrasi kategori', $home);

        $this->get("/tempat/{$this->place->slug}")->assertOk()->assertSee('Galeri foto', false)->assertSee('1</span>/2 Foto', false);
        $this->get('/cari?q=Berfoto')->assertOk()->assertSee($cover->storage_path.'.thumb.jpg', false);
        $this->getJson(route('map.place', $this->place))->assertOk()->assertJsonPath('photos.0', route('media', ['path' => $cover->storage_path.'.thumb.jpg']));
    }

    public function test_editor_shows_the_photo_section_only_to_people_who_can_manage_them(): void
    {
        $this->actingAs($this->owner)->get(route('owner.places.edit', $this->place))->assertOk()->assertSee('Foto tempat')->assertSee('Unggah foto');
        $this->actingAs(User::factory()->admin()->create())->get(route('admin.places.edit', $this->place))->assertOk()->assertSee('Foto tempat');
        $this->actingAs(User::factory()->admin()->create())->get(route('admin.places.create'))->assertOk()->assertDontSee('Unggah foto');
    }

    public function test_merge_moves_photos_to_the_kept_place_and_admin_delete_purges_files(): void
    {
        Queue::fake();
        $twin = $this->place(['name' => 'Kopi Berfoto', 'lat' => -6.89151, 'lng' => 107.61071]);
        $this->upload($this->owner, 1);
        DB::table('place_photos')->insert(['place_id' => $twin->id, 'position' => 1, 'storage_path' => "photos/places/{$twin->id}/kembar.jpg", 'mime_type' => 'image/jpeg', 'size_bytes' => 10]);

        $moved = app(PlaceMergeService::class)->merge($this->place, $twin);
        $this->assertSame(1, $moved['photos']);
        $this->assertSame([1, 2], $this->positions());
        $this->assertFalse(DB::table('places')->where('id', $twin->id)->exists());

        $solo = $this->place(['name' => 'Tempat Dihapus']);
        DB::table('place_photos')->insert(['place_id' => $solo->id, 'position' => 1, 'storage_path' => "photos/places/{$solo->id}/a.jpg", 'mime_type' => 'image/jpeg', 'size_bytes' => 10]);
        app(PlaceAdminService::class)->delete($solo, User::factory()->admin()->create());
        $this->assertSame(0, DB::table('place_photos')->where('place_id', $solo->id)->count());
        Queue::assertPushed(PurgeUserFilesJob::class, fn ($job) => $job->photoPaths === ["photos/places/{$solo->id}/a.jpg"]);
    }

    public function test_trim_never_deletes_a_place_that_has_official_photos(): void
    {
        $this->category('cafe');
        $this->upload($this->owner, 1);
        DB::table('place_ownerships')->where('place_id', $this->place->id)->delete();
        DB::table('places')->where('id', $this->place->id)->update(['source' => 'OSM', 'osm_type' => 'node', 'osm_id' => 90001]);

        $this->artisan('places:trim', ['targets' => ['cafe=0'], '--force' => true])->assertSuccessful();

        $this->assertTrue(DB::table('places')->where('id', $this->place->id)->exists());
    }
}
