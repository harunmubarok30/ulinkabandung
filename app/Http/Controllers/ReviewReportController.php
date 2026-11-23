<?php

namespace App\Http\Controllers;

use App\Enums\ReportReason;
use App\Http\Requests\ReportReviewRequest;
use App\Models\Review;
use App\Services\ModerationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

/** FC-7A · menyimpan laporan atas sebuah review. */
class ReviewReportController extends Controller
{
    public function store(ReportReviewRequest $request, Review $review, ModerationService $moderation): JsonResponse|RedirectResponse
    {
        $this->authorize('report', $review);

        $moderation->report(
            $review,
            $request->user(),
            ReportReason::from($request->string('reason')->toString()),
            $request->filled('note') ? $request->string('note')->toString() : null,
        );

        $message = 'Terima kasih, laporan diterima.';

        return $request->expectsJson() ? response()->json(['message' => $message], 201) : back()->with('status', $message);
    }
}
