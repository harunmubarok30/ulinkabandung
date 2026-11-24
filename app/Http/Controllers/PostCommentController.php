<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePostCommentRequest;
use App\Models\Post;
use App\Models\PostComment;
use App\Services\PostService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Kabar Wargi · komentar. Permintaan JSON (dari kartu linimasa) mendapat potongan HTML komentar baru. */
class PostCommentController extends Controller
{
    public function store(StorePostCommentRequest $request, Post $post, PostService $posts): JsonResponse|RedirectResponse
    {
        $comment = $posts->comment($post, $request->user(), $request->validated('body'));

        if ($request->expectsJson()) {
            $comment->load('user:id,name,avatar_url,role,anonymized_at');

            return response()->json([
                'html' => view('kabar.partials.comment', ['comment' => $comment, 'post' => $post, 'compact' => true])->render(),
                'comments' => $post->publishedComments()->count(),
            ], 201);
        }

        return redirect()->to(route('posts.show', $post).'#komentar-'.$comment->id)->with('status', 'Komentar Anda sudah tayang.');
    }

    public function destroy(Request $request, PostComment $comment, PostService $posts): JsonResponse|RedirectResponse
    {
        $this->authorize('delete', $comment);
        $posts->deleteComment($comment, $request->user());

        return $request->expectsJson() ? response()->json(['deleted' => true]) : back()->with('status', 'Komentar sudah dihapus.');
    }
}
