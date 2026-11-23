<?php

namespace App\Http\Controllers;

use App\Enums\PlaceStatus;
use App\Models\Collection;
use App\Models\Place;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** FC-3D · favorit pribadi (tanpa service: tidak ada aturan bisnis selain login). */
class FavoriteController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $tab = $request->query('tab') === 'koleksi' ? 'koleksi' : 'semua';

        $places = $user->favoritePlaces()
            ->where('places.status', '!=', PlaceStatus::DRAFT->value)
            ->withCoordinates()
            ->with(['category', 'district', 'openingHours', 'price', 'coverPhoto'])
            ->orderByDesc('favorites.created_at')
            ->paginate(12)
            ->withQueryString();

        $collections = Collection::where('user_id', $user->id)->withCount('places')->orderBy('name')->get();

        return view('places.favorites', ['places' => $places, 'tab' => $tab, 'collections' => $collections]);
    }

    /** Simpan bila belum ada, hapus bila sudah ada. INSERT … ON CONFLICT DO NOTHING membuat ketukan ganda aman. */
    public function toggle(Request $request, Place $place): JsonResponse|RedirectResponse
    {
        abort_unless($place->status === PlaceStatus::ACTIVE, 404);

        $userId = $request->user()->id;
        $inserted = DB::table('favorites')->insertOrIgnore(['user_id' => $userId, 'place_id' => $place->id]);
        if ($inserted === 0) {
            DB::table('favorites')->where('user_id', $userId)->where('place_id', $place->id)->delete();
        }
        $favorited = $inserted > 0;

        if ($request->expectsJson()) {
            return response()->json(['favorited' => $favorited]);
        }

        return back()->with('status', $favorited ? 'Disimpan ke favorit.' : 'Dihapus dari favorit.');
    }
}
