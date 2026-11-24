<?php

namespace App\Models;

use App\Enums\CaseStatus;
use App\Enums\PostReportDecision;
use App\Enums\ReportReason;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Laporan atas postingan (comment_id NULL) atau atas satu komentarnya. Diputus Admin. from_owner = laporan Pemilik Tempat (menunggu take down). */
#[Fillable(['post_id', 'comment_id', 'reporter_id', 'reason', 'note', 'from_owner', 'status', 'decision', 'resolved_by', 'resolved_at'])]
class PostReport extends Model
{
    public const UPDATED_AT = null;

    public const REASONS = ['SPAM' => 'Spam atau promosi', 'SARA' => 'SARA, kasar, atau menghina', 'FAKE' => 'Informasi palsu', 'OTHER' => 'Lainnya'];

    protected function casts(): array
    {
        return [
            'reason' => ReportReason::class,
            'status' => CaseStatus::class,
            'decision' => PostReportDecision::class,
            'resolved_at' => 'datetime',
            'from_owner' => 'boolean',
        ];
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    public function comment(): BelongsTo
    {
        return $this->belongsTo(PostComment::class, 'comment_id');
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    #[Scope]
    protected function open(Builder $query): Builder
    {
        return $query->where('post_reports.status', CaseStatus::OPEN->value);
    }
}
