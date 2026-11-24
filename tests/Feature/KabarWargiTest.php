<?php

namespace Tests\Feature;

use App\Enums\ReportReason;
use App\Exceptions\DomainRuleException;
use App\Jobs\PurgeUserFilesJob;
use App\Models\Category;
use App\Models\Place;
use App\Models\Post;
use App\Models\User;
use App\Services\AccountService;
use App\Services\MasterDataAdminService;
use App\Services\PlaceMergeService;
use App\Services\PostService;
use Database\Seeders\KabarDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Fixtures;
use Tests\TestCase;

/**
 * Kabar Wargi: linimasa publik (tamu hanya membaca), posting berfoto, suka, komentar, laporan dan moderasi Admin,
 * serta sinkronisasi relasi dengan tempat, kategori, akun, penggabungan, dan pemangkasan tempat.
 */
class KabarWargiTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    private Place $cafe;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(config('ulinkabandung.photo_disk'));
        $this->facilities();
        foreach (['cafe', 'kuliner', 'wisata', 'nongkrong'] as $code) {
            $this->category($code);
        }
        $this->cafe = $this->place(['name' => 'Kopi Kabar']);
    }

    /** Unggah foto lewat POST /foto (alur yang sama dengan penyusun postingan) dan kembalikan tokennya. */
    private function stagePhoto(User $user): string
    {
        return $this->actingAs($user)->postJson(route('photos.store'), ['photo' => UploadedFile::fake()->image('kabar.jpg', 1200, 900)])
            ->assertCreated()->json('token');
    }

    private function makePost(User $user, array $o = []): Post
    {
        return app(PostService::class)->create($user, $o['body'] ?? 'Cerita uji tentang tempat ini.', $o['category'] ?? 'cafe', $o['place'] ?? null, $o['tokens'] ?? []);
    }

    public function test_guest_reads_the_feed_and_detail_but_every_action_is_locked(): void
    {
        $author = User::factory()->create(['name' => 'Rina Penulis']);
        $post = $this->makePost($author, ['body' => 'Kopi paginya enak sekali #KopiBandung', 'place' => $this->cafe->slug]);
        foreach (['Komentar pertama', 'Komentar kedua', 'Komentar ketiga'] as $text) {
            app(PostService::class)->comment($post, User::factory()->create(), $text);
        }

        $this->get('/kabar')->assertOk()->assertSee('Postingan Komunitas')->assertSee('Mode tamu')->assertSee('Rina Penulis')
            ->assertSee('<span class="font-semibold text-brand">#KopiBandung</span>', false)
            ->assertSee('Masuk untuk menyukai dan menanggapi postingan ini.')->assertSee('Kopi Kabar')
            ->assertDontSee('Tulis postingan</a>', false);

        $this->get(route('posts.show', $post))->assertOk()->assertSee('Komentar ketiga')->assertDontSee('Komentar pertama')
            ->assertSee('Masuk untuk membaca 2 komentar lainnya');

        $this->post(route('posts.like', $post))->assertRedirect(route('login'));
        $this->post(route('posts.comments.store', $post), ['body' => 'Halo'])->assertRedirect(route('login'));
        $this->post(route('posts.report', $post), ['reason' => 'SPAM'])->assertRedirect(route('login'));
        $this->get(route('posts.create'))->assertRedirect(route('login'));
        $this->post(route('posts.store'), ['body' => 'Halo semua', 'category' => 'cafe'])->assertRedirect(route('login'));
        $this->assertSame(0, DB::table('post_likes')->count());
    }

    public function test_user_posts_with_photos_and_the_place_decides_the_category(): void
    {
        $user = User::factory()->create();
        $tokens = [$this->stagePhoto($user), $this->stagePhoto($user)];

        $this->actingAs($user)->post(route('posts.store'), [
            'body' => '  Suasana sore yang teduh.  ', 'category' => 'wisata', 'place' => $this->cafe->slug, 'photo_tokens' => $tokens,
        ])->assertRedirect()->assertSessionHas('status');

        $post = Post::with('photos')->sole();
        $this->assertSame('Suasana sore yang teduh.', $post->body);
        $this->assertSame($this->cafe->category_id, $post->category_id); // kategori mengikuti tempat, bukan "wisata"
        $this->assertSame($this->cafe->id, $post->place_id);
        $this->assertSame([1, 2], $post->photos->pluck('position')->all());
        foreach ($post->photos as $photo) {
            $this->assertStringStartsWith("photos/posts/{$post->id}/", $photo->storage_path);
            Storage::disk(config('ulinkabandung.photo_disk'))->assertExists([$photo->storage_path, $photo->storage_path.'.thumb.jpg']);
        }

        // Token yang sama tidak bisa dipakai dua kali (berkas sementaranya sudah pindah).
        $this->actingAs($user)->post(route('posts.store'), ['body' => 'Lagi', 'category' => 'cafe', 'photo_tokens' => [$tokens[0]]])
            ->assertSessionHas('error');

        $this->get('/kabar')->assertSee('Suasana sore yang teduh.');
        $this->get(route('places.show', $this->cafe))->assertSee('Postingan komunitas')->assertSee('Suasana sore yang teduh.')->assertSee('Lihat 1 postingan');
        $this->actingAs($user)->getJson(route('posts.places', ['q' => 'kopi kab']))->assertOk()
            ->assertJsonPath('places.0.slug', $this->cafe->slug)->assertJsonPath('places.0.category', 'cafe');
    }

    public function test_store_validation_and_limits(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('posts.store'), ['body' => '', 'category' => 'cafe'])->assertSessionHasErrors('body');
        $this->actingAs($user)->post(route('posts.store'), ['body' => 'Tanpa kategori'])->assertSessionHasErrors('category');
        $this->actingAs($user)->post(route('posts.store'), ['body' => 'Kategori aneh', 'category' => 'bioskop'])->assertSessionHasErrors('category');
        $this->actingAs($user)->post(route('posts.store'), ['body' => str_repeat('a', 1001), 'category' => 'cafe'])->assertSessionHasErrors('body');
        $this->actingAs($user)->post(route('posts.store'), ['body' => 'Foto kebanyakan', 'category' => 'cafe', 'photo_tokens' => array_fill(0, 6, str_repeat('a', 40))])
            ->assertSessionHasErrors('photo_tokens');
        $this->actingAs($user)->post(route('posts.store'), ['body' => 'Token rusak', 'category' => 'cafe', 'photo_tokens' => ['../../etc']])->assertSessionHasErrors('photo_tokens.0');

        $closed = $this->place(['name' => 'Tutup Permanen', 'status' => 'CLOSED']);
        $this->actingAs($user)->post(route('posts.store'), ['body' => 'Tempat tutup', 'place' => $closed->slug])->assertSessionHas('error');
        $this->assertSame(0, Post::count());
    }

    public function test_like_toggle_and_comments_return_fresh_counts(): void
    {
        $author = User::factory()->create();
        $fan = User::factory()->create();
        $post = $this->makePost($author);

        $this->actingAs($fan)->postJson(route('posts.like', $post))->assertOk()->assertExactJson(['liked' => true, 'likes' => 1]);
        $this->actingAs($author)->postJson(route('posts.like', $post))->assertOk()->assertExactJson(['liked' => true, 'likes' => 2]);
        $this->actingAs($fan)->postJson(route('posts.like', $post))->assertOk()->assertExactJson(['liked' => false, 'likes' => 1]);

        $res = $this->actingAs($fan)->postJson(route('posts.comments.store', $post), ['body' => '  Mantap sekali  '])->assertCreated();
        $this->assertSame(1, $res->json('comments'));
        $this->assertStringContainsString('Mantap sekali', $res->json('html'));
        $this->actingAs($fan)->postJson(route('posts.comments.store', $post), ['body' => str_repeat('x', 501)])->assertUnprocessable();

        $comment = $post->comments()->sole();
        $stranger = User::factory()->create();
        $this->actingAs($stranger)->delete(route('posts.comments.destroy', $comment))->assertForbidden();
        $this->actingAs($author)->delete(route('posts.comments.destroy', $comment))->assertRedirect(); // penulis postingan merapikan komentarnya
        $this->assertSame(0, DB::table('post_comments')->count());

        // @js menulis tanda kutip sebagai escape unicode 0022; status suka per pengguna ikut terkirim ke kartu.
        $q = chr(92).'u0022';
        $this->actingAs($author)->get('/kabar')->assertOk()->assertSee($q.'liked'.$q.':true', false);
        $this->actingAs($fan)->get('/kabar')->assertOk()->assertSee($q.'liked'.$q.':false', false);
    }

    public function test_reports_are_resolved_once_per_target_and_hidden_posts_leave_the_feed(): void
    {
        $author = User::factory()->create();
        $post = $this->makePost($author, ['body' => 'Promo terselubung di sini']);
        $comment = app(PostService::class)->comment($post, User::factory()->create(), 'Komentar kasar');
        [$a, $b] = User::factory()->count(2)->create();
        $admin = User::factory()->admin()->create();

        $this->actingAs($author)->postJson(route('posts.report', $post), ['reason' => 'SPAM'])->assertUnprocessable(); // tulisan sendiri
        $this->actingAs($a)->postJson(route('posts.report', $post), ['reason' => 'OTHER'])->assertUnprocessable(); // catatan wajib
        $this->actingAs($a)->postJson(route('posts.report', $post), ['reason' => 'SPAM'])->assertCreated();
        $this->actingAs($a)->postJson(route('posts.report', $post), ['reason' => 'FAKE'])->assertUnprocessable(); // sekali saja
        $this->actingAs($b)->postJson(route('posts.report', $post), ['reason' => 'FAKE', 'note' => 'Iklan'])->assertCreated();
        $this->actingAs($b)->postJson(route('posts.report', $post), ['reason' => 'SARA', 'comment_id' => $comment->id])->assertCreated();

        $other = $this->makePost(User::factory()->create());
        $this->actingAs($a)->postJson(route('posts.report', $other), ['reason' => 'SARA', 'comment_id' => $comment->id])->assertNotFound();

        $this->actingAs($a)->get(route('posts.moderation.index'))->assertForbidden();
        $this->actingAs($admin)->get(route('posts.moderation.index'))->assertOk()->assertSee('Postingan &middot; 2 laporan', false)->assertSee('Komentar &middot; 1 laporan', false);

        $report = DB::table('post_reports')->whereNull('comment_id')->orderBy('id')->value('id');
        $this->actingAs($admin)->post(route('posts.moderation.resolve', $report), ['decision' => 'HIDDEN'])->assertRedirect()->assertSessionHas('status', 'Tulisan disembunyikan; 2 laporan ditutup.');
        $this->assertSame('HIDDEN', $post->fresh()->status->value);
        $this->assertSame(0, DB::table('post_reports')->whereNull('comment_id')->where('status', 'OPEN')->count());
        $this->assertSame(1, DB::table('post_reports')->whereNotNull('comment_id')->where('status', 'OPEN')->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'post_report.resolved', 'actor_id' => $admin->id]);

        $this->get('/kabar')->assertDontSee('Promo terselubung di sini');
        $this->actingAs($a)->get(route('posts.show', $post))->assertForbidden();
        $this->actingAs($author)->get(route('posts.show', $post))->assertOk()->assertSee('Disembunyikan Admin');
        $this->actingAs($author)->get('/kabar?saya=1')->assertSee('Promo terselubung di sini');
        $this->actingAs($a)->postJson(route('posts.like', $post))->assertUnprocessable();

        $this->actingAs($admin)->post(route('posts.moderation.restore', $post))->assertRedirect();
        $this->assertTrue($post->fresh()->isPublished());
        $this->assertNull($post->fresh()->hidden_by);
    }

    public function test_delete_rules_purge_photos_and_admin_deletes_are_audited(): void
    {
        Queue::fake();
        $author = User::factory()->create();
        $post = $this->makePost($author, ['tokens' => [$this->stagePhoto($author)]]);
        $path = $post->photos()->value('storage_path');

        $this->actingAs(User::factory()->create())->delete(route('posts.destroy', $post))->assertForbidden();
        $this->actingAs($author)->delete(route('posts.destroy', $post))->assertRedirect(route('posts.index'));
        $this->assertSame(0, Post::count());
        $this->assertSame(0, DB::table('post_photos')->count());
        Queue::assertPushed(PurgeUserFilesJob::class, fn ($job) => $job->photoPaths === [$path]);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'post.deleted']);

        $second = $this->makePost($author);
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->delete(route('posts.destroy', $second))->assertRedirect();
        $this->assertDatabaseHas('audit_logs', ['action' => 'post.deleted', 'actor_id' => $admin->id, 'subject_id' => $second->id]);
    }

    public function test_feed_filters_by_category_place_and_author_and_pages_with_a_cursor(): void
    {
        $user = User::factory()->create();
        $this->makePost($user, ['body' => 'Kabar soal cafe', 'place' => $this->cafe->slug]);
        $this->makePost(User::factory()->create(), ['body' => 'Kabar soal kuliner', 'category' => 'kuliner']);

        $this->get('/kabar?kategori=kuliner')->assertSee('Kabar soal kuliner')->assertDontSee('Kabar soal cafe');
        $this->get('/kabar?tempat='.$this->cafe->slug)->assertSee('Kabar soal cafe')->assertDontSee('Kabar soal kuliner');
        $this->actingAs($user)->get('/kabar?saya=1')->assertSee('Kabar soal cafe')->assertDontSee('Kabar soal kuliner');
        $this->get('/kabar?kategori=tidak-ada')->assertOk()->assertSee('Kabar soal kuliner');

        foreach (range(1, 9) as $i) {
            $this->makePost($user, ['body' => "Kabar berurutan {$i}"]);
        }
        $first = $this->get('/kabar')->assertOk();
        $this->assertSame(8, substr_count($first->getContent(), 'id="kabar-'));
        preg_match('/data-feed-next="([^"]+)"/', $first->getContent(), $m);
        $this->assertNotEmpty($m[1] ?? null);
        $second = $this->get(html_entity_decode($m[1]))->assertOk();
        $this->assertSame(3, substr_count($second->getContent(), 'id="kabar-'));
        $this->assertStringContainsString('data-feed-next=""', $second->getContent());
    }

    public function test_relations_stay_in_sync_with_accounts_places_and_categories(): void
    {
        Queue::fake();
        $author = User::factory()->create();
        $other = User::factory()->create();
        $post = $this->makePost($author, ['place' => $this->cafe->slug, 'tokens' => [$this->stagePhoto($author)]]);
        $othersPost = $this->makePost($other, ['place' => $this->cafe->slug]);
        app(PostService::class)->toggleLike($othersPost, $author);
        app(PostService::class)->comment($othersPost, $author, 'Komentar penulis');
        app(PostService::class)->report($othersPost, null, $author, ReportReason::SPAM, null);

        // Kategori yang dipakai postingan tidak bisa dihapus.
        $kuliner = Category::where('code', 'kuliner')->first();
        $this->makePost($other, ['category' => 'kuliner']);
        try {
            app(MasterDataAdminService::class)->deleteCategory($kuliner, User::factory()->admin()->create());
            $this->fail('Kategori yang dipakai postingan seharusnya ditolak.');
        } catch (DomainRuleException $e) {
            $this->assertStringContainsString('postingan', $e->getMessage());
        }

        // Penggabungan tempat: postingan dan isi koleksi ikut pindah ke tempat tujuan.
        $twin = $this->place(['name' => 'Kopi Kabar Kembar']);
        $onTwin = $this->makePost($other, ['place' => $twin->slug]);
        $collection = DB::table('collections')->insertGetId(['user_id' => $other->id, 'name' => 'Favorit']);
        DB::table('collection_places')->insert(['collection_id' => $collection, 'place_id' => $twin->id]);
        $moved = app(PlaceMergeService::class)->merge($this->cafe, $twin);
        $this->assertSame(1, $moved['posts']);
        $this->assertSame(1, $moved['collections']);
        $this->assertSame($this->cafe->id, $onTwin->fresh()->place_id);
        $this->assertTrue(DB::table('collection_places')->where('collection_id', $collection)->where('place_id', $this->cafe->id)->exists());

        // Tempat dihapus: postingan tetap ada tanpa tautan tempat.
        $solo = $this->place(['name' => 'Tempat Akan Dihapus']);
        $onSolo = $this->makePost($other, ['place' => $solo->slug]);
        DB::table('places')->where('id', $solo->id)->delete();
        $this->assertNull($onSolo->fresh()->place_id);

        // Akun dihapus: postingan (beserta berkas foto), komentar, suka, dan laporannya ikut hilang.
        $path = $post->photos()->value('storage_path');
        app(AccountService::class)->anonymize($author);
        $this->assertSame(0, DB::table('posts')->where('user_id', $author->id)->count());
        $this->assertSame(0, DB::table('post_comments')->where('user_id', $author->id)->count());
        $this->assertSame(0, DB::table('post_likes')->where('user_id', $author->id)->count());
        $this->assertSame(0, DB::table('post_reports')->where('reporter_id', $author->id)->count());
        $this->assertTrue(DB::table('posts')->where('id', $othersPost->id)->exists());
        Queue::assertPushed(PurgeUserFilesJob::class, fn ($job) => in_array($path, $job->photoPaths, true));
    }

    private function ownerOfCafe(): User
    {
        $owner = User::factory()->owner()->create(['name' => 'Pemilik Kopi Kabar']);
        DB::table('place_ownerships')->insert(['place_id' => $this->cafe->id, 'user_id' => $owner->id, 'status' => 'VERIFIED', 'evidence_path' => 'e.pdf', 'reviewed_by' => $owner->id, 'reviewed_at' => now()]);

        return $owner;
    }

    public function test_place_owner_reports_a_post_about_their_place_and_it_stays_live_until_admin_approves_take_down(): void
    {
        $owner = $this->ownerOfCafe();
        $post = $this->makePost(User::factory()->create(), ['body' => 'Tempat ini katanya tutup selamanya', 'place' => $this->cafe->slug]);
        $elsewhere = $this->makePost(User::factory()->create(), ['body' => 'Postingan tempat lain', 'place' => $this->place(['name' => 'Kedai Lain'])->slug]);
        $admin = User::factory()->admin()->create();

        $this->actingAs($owner)->get('/kabar')->assertSee('Laporkan ke Admin')->assertSee(trim(json_encode(route('owner.posts.report', $post)), '"'), false)
            ->assertDontSee(trim(json_encode(route('owner.posts.report', $elsewhere)), '"'), false);
        $this->actingAs($owner)->get('/pemilik')->assertOk()->assertSee('Postingan komunitas tentang tempat Anda')->assertSee('Tempat ini katanya tutup selamanya');

        $this->actingAs($owner)->postJson(route('owner.posts.report', $post), ['reason' => 'FAKE', 'note' => 'pendek'])->assertUnprocessable()->assertJsonValidationErrors('note');
        $this->actingAs($owner)->postJson(route('owner.posts.report', $post), ['reason' => 'FAKE', 'note' => 'Informasi tidak benar, kami masih buka setiap hari.'])->assertCreated();
        $this->actingAs($owner)->postJson(route('owner.posts.report', $post), ['reason' => 'FAKE', 'note' => 'Mengulang laporan yang sama.'])->assertUnprocessable();
        $this->actingAs($owner)->postJson(route('owner.posts.report', $elsewhere), ['reason' => 'FAKE', 'note' => 'Bukan tempat saya sendiri.'])->assertUnprocessable();
        $this->actingAs(User::factory()->create())->postJson(route('owner.posts.report', $post), ['reason' => 'FAKE', 'note' => 'Pengguna biasa mencoba.'])->assertForbidden();

        $report = DB::table('post_reports')->where('reporter_id', $owner->id)->sole();
        $this->assertTrue((bool) $report->from_owner);
        $this->assertSame('OPEN', $report->status);
        $this->assertTrue($post->fresh()->isPublished()); // tetap tayang sampai Admin memutus
        $this->assertDatabaseHas('audit_logs', ['action' => 'post.owner_reported', 'actor_id' => $owner->id]);
        $this->actingAs($owner)->get('/kabar')->assertSee('Sudah dilaporkan ke Admin');
        $this->actingAs($owner)->get('/pemilik')->assertSee('Menunggu persetujuan Admin');

        $this->actingAs($admin)->get(route('posts.moderation.index'))->assertSee('Laporan Pemilik Tempat')->assertSee('Setujui take down')->assertSee('(Pemilik Tempat)');
        $this->actingAs($admin)->post(route('posts.moderation.resolve', $report->id), ['decision' => 'HIDDEN'])->assertRedirect();
        $this->assertFalse($post->fresh()->isPublished());
        $this->actingAs($owner)->get('/pemilik')->assertSee('Disetujui · postingan diturunkan');
        $this->get('/kabar')->assertDontSee('Tempat ini katanya tutup selamanya');
    }

    public function test_owner_report_upgrades_an_earlier_user_report_and_a_rejected_one_stays_live(): void
    {
        $owner = $this->ownerOfCafe();
        $post = $this->makePost(User::factory()->create(), ['body' => 'Ulasan yang ditolak laporannya', 'place' => $this->cafe->slug]);

        $this->actingAs($owner)->postJson(route('posts.report', $post), ['reason' => 'SPAM'])->assertCreated();
        $this->actingAs($owner)->postJson(route('owner.posts.report', $post), ['reason' => 'SARA', 'note' => 'Komentar kasar terhadap karyawan kami.'])->assertCreated();
        $report = DB::table('post_reports')->where('reporter_id', $owner->id)->sole(); // satu baris, dinaikkan menjadi laporan pemilik
        $this->assertTrue((bool) $report->from_owner);
        $this->assertSame('SARA', $report->reason);

        $this->actingAs(User::factory()->admin()->create())->post(route('posts.moderation.resolve', $report->id), ['decision' => 'DISMISSED'])->assertRedirect();
        $this->assertTrue($post->fresh()->isPublished());
        $this->actingAs($owner)->get('/pemilik')->assertSee('Ditolak Admin · postingan tetap tayang');
        $this->actingAs($owner)->postJson(route('owner.posts.report', $post), ['reason' => 'SARA', 'note' => 'Mencoba melapor lagi setelah ditolak.'])->assertUnprocessable();
    }

    public function test_trim_keeps_places_that_are_talked_about_in_kabar_or_saved_in_a_collection(): void
    {
        $talked = $this->place(['name' => 'Dibahas Wargi']);
        $collected = $this->place(['name' => 'Ada Di Koleksi']);
        foreach ([[$talked, 90101], [$collected, 90102]] as [$p, $osmId]) {
            DB::table('places')->where('id', $p->id)->update(['source' => 'OSM', 'osm_type' => 'node', 'osm_id' => $osmId]);
        }
        $this->makePost(User::factory()->create(), ['place' => $talked->slug]);
        $owner = User::factory()->create();
        $collection = DB::table('collections')->insertGetId(['user_id' => $owner->id, 'name' => 'Simpanan']);
        DB::table('collection_places')->insert(['collection_id' => $collection, 'place_id' => $collected->id]);

        $this->artisan('places:trim', ['targets' => ['cafe=0'], '--force' => true])->assertSuccessful();

        $this->assertTrue(DB::table('places')->where('id', $talked->id)->exists());
        $this->assertTrue(DB::table('places')->where('id', $collected->id)->exists());
    }

    public function test_navigation_puts_kabar_in_the_bottom_bar_and_header(): void
    {
        $html = $this->get('/')->assertOk()->getContent();
        $bottom = substr($html, strpos($html, 'aria-label="Navigasi utama"'));
        $this->assertStringContainsString('href="'.route('posts.index').'"', $bottom);
        $this->assertStringNotContainsString('href="'.route('submissions.create').'"', substr($bottom, 0, strpos($bottom, '</nav>')));

        $header = substr($html, 0, strpos($html, '</header>'));
        $this->assertStringContainsString('Postingan </span>Komunitas</a>', $header);

        $user = User::factory()->create();
        $this->actingAs($user)->get('/akun')->assertOk()->assertSee('Postingan saya')->assertSee('Usulkan tempat');
        $this->actingAs(User::factory()->admin()->create())->get('/')->assertSee('Laporan Postingan Komunitas');
    }

    public function test_demo_seeder_installs_linked_posts_and_the_command_removes_them(): void
    {
        $this->seed(KabarDemoSeeder::class);

        $this->assertSame(4, User::where('email', 'like', KabarDemoSeeder::EMAIL_PATTERN)->count());
        $this->assertSame(10, Post::count());
        $this->assertSame(11, DB::table('post_photos')->count());
        $this->assertGreaterThan(0, DB::table('post_likes')->count());
        $this->assertGreaterThan(0, DB::table('post_comments')->count());
        $this->assertSame(0, DB::table('posts')->join('categories', 'categories.id', '=', 'posts.category_id')->whereNotIn('categories.code', ['cafe', 'kuliner', 'wisata', 'nongkrong'])->count());

        $this->seed(KabarDemoSeeder::class); // dijalankan ulang: tidak berlipat
        $this->assertSame(10, Post::count());

        $this->artisan('kabar:hapus-demo')->assertSuccessful();
        $this->assertSame(0, Post::count());
        $this->assertSame(0, User::where('email', 'like', KabarDemoSeeder::EMAIL_PATTERN)->count());
        $this->assertSame([], Storage::disk(config('ulinkabandung.photo_disk'))->allFiles('photos/posts'));
    }
}
