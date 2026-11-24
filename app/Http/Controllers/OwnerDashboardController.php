<?php

namespace App\Http\Controllers;

use App\Enums\CaseStatus;
use App\Enums\OwnershipStatus;
use App\Models\ModerationCase;
use App\Models\Place;
use App\Models\Post;
use App\Models\PostReport;
use App\Models\Review;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Menu Pemilik Tempat: ringkasan tempat yang ia kelola, review terbaru beserta penulisnya, dan reviewer
 * yang paling sering mengulas. Hanya tempat dengan klaim VERIFIED milik pengguna ini yang ikut.
 */
class OwnerDashboardController extends Controller
{
    private const PER_PAGE = 15;

    public function __invoke(Request $request): View
    {
        $filters = $request->validate([
            'tempat' => ['nullable', 'string', 'max:200'],
            'bintang' => ['nullable', 'integer', 'between:1,5'],
        ]);

        $places = Place::query()
            ->whereHas('ownerships', fn ($q) => $q->where('user_id', $request->user()->id)->where('status', OwnershipStatus::VERIFIED->value))
            ->with(['category', 'district', 'price'])
            ->orderBy('name')
            ->get();
        $placeIds = $places->pluck('id');

        $selected = isset($filters['tempat']) ? $places->firstWhere('slug', $filters['tempat']) : null;
        $scopeIds = $selected ? collect([$selected->id]) : $placeIds;

        $openCases = ModerationCase::where('status', CaseStatus::OPEN->value)
            ->whereNull('owner_reporter_id')
            ->whereHas('review', fn ($q) => $q->whereIn('place_id', $placeIds))
            ->count();

        $reviews = Review::query()
            ->visibleToOwner()
            ->whereIn('place_id', $scopeIds)
            ->when($filters['bintang'] ?? null, fn ($q, $stars) => $q->where('rating', $stars))
            ->with(['user', 'place', 'photos'])
            ->withExists(['moderationCases as reported_to_admin' => fn ($q) => $q->where('status', CaseStatus::OPEN->value)->whereNotNull('owner_reporter_id')])
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        // Reviewer yang paling sering mengulas tempat-tempat ini (review yang tayang saja).
        $reviewers = Review::query()
            ->whereIn('place_id', $scopeIds)
            ->where('status', 'PUBLISHED')
            ->join('users', 'users.id', '=', 'reviews.user_id')
            ->groupBy('users.id', 'users.name')
            ->select('users.id', 'users.name', DB::raw('count(*) AS total'), DB::raw('round(avg(reviews.rating)::numeric, 1) AS avg_rating'), DB::raw('max(reviews.published_at) AS last_at'))
            ->orderByDesc('total')
            ->orderByDesc('last_at')
            ->limit(10)
            ->get();

        // Postingan Komunitas tentang tempat-tempat ini dan laporan pemilik ke Admin (menunggu take down / diputus).
        $communityPosts = Post::published()->whereIn('place_id', $scopeIds)
            ->where('user_id', '<>', $request->user()->id)
            ->with(['user:id,name,avatar_url,anonymized_at', 'photos', 'place:id,name,slug'])
            ->latestFirst()->limit(6)->get();
        $postReports = PostReport::where('reporter_id', $request->user()->id)->where('from_owner', true)
            ->with(['post' => fn ($q) => $q->with(['photos', 'place:id,name,slug'])])
            ->orderByDesc('created_at')->limit(20)->get();

        return view('owner.dashboard', [
            'communityPosts' => $communityPosts,
            'postReports' => $postReports,
            'reportedPostIds' => $postReports->pluck('post_id')->all(),
            'places' => $places,
            'selected' => $selected,
            'stars' => $filters['bintang'] ?? null,
            'openCases' => $openCases,
            'reviews' => $reviews,
            'reviewers' => $reviewers,
        ]);
    }
}
