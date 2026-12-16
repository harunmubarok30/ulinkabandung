<?php

namespace App\Http\Controllers;

use App\Enums\OwnershipStatus;
use App\Enums\PlaceReportStatus;
use App\Enums\PlaceStatus;
use App\Models\Place;
use App\Services\PlaceQueryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** FC-3A–3C · halaman detail tempat dan daftar review ("Muat lagi"). */
class PlaceController extends Controller
{
    public function show(Request $request, Place $place, PlaceQueryService $queries): View
    {
        // DRAFT atau slug tak dikenal → 404; CLOSED → halaman "Tempat sudah tutup" agar tautan lama tetap informatif.
        abort_if($place->status === PlaceStatus::DRAFT, 404);

        if ($place->status === PlaceStatus::CLOSED) {
            return view('places.closed', ['place' => $place->load(['category', 'district'])]);
        }

        $user = $request->user();
        $place = $queries->detail($place);
        $order = $request->query('urut') === 'terbaru' ? 'terbaru' : 'helpful';
        $reviews = $queries->reviews($place, $order, $user);

        $ownership = $user ? $place->ownerships()->where('user_id', $user->id)->latest('id')->first() : null;

        return view('places.show', [
            'place' => $place,
            'reviews' => $reviews,
            'order' => $order,
            'status' => $place->openStatus(),
            'isFavorite' => $user ? $user->favoritePlaces()->whereKey($place->id)->exists() : false,
            'myReview' => $user ? $place->reviews()->where('user_id', $user->id)->with(['photos', 'suitabilities'])->first() : null,
            'isOwner' => $ownership?->status === OwnershipStatus::VERIFIED,
            'claim' => $ownership,
            'hasOpenReport' => $user ? $place->reports()->where('reporter_id', $user->id)->where('status', PlaceReportStatus::OPEN->value)->exists() : false,
            'reviewableByUser' => $user !== null,
            // Kabar Wargi yang menautkan tempat ini (3 terbaru) beserta jumlah seluruhnya.
            'kabar' => $place->posts()->published()->with(['photos', 'user:id,name,avatar_url,anonymized_at'])->latestFirst()->limit(3)->get(),
            'kabarTotal' => $place->posts()->published()->count(),
        ]);
    }

    /** JSON untuk tombol "Muat lagi": potongan HTML review berikutnya (cursor pagination). */
    public function reviews(Request $request, Place $place, PlaceQueryService $queries): JsonResponse
    {
        abort_unless($place->status === PlaceStatus::ACTIVE, 404);

        $order = $request->query('urut') === 'terbaru' ? 'terbaru' : 'helpful';
        $page = $queries->reviews($place, $order, $request->user());

        return response()->json([
            'html' => view('places.partials.reviews', ['reviews' => $page, 'place' => $place])->render(),
            'next' => $page->nextCursor()?->encode(),
            'urut' => $order,
        ]);
    }
}
