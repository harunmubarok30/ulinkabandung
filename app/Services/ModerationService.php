<?php

namespace App\Services;

use App\Enums\CaseStatus;
use App\Enums\ModerationDecision;
use App\Enums\ReportReason;
use App\Enums\ReviewStatus;
use App\Exceptions\DomainRuleException;
use App\Models\ModerationCase;
use App\Models\Review;
use App\Models\ReviewReport;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/** FC-7A · FC-7B · laporan, pembukaan kasus, keputusan, dan penandaan kasus yang melewati tenggat. */
class ModerationService
{
    public function __construct(private PlaceAggregateService $aggregates, private AuditLogger $audit) {}

    /**
     * Menyimpan laporan. Yang dihitung untuk membuka kasus hanya laporan yang belum terikat kasus
     * (case_id NULL, satu per pelapor); penautan case_id berjalan dalam transaksi yang sama (keputusan 35).
     */
    public function report(Review $review, User $reporter, ReportReason $reason, ?string $note): ReviewReport
    {
        try {
            return DB::transaction(function () use ($review, $reporter, $reason, $note): ReviewReport {
                // Mengunci baris review membuat dua laporan serentak berurutan, sehingga tidak ada dua kasus terbuka.
                $locked = Review::lockForUpdate()->findOrFail($review->id);

                $report = ReviewReport::create([
                    'review_id' => $locked->id,
                    'reporter_id' => $reporter->id,
                    'reason' => $reason,
                    'note' => $note,
                ]);

                $open = ModerationCase::where('review_id', $locked->id)->where('status', CaseStatus::OPEN->value)->first();
                if ($open) {
                    $report->forceFill(['case_id' => $open->id])->save();

                    // Kasus dari pemilik membiarkan review tayang; laporan pengunjung yang mencapai ambang tetap menyembunyikannya.
                    $visitorReports = DB::table('review_reports')->where('case_id', $open->id)
                        ->when($open->owner_reporter_id, fn ($q, $ownerId) => $q->where('reporter_id', '!=', $ownerId))->count();
                    if ($open->isOwnerReport() && $locked->status === ReviewStatus::PUBLISHED && $visitorReports >= config('ulinkabandung.moderation.report_threshold')) {
                        $locked->forceFill(['status' => ReviewStatus::UNDER_MODERATION])->save();
                        $this->aggregates->refresh($locked->place_id);
                    }

                    return $report;
                }

                $pending = DB::table('review_reports')->where('review_id', $locked->id)->whereNull('case_id')->count();
                if ($pending >= config('ulinkabandung.moderation.report_threshold')) {
                    $case = ModerationCase::create([
                        'review_id' => $locked->id,
                        'status' => CaseStatus::OPEN,
                        'opened_at' => now(),
                        'due_at' => now()->addHours(config('ulinkabandung.moderation.sla_hours')),
                    ]);
                    DB::table('review_reports')->where('review_id', $locked->id)->whereNull('case_id')->update(['case_id' => $case->id]);

                    if ($locked->status === ReviewStatus::PUBLISHED) {
                        $locked->forceFill(['status' => ReviewStatus::UNDER_MODERATION])->save();
                        $this->aggregates->refresh($locked->place_id);
                    }
                    $this->audit->log('case.opened', $case, ['review_id' => $locked->id, 'reports' => $pending], null);
                }

                return $report->refresh();
            });
        } catch (UniqueConstraintViolationException) {
            throw new DomainRuleException('Anda sudah pernah melaporkan review ini.');
        }
    }

    /**
     * Pemilik Tempat melaporkan review di tempatnya ke Admin: langsung membuka kasus (tanpa menunggu ambang
     * laporan pengunjung) yang hanya diputus Admin. Review tetap tayang selama ditinjau agar pemilik tidak bisa
     * menyembunyikan review hanya dengan melapor. Bila kasus dari pengunjung sedang terbuka, kasus itu dinaikkan ke Admin.
     */
    public function reportByOwner(Review $review, User $owner, ReportReason $reason, string $note): ModerationCase
    {
        return DB::transaction(function () use ($review, $owner, $reason, $note): ModerationCase {
            $locked = Review::lockForUpdate()->findOrFail($review->id);
            if ($locked->status === ReviewStatus::HIDDEN) {
                throw new DomainRuleException('Review ini sudah disembunyikan, jadi tidak perlu dilaporkan lagi.');
            }

            $case = ModerationCase::where('review_id', $locked->id)->where('status', CaseStatus::OPEN->value)->lockForUpdate()->first();
            if ($case?->isOwnerReport()) {
                throw new DomainRuleException('Review ini sudah Anda laporkan ke Admin dan sedang ditinjau.');
            }

            $case ??= ModerationCase::create([
                'review_id' => $locked->id,
                'status' => CaseStatus::OPEN,
                'opened_at' => now(),
                'due_at' => now()->addHours(config('ulinkabandung.moderation.sla_hours')),
            ]);
            $case->forceFill(['owner_reporter_id' => $owner->id])->save();

            // Satu laporan per orang per review: laporan lama pemilik (bila ada) dipakai ulang dan diperbarui.
            $report = ReviewReport::firstOrNew(['review_id' => $locked->id, 'reporter_id' => $owner->id]);
            $report->forceFill(['reason' => $reason, 'note' => $note, 'case_id' => $case->id])->save();

            $this->audit->log('case.owner_reported', $case, ['review_id' => $locked->id, 'reason' => $reason->value], $owner);

            return $case;
        });
    }

    /** Menutup kasus: RESTORE → review tayang lagi (PUBLISHED); TAKEDOWN → review HIDDEN. Rating dan chip dihitung ulang. */
    public function resolve(ModerationCase $case, User $moderator, ModerationDecision $decision): ModerationCase
    {
        return DB::transaction(function () use ($case, $moderator, $decision): ModerationCase {
            $case = ModerationCase::lockForUpdate()->findOrFail($case->id);
            if ($case->status !== CaseStatus::OPEN) {
                throw new DomainRuleException('Kasus ini sudah diputus.');
            }

            $review = Review::lockForUpdate()->findOrFail($case->review_id);
            if ($review->user_id === $moderator->id && ! $moderator->isSoleReviewer()) {
                throw new DomainRuleException('Anda tidak dapat memutus kasus atas review Anda sendiri.');
            }

            $case->forceFill([
                'status' => CaseStatus::RESOLVED,
                'decision' => $decision,
                'moderator_id' => $moderator->id,
                'resolved_at' => now(),
            ])->save();

            $review->forceFill([
                'status' => $decision === ModerationDecision::RESTORE ? ReviewStatus::PUBLISHED : ReviewStatus::HIDDEN,
            ])->save();

            $this->aggregates->refresh($review->place_id);
            $this->audit->log('case.resolved', $case, ['decision' => $decision->value, 'review_id' => $review->id], $moderator);

            return $case;
        });
    }

    /** Dipanggil job terjadwal: menandai kasus OPEN yang melewati tenggat (sekali per kasus). */
    public function flagOverdue(): int
    {
        return DB::table('moderation_cases')
            ->where('status', CaseStatus::OPEN->value)
            ->where('due_at', '<', now())
            ->whereNull('escalated_at')
            ->update(['escalated_at' => now(), 'updated_at' => now()]);
    }
}
