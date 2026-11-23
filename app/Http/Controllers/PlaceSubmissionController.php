<?php

namespace App\Http\Controllers;

use App\Enums\SubmissionStatus;
use App\Http\Requests\StorePlaceSubmissionRequest;
use App\Models\Category;
use App\Models\Facility;
use App\Models\PlaceSubmission;
use App\Services\ContributionService;
use App\Services\GeoService;
use App\Services\PlaceSubmissionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
        $submission = $service->submit($request->user(), $data);

        $message = $data->reviewRating !== null
            ? 'Usulan dan review Anda terkirim. Keduanya tayang setelah Admin menyetujui usulan (target 3 hari); pantau statusnya di halaman Usulan Saya.'
            : 'Usulan terkirim. Admin akan meninjaunya dalam 3 hari; pantau statusnya di halaman Usulan Saya.';

        return $request->expectsJson()
            ? response()->json(['message' => $message, 'redirect' => route('submissions.sent', $submission)], 201)
            : redirect()->route('submissions.sent', $submission)->with('status', $message);
    }

    /** Halaman konfirmasi setelah usulan terkirim: jalur tinjauan, ringkasan data, dan statistik usulan milik pengirim. */
    public function sent(Request $request, PlaceSubmission $submission, ContributionService $contribution): View
    {
        abort_unless($submission->submitted_by === $request->user()->id, 404);
        $submission->load(['category', 'district', 'place']);

        $pin = DB::selectOne('SELECT ST_Y(location::geometry) AS lat, ST_X(location::geometry) AS lng FROM place_submissions WHERE id = ?', [$submission->id]);
        $facilityNames = Facility::whereIn('code', $submission->facility_codes ?? [])->orderBy('id')->pluck('name')->all();
        $mine = PlaceSubmission::where('submitted_by', $request->user()->id);

        return view('submissions.sent', [
            'submission' => $submission,
            'pin' => $pin,
            'facilities' => $facilityNames,
            'contribution' => $contribution->summary($request->user()),
            'stats' => [
                'pending' => (clone $mine)->where('status', SubmissionStatus::PENDING->value)->count(),
                'approved' => (clone $mine)->where('status', SubmissionStatus::APPROVED->value)->count(),
                'avg_hours' => ($h = (clone $mine)->whereNotNull('reviewed_at')->avg(DB::raw('EXTRACT(EPOCH FROM (reviewed_at - created_at)) / 3600'))) !== null ? (int) round($h) : null,
            ],
        ]);
    }

    public function index(Request $request): View
    {
        $user = $request->user();
        // Waktu kunjungan sebelumnya dipakai untuk menandai keputusan yang "Baru", lalu pemberitahuan dianggap sudah dibaca.
        $seenBefore = $user->submissions_seen_at;
        $user->forceFill(['submissions_seen_at' => now()])->saveQuietly();

        return view('submissions.index', [
            'submissions' => PlaceSubmission::where('submitted_by', $user->id)
                ->with(['category', 'district', 'place'])->latest('id')->paginate(15),
            'seenBefore' => $seenBefore,
        ]);
    }
}
