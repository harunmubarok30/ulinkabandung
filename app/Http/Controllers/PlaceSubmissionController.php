<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePlaceSubmissionRequest;
use App\Models\Category;
use App\Models\Facility;
use App\Models\PlaceSubmission;
use App\Services\GeoService;
use App\Services\PlaceSubmissionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** FC-9 · usulkan tempat baru: formulir + peta, cek duplikat, kirim, dan "Usulan Saya". */
class PlaceSubmissionController extends Controller
{
    public function create(Request $request): View
    {
        $this->authorize('create', PlaceSubmission::class);

        return view('submissions.create', [
            'categories' => Category::orderBy('id')->get(),
            'facilities' => Facility::orderBy('id')->get(),
            'lat' => config('ulinkabandung.city_center.lat'),
            'lng' => config('ulinkabandung.city_center.lng'),
            'prefillName' => trim($request->string('nama')->toString()),
        ]);
    }

    /** JSON kandidat duplikat dan kecamatan saat pin atau nama berubah (FC-9A langkah 5, FC-9B langkah 1). */
    public function duplicates(Request $request, GeoService $geo, PlaceSubmissionService $service): JsonResponse
    {
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:150'],
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
        ]);

        $coverage = $geo->coverageAt((float) $data['lat'], (float) $data['lng']);
        $name = trim((string) ($data['name'] ?? ''));

        return response()->json([
            // in_city: boleh diusulkan (kecamatan asli atau zona sekitar). zone: inside | nearby | far.
            'in_city' => $coverage['status'] !== 'far',
            'zone' => $coverage['status'],
            'district' => $coverage['district'],
            'distance_km' => $coverage['distance_km'],
            'message' => $coverage['message'],
            'candidates' => strlen($name) >= 3 ? array_map(fn ($c) => $c + [
                'url' => $c['slug'] ? route('places.show', $c['slug']) : null,
            ], $service->findDuplicates($name, (float) $data['lat'], (float) $data['lng'])) : [],
        ]);
    }

    public function store(StorePlaceSubmissionRequest $request, PlaceSubmissionService $service): JsonResponse|RedirectResponse
    {
        $this->authorize('create', PlaceSubmission::class);

        $data = $request->toData();
        $service->submit($request->user(), $data);

        $message = $data->reviewRating !== null
            ? 'Usulan dan review Anda terkirim. Keduanya tayang setelah Admin menyetujui usulan (target 3 hari); pantau statusnya di halaman Usulan Saya.'
            : 'Usulan terkirim. Admin akan meninjaunya dalam 3 hari; pantau statusnya di halaman Usulan Saya.';

        return $request->expectsJson()
            ? response()->json(['message' => $message, 'redirect' => route('submissions.index')], 201)
            : redirect()->route('submissions.index')->with('status', $message);
    }

    public function index(Request $request): View
    {
        return view('submissions.index', [
            'submissions' => PlaceSubmission::where('submitted_by', $request->user()->id)
                ->with(['category', 'district', 'place'])->latest('id')->paginate(15),
        ]);
    }
}
