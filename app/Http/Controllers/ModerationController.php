<?php

namespace App\Http\Controllers;

use App\Enums\CaseStatus;
use App\Enums\ModerationDecision;
use App\Enums\OwnershipStatus;
use App\Http\Requests\ResolveCaseRequest;
use App\Models\ModerationCase;
use App\Services\ModerationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** FC-7B · antrean kasus review dan keputusan: Admin melihat semua, Pemilik Tempat hanya tempat yang ia kelola. */
class ModerationController extends Controller
{
    public function index(Request $request): View
    {
        // Kasus atas review milik orang lain (milik sendiri hanya bila tidak ada peninjau lain), dari tenggat terdekat (indeks parsial due_at WHERE OPEN).
        $cases = ModerationCase::query()
            ->where('status', CaseStatus::OPEN->value)
            ->whereHas('review', fn ($q) => $request->user()->isSoleReviewer() ? $q : $q->where('user_id', '!=', $request->user()->id))
            ->when(! $request->user()->isAdmin(), fn ($q) => $q->whereNull('owner_reporter_id')
                ->whereHas('review.place.ownerships', fn ($o) => $o
                    ->where('user_id', $request->user()->id)->where('status', OwnershipStatus::VERIFIED->value)))
            ->with(['review.user', 'review.photos', 'review.place', 'reports', 'ownerReporter'])
            ->orderBy('due_at')
            ->get();

        return view('moderation.index', ['cases' => $cases]);
    }

    public function resolve(ResolveCaseRequest $request, ModerationCase $moderationCase, ModerationService $moderation): RedirectResponse
    {
        $this->authorize('resolve', $moderationCase);
        $this->authorize('moderate', $moderationCase->review);

        $moderation->resolve(
            $moderationCase,
            $request->user(),
            ModerationDecision::from($request->string('decision')->toString()),
        );

        return back()->with('status', 'Kasus diputus.');
    }
}
