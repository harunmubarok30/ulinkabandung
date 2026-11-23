<?php

namespace App\Http\Controllers;

use App\Enums\PlaceStatus;
use App\Http\Requests\StoreReviewRequest;
use App\Models\Place;
use App\Models\Review;
use App\Services\ReviewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** FC-4 · FC-3C · kirim review baru, perbarui (A3), dan tandai "Membantu". */
class ReviewController extends Controller
{
    public function store(StoreReviewRequest $request, Place $place, ReviewService $reviews): JsonResponse|RedirectResponse
    {
        abort_unless($place->status === PlaceStatus::ACTIVE, 404);
        $this->authorize('create', [Review::class, $place]);

        $review = $reviews->submit($request->user(), $place, $request->toData());

        return $this->done($request, $review, 'Review terkirim. Terima kasih!');
    }

    public function update(StoreReviewRequest $request, Review $review, ReviewService $reviews): JsonResponse|RedirectResponse
    {
        $this->authorize('update', $review);

        $review = $reviews->revise($review, $request->user(), $request->toData());

        return $this->done($request, $review, 'Review diperbarui.');
    }

    public function markHelpful(Request $request, Review $review, ReviewService $reviews): JsonResponse|RedirectResponse
    {
        $this->authorize('markHelpful', $review);

        $count = $reviews->markHelpful($review, $request->user());

        return $request->expectsJson()
            ? response()->json(['helpful_count' => $count])
            : back()->with('status', 'Terima kasih sudah menandai review ini membantu.');
    }

    private function done(Request $request, Review $review, string $message): JsonResponse|RedirectResponse
    {
        $review->load(['user', 'photos', 'place']);

        if (! $request->expectsJson()) {
            return redirect()->to(route('places.show', $review->place).'#review-'.$review->public_id)->with('status', $message);
        }

        return response()->json([
            'public_id' => $review->public_id,
            'update_url' => route('reviews.update', $review),
            'review_count' => $review->place->fresh()->review_count,
            'photos' => $review->photos->map(fn ($p) => ['id' => $p->id, 'url' => $p->thumbUrl()])->values(),
            'html' => view('places.partials.reviews', ['reviews' => collect([$review]), 'place' => $review->place])->render(),
        ]);
    }
}
