<?php

namespace App\Services;

use App\Enums\PlaceReportKind;
use App\Enums\PlaceReportStatus;
use App\Enums\PlaceStatus;
use App\Exceptions\DomainRuleException;
use App\Models\Place;
use App\Models\PlaceReport;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * FC-10A · FC-10C · laporan info tempat. Laporan tidak pernah mengubah data tempat secara otomatis
 * (keputusan desain 23); hanya keputusan Moderator/Admin yang mengubahnya.
 */
class PlaceReportService
{
    public function __construct(private AuditLogger $audit) {}

    public function report(Place $place, User $reporter, PlaceReportKind $kind, ?string $note): PlaceReport
    {
        try {
            return DB::transaction(fn () => PlaceReport::create([
                'place_id' => $place->id,
                'reporter_id' => $reporter->id,
                'kind' => $kind,
                'note' => $note,
                'status' => PlaceReportStatus::OPEN,
            ]));
        } catch (UniqueConstraintViolationException) {
            throw new DomainRuleException('Laporan Anda untuk tempat ini masih ditinjau Admin.');
        }
    }

    /**
     * Tutup permanen: Place CLOSED dan laporan RESOLVED; laporan OPEN lain untuk tempat yang sama ikut RESOLVED
     * karena diputus sekali. (Perbaikan data memakai PlaceInfoService::update dengan parameter $report.)
     */
    public function resolveAsClosed(PlaceReport $report, User $by): PlaceReport
    {
        return DB::transaction(function () use ($report, $by): PlaceReport {
            $report = $this->lockOpen($report);
            $place = Place::lockForUpdate()->findOrFail($report->place_id);

            if ($place->status !== PlaceStatus::CLOSED) {
                $from = $place->status;
                $place->forceFill(['status' => PlaceStatus::CLOSED])->save();
                $this->audit->log('place.status_changed', $place, ['from' => $from->value, 'to' => 'CLOSED', 'report_id' => $report->id], $by);
            }

            DB::table('place_reports')->where('place_id', $place->id)->where('status', PlaceReportStatus::OPEN->value)
                ->update(['status' => PlaceReportStatus::RESOLVED->value, 'handled_by' => $by->id, 'handled_at' => now()]);

            return $report->refresh();
        });
    }

    /** Tidak terbukti → DISMISSED. */
    public function dismiss(PlaceReport $report, User $by): PlaceReport
    {
        return DB::transaction(function () use ($report, $by): PlaceReport {
            $report = $this->lockOpen($report);
            $report->forceFill(['status' => PlaceReportStatus::DISMISSED, 'handled_by' => $by->id, 'handled_at' => now()])->save();
            $this->audit->log('place_report.dismissed', $report, ['place_id' => $report->place_id], $by);

            return $report;
        });
    }

    private function lockOpen(PlaceReport $report): PlaceReport
    {
        $report = PlaceReport::lockForUpdate()->findOrFail($report->id);
        if ($report->status !== PlaceReportStatus::OPEN) {
            throw new DomainRuleException('Laporan ini sudah diputus.');
        }

        return $report;
    }
}
