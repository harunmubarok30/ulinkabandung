<?php

namespace App\Http\Controllers;

use App\Http\Requests\OwnerReportReviewRequest;
use App\Models\Review;
use App\Services\ModerationService;
use Illuminate\Http\RedirectResponse;

/** Pemilik Tempat melaporkan review yang tidak sesuai di tempatnya ke Admin. */
class OwnerReviewReportController extends Controller
{
    public function __invoke(OwnerReportReviewRequest $request, Review $review, ModerationService $moderation): RedirectResponse
    {
        $this->authorize('reportToAdmin', $review);

        $moderation->reportByOwner($review, $request->user(), $request->reason(), $request->note());

        return back()->with('status', 'Review dilaporkan ke Admin. Review tetap tayang sampai Admin memutuskan (target 24 jam).');
    }
}
