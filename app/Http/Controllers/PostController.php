<?php

namespace App\Http\Controllers;

use App\Enums\PlaceStatus;
use App\Enums\PostStatus;
use App\Http\Requests\StorePostRequest;
use App\Models\Category;
use App\Models\Place;
use App\Models\Post;
use App\Models\User;
use App\Services\PostService;
use App\Support\CategoryPalette;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Kabar Wargi · linimasa (publik, tamu hanya membaca), detail, tulis, hapus, dan suka.
 * Komentar dan laporan ada di PostCommentController dan PostReportController.
 */
class PostController extends Controller
{
    private const PER_PAGE = 8;

    private const TRENDING_DAYS = 30;

    public function index(Request $request): View
    {
        $user = $request->user();
        $categories = Category::orderBy('id')->get();
        $category = $categories->firstWhere('code', (string) $request->query('kategori'));
        $place = $request->filled('tempat') ? Place::where('slug', (string) $request->query('tempat'))->first() : null;
        $mine = $user !== null && $request->boolean('saya');

        $posts = $this->feed($user)
            // "Postingan saya" juga menampilkan postingan penulis yang disembunyikan Admin (diberi tanda).
            ->when(! $mine, fn (Builder $q) => $q->where('posts.status', PostStatus::PUBLISHED->value))
            ->when($mine, fn (Builder $q) => $q->where('posts.user_id', $user->id))
            ->when($category, fn (Builder $q) => $q->where('posts.category_id', $category->id))
            ->when($place, fn (Builder $q) => $q->where('posts.place_id', $place->id))
            ->cursorPaginate(self::PER_PAGE)
            ->withQueryString();

        return view('kabar.index', [
            'posts' => $posts,
            'categories' => $categories,
            'activeCategory' => $category,
            'place' => $place,
            'mine' => $mine,
            'categoryColors' => CategoryPalette::for($categories),
            'categoryCounts' => Post::published()->groupBy('category_id')->selectRaw('category_id, count(*) AS total')->pluck('total', 'category_id'),
            'totalPosts' => Post::published()->count(),
            'trending' => $this->trendingPlaces(),
            'favoritePlaceIds' => $this->favoritePlaceIds($user, $posts->getCollection()),
            'owner' => $this->ownerContext($user, $posts->getCollection()),
        ]);
    }

    public function show(Request $request, Post $post): View
    {
        $this->authorize('view', $post);
        $user = $request->user();

        $post = $this->feed($user)->whereKey($post->id)->firstOrFail();
        $comments = $post->comments()
            ->when(! $user?->isAdmin(), fn ($q) => $q->where('status', PostStatus::PUBLISHED->value))
            ->with('user:id,name,avatar_url,role,anonymized_at')
            ->get()
            ->each(fn ($comment) => $comment->setRelation('post', $post));

        $related = $post->place_id === null ? collect() : Post::published()
            ->where('place_id', $post->place_id)->whereKeyNot($post->id)
            ->with(['photos', 'user:id,name,anonymized_at'])->latestFirst()->limit(4)->get();

        return view('kabar.show', [
            'post' => $post,
            // Tamu hanya melihat satu komentar terbaru sebagai pratinjau; sisanya terkunci sampai masuk.
            'comments' => $user === null ? $comments->slice(-1)->values() : $comments,
            'hiddenCommentCount' => $user === null ? max(0, $comments->count() - 1) : 0,
            'related' => $related,
            'favoritePlaceIds' => $this->favoritePlaceIds($user, collect([$post])),
            'owner' => $this->ownerContext($user, collect([$post])),
            'categoryColors' => CategoryPalette::for(Category::orderBy('id')->get()),
        ]);
    }

    public function create(Request $request): View
    {
        $this->authorize('create', Post::class);

        // ?tempat= dari tombol "Bagikan kabar tentang tempat ini"; setelah validasi gagal, tempat yang tadi dipilih dipakai lagi.
        $slug = (string) ($request->old('place') ?: $request->query('tempat', ''));
        $place = $slug !== ''
            ? Place::where('slug', $slug)->where('status', PlaceStatus::ACTIVE->value)->with(['category', 'district', 'coverPhoto'])->first()
            : null;

        return view('kabar.create', [
            'categories' => Category::orderBy('id')->get(),
            'place' => $place,
        ]);
    }

    public function store(StorePostRequest $request, PostService $posts): RedirectResponse
    {
        $this->authorize('create', Post::class);

        $post = $posts->create(
            $request->user(),
            $request->validated('body'),
            $request->validated('category'),
            $request->validated('place'),
            $request->photoTokens(),
        );

        return redirect()->route('posts.show', $post)->with('status', 'Postingan Anda sudah tayang di Postingan Komunitas. Terima kasih sudah berbagi!');
    }

    public function destroy(Request $request, Post $post, PostService $posts): JsonResponse|RedirectResponse
    {
        $this->authorize('delete', $post);
        $posts->delete($post, $request->user());

        return $request->expectsJson()
            ? response()->json(['deleted' => true])
            : redirect()->route('posts.index')->with('status', 'Postingan sudah dihapus.');
    }

    public function like(Request $request, Post $post, PostService $posts): JsonResponse|RedirectResponse
    {
        $result = $posts->toggleLike($post, $request->user());

        return $request->expectsJson() ? response()->json($result) : back();
    }

