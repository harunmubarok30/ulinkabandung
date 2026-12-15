<?php

namespace Tests\Feature;

use App\Models\Place;
use App\Models\Post;
use App\Models\User;
use App\Providers\AppServiceProvider;
use App\Services\PostService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Fixtures;
use Tests\TestCase;

/** Pengamanan: header keamanan, foto yang diturunkan tidak bisa dibuka, XSS, cache tanpa objek, dan jaring pengaman produksi. */
class SecurityHardeningTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    private Place $cafe;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(config('ulinkabandung.photo_disk'));
        $this->facilities();
        $this->category('cafe');
        $this->cafe = $this->place(['name' => 'Kopi Aman']);
    }

    private function postWithPhoto(User $author, string $body = 'Cerita uji tentang tempat ini.'): Post
    {
        $token = $this->actingAs($author)->postJson(route('photos.store'), ['photo' => UploadedFile::fake()->image('a.jpg', 800, 600)])
            ->assertCreated()->json('token');
        $post = app(PostService::class)->create($author, $body, 'cafe', $this->cafe->slug, [$token]);
        $this->app['auth']->forgetGuards();

        return $post->load('photos');
    }

    public function test_every_response_carries_security_headers_and_hsts_only_over_https(): void
    {
        $response = $this->get('/bantuan')->assertOk();
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeaderMissing('X-Powered-By')
            ->assertHeaderMissing('Strict-Transport-Security');
        $this->assertStringContainsString("frame-ancestors 'self'", $response->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString('geolocation=(self)', $response->headers->get('Permissions-Policy'));

        $this->get('https://localhost/bantuan')->assertHeader('Strict-Transport-Security', 'max-age=31536000');
    }

    public function test_photos_of_a_taken_down_post_are_no_longer_public(): void
    {
        $author = User::factory()->create();
        $post = $this->postWithPhoto($author);
        $url = '/media/'.$post->photos->first()->storage_path;

        $this->get($url)->assertOk();

        $admin = User::factory()->admin()->create();
        app(PostService::class)->hidePost($post, $admin);
        $owner = User::factory()->owner()->create();
        DB::table('place_ownerships')->insert(['place_id' => $this->cafe->id, 'user_id' => $owner->id, 'status' => 'VERIFIED', 'evidence_path' => 'e.pdf', 'reviewed_by' => $owner->id, 'reviewed_at' => now()]);

        $this->get($url)->assertNotFound();
        $this->get($url.'.thumb.jpg')->assertNotFound();
        $this->actingAs(User::factory()->create())->get($url)->assertNotFound();
        $this->actingAs($author)->get($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->actingAs($admin)->get($url)->assertOk();
        $this->actingAs($owner)->get($url.'.thumb.jpg')->assertOk();
    }

    public function test_photos_of_hidden_reviews_and_staged_uploads_stay_private(): void
    {
        $author = User::factory()->create();
        $review = $this->review($author, $this->cafe, 5, ['status' => 'HIDDEN']);
        $path = "photos/reviews/{$review->id}/foto.jpg";
        Storage::disk(config('ulinkabandung.photo_disk'))->put($path, 'jpg');
        DB::table('review_photos')->insert(['review_id' => $review->id, 'position' => 1, 'storage_path' => $path, 'mime_type' => 'image/jpeg', 'size_bytes' => 3]);

        $this->get('/media/'.$path)->assertNotFound();
        $this->actingAs($author)->get('/media/'.$path)->assertOk();

        DB::table('reviews')->where('id', $review->id)->update(['status' => 'PUBLISHED']);
        $this->app['auth']->forgetGuards();
        $this->get('/media/'.$path)->assertOk();

        // Foto sementara hanya untuk pengunggahnya.
        $staged = $this->actingAs($author)->postJson(route('photos.store'), ['photo' => UploadedFile::fake()->image('b.jpg', 400, 300)])->json('url');
        $stagedPath = parse_url($staged, PHP_URL_PATH);
        $this->get($stagedPath)->assertOk();
        $this->actingAs(User::factory()->create())->get($stagedPath)->assertNotFound();
    }

    public function test_post_text_is_escaped_so_scripts_cannot_run(): void
    {
        $post = app(PostService::class)->create(User::factory()->create(), '<script>alert("curi")</script> <img src=x onerror=alert(1)> #KopiAman', 'cafe', null, []);

        $this->get(route('posts.show', $post))->assertOk()
            ->assertDontSee('<script>alert("curi")</script>', false)
            ->assertDontSee('<img src=x onerror', false)
            ->assertSee('&lt;script&gt;', false)
            ->assertSee('#KopiAman');
    }

    public function test_cached_map_points_never_leak_php_class_names(): void
    {
        config(['cache.stores.array.serialize' => true]);
        app('cache')->forgetDriver('array');

        $this->getJson(route('map.points'))->assertOk();
        $cached = $this->getJson(route('map.points'))->assertOk();

        $this->assertStringNotContainsString('__PHP_Incomplete_Class', $cached->getContent());
        $this->assertSame('Coblong', $cached->json('districts.'.$this->cafe->district_id));
    }

    public function test_production_never_shows_debug_pages_even_if_env_says_so(): void
    {
        $this->app['env'] = 'production';
        config(['app.debug' => true]);

        try {
            (new AppServiceProvider($this->app))->boot();
            $this->assertFalse(config('app.debug'));
        } finally {
            $this->app['env'] = 'testing';
            DB::prohibitDestructiveCommands(false);
        }
    }
}
