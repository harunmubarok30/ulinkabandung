<?php

namespace App\Http\Controllers;

use App\Enums\PlaceReportKind;
use App\Enums\PlaceStatus;
use App\Http\Requests\ReportPlaceRequest;
use App\Models\Place;
use App\Services\PlaceReportService;
use Illuminate\Http\RedirectResponse;

/** FC-10A · menyimpan laporan info tempat (info salah atau tempat tutup). */
class PlaceReportController extends Controller
{
    public function store(ReportPlaceRequest $request, Place $place, PlaceReportService $reports): RedirectResponse
    {
        abort_unless($place->status === PlaceStatus::ACTIVE, 404);
        $this->authorize('report', $place);

        $reports->report(
            $place,
            $request->user(),
            PlaceReportKind::from($request->string('kind')->toString()),
            $request->filled('note') ? $request->string('note')->toString() : null,
        );

        return redirect()->route('places.show', $place)->with('status', 'Terima kasih. Laporan Anda akan ditinjau Admin dalam 3 hari.');
    }
}
