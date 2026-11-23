<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Admin · daftar jejak audit (hanya baca; tabelnya append-only). */
class AdminAuditLogController extends Controller
{
    public function index(Request $request): View
    {
        $action = trim($request->string('action')->toString());
        $subject = trim($request->string('subject')->toString());

        $logs = AuditLog::query()
            ->with('actor')
            ->when($action !== '', fn ($q) => $q->where('action', $action))
            ->when($subject !== '', fn ($q) => $q->where('subject_type', $subject))
            ->orderByDesc('id')
            ->paginate(30)
            ->withQueryString();

        return view('admin.audit.index', [
            'logs' => $logs,
            'actions' => AuditLog::query()->distinct()->orderBy('action')->pluck('action'),
            'subjects' => AuditLog::query()->distinct()->orderBy('subject_type')->pluck('subject_type'),
            'filters' => ['action' => $action, 'subject' => $subject],
        ]);
    }
}
