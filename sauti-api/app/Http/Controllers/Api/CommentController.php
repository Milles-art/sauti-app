<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CommentController extends Controller
{
    /**
     * List a post's comments, oldest first, each with its author's name.
     */
    public function index(Request $request, Post $post): JsonResponse
    {
        $comments = Comment::where('post_id', $post->id)
            ->with('user')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        return response()->json(
            $comments->map(fn (Comment $comment) => $this->shape($comment))->values()
        );
    }

    /**
     * Add a comment to a post and bump its displayed count.
     */
    public function store(Request $request, Post $post): JsonResponse
    {
        $validated = $request->validate([
            'body' => ['required', 'string', 'max:1000'],
        ]);

        $comment = Comment::create([
            'user_id' => $request->user()->id,
            'post_id' => $post->id,
            'body' => $validated['body'],
        ]);

        $post->increment('comments');

        return response()->json([
            'comment' => $this->shape($comment->load('user')),
            'comments' => $post->refresh()->comments,
        ], 201);
    }

    /**
     * Delete your own comment; anyone else's is off limits.
     */
    public function destroy(Request $request, Comment $comment): JsonResponse
    {
        if ($comment->user_id !== $request->user()->id) {
            abort(403, 'You can only delete your own comments.');
        }

        $comment->delete();

        $post = $comment->post()->first();

        if ($post !== null && $post->comments > 0) {
            $post->decrement('comments');
        }

        return response()->json([
            'deleted' => true,
            'comments' => $post?->comments ?? 0,
        ]);
    }

    /**
     * @return array{id: int, post_id: string, body: string, created_at: string, author: array{id: int, name: string}}
     */
    private function shape(Comment $comment): array
    {
        return [
            'id' => $comment->id,
            'post_id' => $comment->post_id,
            'body' => $comment->body,
            'created_at' => $comment->created_at->toIso8601String(),
            'author' => $this->author($comment->user),
        ];
    }

    /**
     * @return array{id: int, name: string}
     */
    private function author(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
        ];
    }
}
