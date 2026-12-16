<?php

namespace App\Http\Controllers;

use App\Enums\ReportReason;
use App\Http\Requests\OwnerReportPostRequest;
use App\Http\Requests\ReportPostRequest;
use App\Models\Post;
use App\Models\PostComment;
use App\Services\PostService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

/** Kabar Wargi · pengguna melaporkan postingan atau komentar; Admin memutusnya di /moderasi/kabar. */
class PostReportController extends Controller
{
    public function store(ReportPostRequest $request, Post $post, PostService $posts): JsonResponse|RedirectResponse
    {
        $comment = $request->filled('comment_id')
            ? PostComment::where('post_id', $post->id)->findOrFail((int) $request->validated('comment_id'))
            : null;

        $posts->report($post, $comment, $request->user(), ReportReason::from($request->validated('reason')), $request->validated('note'));
        $message = 'Terima kasih. Laporan Anda sudah kami terima dan akan ditinjau Admin.';

        return $request->expectsJson() ? response()->json(['message' => $message], 201) : back()->with('status', $message);
    }

    /** Pemilik Tempat melaporkan postingan tentang tempatnya ke Admin; postingan tetap tayang sampai Admin memutus. */
    public function owner(OwnerReportPostRequest $request, Post $post, PostService $posts): JsonResponse|RedirectResponse
    {
        $posts->reportAsOwner($post, $request->user(), ReportReason::from($request->validated('reason')), $request->validated('note'));
        $message = 'Laporan terkirim ke Admin. Postingan tetap tayang sampai Admin menyetujui take down; pantau statusnya di menu Tempat saya.';

        return $request->expectsJson() ? response()->json(['message' => $message], 201) : back()->with('status', $message);
    }
}
