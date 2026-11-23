<?php

namespace App\Http\Controllers;

use App\Enums\OwnershipStatus;
use App\Enums\PlaceReportStatus;
use App\Enums\SubmissionStatus;
use App\Http\Requests\DecideItemRequest;
use App\Http\Requests\UpdatePlaceInfoRequest;
use App\Models\PlaceOwnership;
use App\Models\PlaceReport;
use App\Models\PlaceSubmission;
use App\Services\GeoService;
use App\Services\PlaceInfoService;
use App\Services\PlaceReportService;
use App\Services\PlaceSubmissionService;
use App\Support\PlaceEditorView;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** FC-10B · FC-10C · antrean tempat khusus ADMIN: usulan tempat baru, laporan info, dan klaim pemilik. */
class PlaceQueueController extends Controller
{
    public function index(Request $request, GeoService $geo): View
    {
        $me = $request->user()->id;
        $sole = $request->user()->isSoleReviewer(); // peninjau tunggal boleh melihat dan memutus miliknya sendiri

        $submissions = PlaceSubmission::where('status', SubmissionStatus::PENDING->value)
            ->when(! $sole, fn ($w) => $w->where('submitted_by', '!=', $me))
            ->with(['submitter', 'category', 'district'])
            ->selectRaw('place_submissions.*, ST_Y(location::geometry) AS lat, ST_X(location::geometry) AS lng')
            ->oldest('created_at')->get();
        foreach ($submissions as $s) {
            $s->candidates = $geo->findDuplicates($s->name, (float) $s->lat, (float) $s->lng, $s->id);
        }

        return view('queue.index', [
            'submissions' => $submissions,
            'reports' => PlaceReport::where('status', PlaceReportStatus::OPEN->value)
                ->when(! $sole, fn ($w) => $w->where('reporter_id', '!=', $me))->with(['place', 'reporter'])->oldest('created_at')->get(),
            'claims' => PlaceOwnership::where('status', OwnershipStatus::PENDING->value)
                ->when(! $sole, fn ($w) => $w->where('user_id', '!=', $me))->with(['place', 'user'])->oldest('created_at')->get(),
        ]);
    }

    public function decideSubmission(DecideItemRequest $request, PlaceSubmission $submission, PlaceSubmissionService $service): RedirectResponse
    {
        $this->authorize('decide', $submission);

        if ($request->string('decision')->toString() === 'approve') {
            $place = $service->approve($submission, $request->user());

            return back()->with('status', "Usulan disetujui: {$place->name} kini tayang.");
        }

        $service->reject(
            $submission,
            $request->user(),
            $request->string('note')->toString(),
            $request->filled('duplicate_of') ? $request->integer('duplicate_of') : null,
        );

        return back()->with('status', 'Usulan ditolak.');
    }

    public function resolveReport(DecideItemRequest $request, PlaceReport $report, PlaceReportService $service): RedirectResponse
    {
        $this->authorize('decideReport', $report);

        match ($request->string('decision')->toString()) {
            'close' => $service->resolveAsClosed($report, $request->user()),
            default => $service->dismiss($report, $request->user()),
        };

        return back()->with('status', 'Laporan diputus.');
    }

    /** "Perbaiki data": editor yang sama dengan pemilik (FC-8 mode moderator). */
    public function editFix(PlaceReport $report): View
    {
        $this->authorize('decideReport', $report);

        $place = $report->place;

        return view('places.edit', PlaceEditorView::make(
            $place,
            route('queue.reports.fix.update', $report),
            'PUT',
            'Perbaiki data: '.$place->name,
            route('queue.index'),
            $report,
            'Simpan dan selesaikan laporan',
        ));
    }

    public function fixReport(UpdatePlaceInfoRequest $request, PlaceReport $report, PlaceInfoService $service): RedirectResponse
    {
        $this->authorize('decideReport', $report);

        $service->update($report->place, $request->toData(), $request->user(), $report);

        return redirect()->route('queue.index')->with('status', 'Data tempat diperbaiki dan laporan diselesaikan.');
    }

    public function verifyClaim(DecideItemRequest $request, PlaceOwnership $ownership, PlaceInfoService $service): RedirectResponse
    {
        $this->authorize('verifyClaim', $ownership);

        $service->verifyClaim($ownership, $request->user(), $request->string('decision')->toString() === 'valid');

        return back()->with('status', 'Klaim diputus.');
    }

    /** Bukti kepemilikan hanya dapat dibuka ADMIN, dialirkan dari storage privat. */
    public function evidence(string $kind, int $id): Response
    {
        $path = match ($kind) {
            'klaim' => PlaceOwnership::findOrFail($id)->evidence_path,
            'usulan' => PlaceSubmission::findOrFail($id)->evidence_path,
            default => abort(404),
        };
        abort_if($path === null, 404);

        $disk = Storage::disk(config('ulinkabandung.evidence_disk'));
        abort_unless($disk->exists($path), 404);

        return $disk->response($path, null, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
