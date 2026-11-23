<?php

namespace App\Http\Controllers\Admin;

use App\Enums\CaseStatus;
use App\Enums\OwnershipStatus;
use App\Enums\PlaceReportStatus;
use App\Enums\PlaceStatus;
use App\Enums\SubmissionStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\ModerationCase;
use App\Models\Place;
use App\Models\PlaceOwnership;
use App\Models\PlaceReport;
use App\Models\PlaceSubmission;
use App\Models\Review;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Admin · ringkasan angka dan pekerjaan yang menunggu. */
class AdminDashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $me = $request->user();
        $sole = $me->isSoleReviewer();
        $users = User::whereNull('anonymized_at')->selectRaw('role, count(*) as total')->groupBy('role')->pluck('total', 'role');
        $places = Place::selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return view('admin.dashboard', [
            'userCounts' => collect(UserRole::cases())->mapWithKeys(fn (UserRole $r) => [$r->value => (int) ($users[$r->value] ?? 0)]),
            'placeCounts' => collect(PlaceStatus::cases())->mapWithKeys(fn (PlaceStatus $s) => [$s->value => (int) ($places[$s->value] ?? 0)]),
            'reviewCount' => Review::count(),
            // Angka sama dengan isi antrean: item milik sendiri tidak ikut (tidak bisa diputus sendiri) dan dihitung terpisah.
            'pending' => [
                $this->tile('Usulan tempat menunggu', PlaceSubmission::where('status', SubmissionStatus::PENDING->value), 'submitted_by', $me->id, $sole, route('queue.index')),
                $this->tile('Laporan info terbuka', PlaceReport::where('status', PlaceReportStatus::OPEN->value), 'reporter_id', $me->id, $sole, route('queue.index')),
                $this->tile('Klaim pemilik menunggu', PlaceOwnership::where('status', OwnershipStatus::PENDING->value), 'user_id', $me->id, $sole, route('queue.index')),
                $this->tile('Kasus moderasi terbuka', ModerationCase::where('status', CaseStatus::OPEN->value), 'user_id', $me->id, $sole, route('moderation.index'), 'review'),
            ],
            'noOtherReviewer' => $sole,
            'recentLogs' => AuditLog::with('actor')->orderByDesc('id')->limit(8)->get(),
        ]);
    }

    /**
     * Satu kotak "Menunggu tindakan". total = yang dapat ditindak pengguna ini; own = milik sendiri yang menunggu
     * peninjau lain (0 bila pengguna satu-satunya peninjau, karena boleh memutus miliknya sendiri).
     *
     * @return array{label: string, total: int, own: int, url: string}
     */
    private function tile(string $label, $query, string $ownerColumn, int $me, bool $sole, string $url, ?string $viaRelation = null): array
    {
        $owned = fn ($q) => $viaRelation === null ? $q->where($ownerColumn, $me) : $q->whereHas($viaRelation, fn ($w) => $w->where($ownerColumn, $me));
        $own = $sole ? 0 : $owned(clone $query)->count();
        $total = $sole ? $query->count() : $query->count() - $own;

        return ['label' => $label, 'total' => $total, 'own' => $own, 'url' => $url];
    }
}
