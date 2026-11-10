<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Like;
use App\Models\Post;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LikeController extends Controller
{
    /**
     * Like a post. Idempotent: repeating the request keeps one row and one
     * increment.
     */
    public function store(Request $request, Post $post): JsonResponse
    {
        $like = Like::firstOrCreate([
            'user_id' => $request->user()->id,
            'post_id' => $post->id,
        ]);

        if ($like->wasRecentlyCreated) {
            $post->increment('likes');
        }

        return response()->json(['liked' => true, 'likes' => $post->refresh()->likes]);
    }

    /**
     * Remove the authenticated user's like from a post.
     */
    public function destroy(Request $request, Post $post): JsonResponse
    {
        $removed = Like::where('user_id', $request->user()->id)
            ->where('post_id', $post->id)
            ->delete();

        if ($removed > 0 && $post->likes > 0) {
            $post->decrement('likes');
        }

        return response()->json(['liked' => false, 'likes' => $post->refresh()->likes]);
    }
}