    /** Pencarian tempat aktif untuk ditautkan ke postingan (nama atau kecamatan), maksimal 8 hasil. */
    public function places(Request $request): JsonResponse
    {
        $term = trim((string) $request->query('q'));
        if (mb_strlen($term) < 2) {
            return response()->json(['places' => []]);
        }
        $like = '%'.addcslashes(mb_substr($term, 0, 60), '%_\\').'%';

        $places = Place::query()
            ->where('places.status', PlaceStatus::ACTIVE->value)
            ->leftJoin('districts', 'districts.id', '=', 'places.district_id')
            ->where(fn (Builder $w) => $w->where('places.name', 'ilike', $like)->orWhere('districts.name', 'ilike', $like))
            ->orderByRaw('(places.name ILIKE ?) DESC', [$like])
            ->orderByDesc('places.review_count')
            ->orderBy('places.name')
            ->limit(8)
            ->with(['category:id,code,name', 'coverPhoto'])
            ->get(['places.id', 'places.slug', 'places.name', 'places.category_id', 'places.address', 'districts.name as district_name']);

        return response()->json(['places' => $places->map(fn (Place $p) => [
            'slug' => $p->slug,
            'name' => $p->name,
            'category' => $p->category?->code,
            'categoryName' => $p->category?->name,
            'meta' => trim(($p->category?->name ?? '').' · '.($p->district_name ?? ''), ' ·'),
            'cover' => $p->coverPhoto?->thumbUrl() ?? $p->category?->coverUrl(),
        ])->values()]);
    }

    /** Kueri dasar linimasa: relasi kartu, jumlah suka dan komentar tayang, serta status suka pengguna. */
    private function feed(?User $user): Builder
    {
        return Post::query()
            ->with([
                'user:id,name,avatar_url,role,anonymized_at',
                'category:id,code,name',
                'photos',
                'place' => fn ($q) => $q->with(['category:id,code,name', 'district:id,name', 'openingHours', 'coverPhoto']),
                'latestComment.user:id,name,avatar_url,anonymized_at',
            ])
            ->withCount(['likers as likes_count', 'publishedComments as comments_count'])
            ->when($user, fn (Builder $q) => $q->withExists(['likers as liked' => fn ($l) => $l->where('users.id', $user->id)]))
            ->latestFirst();
    }

    /**
     * Tempat yang paling sering dibicarakan di Kabar dalam 30 hari terakhir. Bila belum ada, dipakai tempat
     * dengan review terbanyak agar kartu "Paling ramai dibicarakan" tidak kosong.
     *
     * @return Collection<int, Place>
     */
    private function trendingPlaces(): Collection
    {
        $talked = DB::table('posts')
            ->where('status', PostStatus::PUBLISHED->value)
            ->whereNotNull('place_id')
            ->where('created_at', '>=', now()->subDays(self::TRENDING_DAYS))
            ->groupBy('place_id')
            ->orderByRaw('count(*) DESC')
            ->limit(3)
            ->selectRaw('place_id, count(*) AS total')
            ->pluck('total', 'place_id');

        $places = Place::query()
            ->where('status', PlaceStatus::ACTIVE->value)
            ->with(['category:id,code,name', 'district:id,name', 'coverPhoto'])
            ->when($talked->isNotEmpty(),
                fn (Builder $q) => $q->whereIn('id', $talked->keys()),
                fn (Builder $q) => $q->orderByDesc('review_count')->orderByDesc('rating_sum')->limit(3))
            ->get();

        return $places
            ->each(fn (Place $p) => $p->setAttribute('post_total', (int) ($talked[$p->id] ?? 0)))
            ->sortByDesc('post_total')
            ->values();
    }

    /**
     * Untuk Pemilik Tempat: tempat yang ia kelola (VERIFIED) dan status laporan pemiliknya atas postingan di halaman ini,
     * sehingga kartu bisa menampilkan "Laporkan ke Admin" atau "Menunggu keputusan Admin" tanpa kueri per kartu.
     *
     * @return array{places: list<int>, reports: array<int, string>}
     */
    private function ownerContext(?User $user, Collection $posts): array
    {
        if ($user === null || ! $user->isPlaceOwner()) {
            return ['places' => [], 'reports' => []];
        }

        return [
            'places' => DB::table('place_ownerships')->where('user_id', $user->id)->where('status', 'VERIFIED')->pluck('place_id')->map(fn ($id) => (int) $id)->all(),
            'reports' => DB::table('post_reports')->where('reporter_id', $user->id)->where('from_owner', true)->whereNull('comment_id')
                ->whereIn('post_id', $posts->pluck('id'))->pluck('status', 'post_id')->all(),
        ];
    }

    /** @return list<int> tempat (dari postingan di halaman ini) yang sudah disimpan pengguna */
    private function favoritePlaceIds(?User $user, Collection $posts): array
    {
        $placeIds = $posts->pluck('place_id')->filter()->unique()->values();
        if ($user === null || $placeIds->isEmpty()) {
            return [];
        }

        return DB::table('favorites')->where('user_id', $user->id)->whereIn('place_id', $placeIds)->pluck('place_id')->map(fn ($id) => (int) $id)->all();
    }
}
