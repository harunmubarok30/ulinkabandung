<?php

namespace App\Http\Controllers;

use App\Http\Requests\NearbyPlacesRequest;
use App\Models\Category;
use App\Services\GeoService;
use App\Services\PlaceQueryService;
use Illuminate\View\View;

/**
 * Terdekat (Near Me): rekomendasi tempat di sekitar pengguna. Syaratnya izin lokasi peramban; tanpa izin
 * halaman hanya menjelaskan dan meminta izin, tidak menampilkan tempat apa pun.
 */
class NearbyPlaceController extends Controller
{
    public function __invoke(NearbyPlacesRequest $request, PlaceQueryService $places, GeoService $geo): View
    {
        $view = [
            'categories' => Category::orderBy('id')->get(),
            'radii' => config('ulinkabandung.nearby_page_radii_m'),
            'radius' => $request->radiusMeters(),
            'category' => $request->validated('category'),
            'openNow' => (bool) $request->validated('open_now'),
            'hasLocation' => $request->hasLocation(),
            'lat' => null,
            'lng' => null,
            'results' => null,
            'outsideMessage' => null,
        ];

        if (! $request->hasLocation()) {
            return view('places.nearby', $view);
        }

        // Pembulatan 5 desimal (≈ 1 m) cukup untuk jarak dan tidak menyimpan lebih presisi dari yang perlu.
        $lat = round($request->latitude(), 5);
        $lng = round($request->longitude(), 5);
        $coverage = $geo->coverageAt($lat, $lng);

        return view('places.nearby', array_merge($view, [
            'lat' => $lat,
            'lng' => $lng,
            'results' => $places->nearest($lat, $lng, $view['radius'], $view['category'], $view['openNow']),
            'outsideMessage' => $coverage['status'] === 'far' ? $coverage['message'] : null,
        ]));
    }
}
