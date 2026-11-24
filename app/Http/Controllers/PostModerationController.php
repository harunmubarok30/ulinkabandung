<?php

namespace App\Http\Controllers;

use App\Enums\PostReportDecision;
use App\Enums\PostStatus;
use App\Http\Requests\ResolvePostReportRequest;
use App\Models\Post;
use App\Models\PostComment;
use App\Models\PostReport;
use App\Services\PostService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Admin · antrean laporan Kabar Wargi. Laporan dikelompokkan per sasaran (postingan atau komentar) sehingga
 * Admin cukup memutus sekali; postingan/komentar yang baru disembunyikan bisa ditayangkan kembali.
 */
class PostModerationController extends Controller
{
    public function index(): View
    {
        $open = PostReport::open()
            ->with(['post.user:id,name,anonymized_at', 'post.photos', 'post.category:id,name', 'post.place:id,name,slug', 'comment.user:id,name,anonymized_at', 'reporter:id,name'])
            ->orderBy('created_at')
            ->get()
            ->groupBy(fn (PostReport $r) => $r->post_id.':'.($r->comment_id ?? 0))
            // Laporan Pemilik Tempat (menunggu persetujuan take down) tampil paling atas.
            ->sortByDesc(fn ($reports) => $reports->contains('from_owner', true))
            ->values();

        return view('kabar.moderation', [
            'groups' => $open,
            'hiddenPosts' => Post::where('status', PostStatus::HIDDEN->value)->with(['user:id,name', 'hiddenBy:id,name', 'photos'])->orderByDesc('hidden_at')->limit(20)->get(),
            'hiddenComments' => PostComment::where('status', PostStatus::HIDDEN->value)->with(['user:id,name', 'hiddenBy:id,name', 'post:id,public_id'])->orderByDesc('hidden_at')->limit(20)->get(),
        ]);
    }

    public function resolve(ResolvePostReportRequest $request, PostReport $report, PostService $posts): RedirectResponse
    {
        $decision = PostReportDecision::from($request->validated('decision'));
        $fromOwner = PostReport::where('post_id', $report->post_id)
            ->when($report->comment_id === null, fn ($q) => $q->whereNull('comment_id'), fn ($q) => $q->where('comment_id', $report->comment_id))
            ->where('status', 'OPEN')->where('from_owner', true)->exists();
        $count = $posts->resolve($report, $decision, $request->user());

        return back()->with('status', match (true) {
            $decision === PostReportDecision::HIDDEN && $fromOwner => "Take down disetujui: postingan diturunkan dan Pemilik Tempat melihat statusnya; {$count} laporan ditutup.",
            $decision === PostReportDecision::HIDDEN => "Tulisan disembunyikan; {$count} laporan ditutup.",
            $fromOwner => "Laporan Pemilik Tempat ditolak: postingan tetap tayang; {$count} laporan ditutup.",
            default => "Laporan diabaikan; {$count} laporan ditutup.",
        });
    }

    public function hide(Request $request, Post $post, PostService $posts): RedirectResponse
    {
        $this->authorize('moderate', Post::class);
        $posts->hidePost($post, $request->user());

        return back()->with('status', 'Postingan disembunyikan dari linimasa.');
    }

    public function restore(Request $request, Post $post, PostService $posts): RedirectResponse
    {
        $this->authorize('moderate', Post::class);
        $posts->restore($post, $request->user());

        return back()->with('status', 'Postingan ditayangkan kembali.');
    }

    public function hideComment(Request $request, PostComment $comment, PostService $posts): RedirectResponse
    {
        $this->authorize('moderate', Post::class);
        $posts->hideComment($comment, $request->user());

        return back()->with('status', 'Komentar disembunyikan.');
    }

    public function restoreComment(Request $request, PostComment $comment, PostService $posts): RedirectResponse
    {
        $this->authorize('moderate', Post::class);
        $posts->restore($comment, $request->user());

        return back()->with('status', 'Komentar ditayangkan kembali.');
    }
}
