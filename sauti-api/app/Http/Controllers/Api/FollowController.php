<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Author;
use App\Models\Follow;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FollowController extends Controller
{
    /**
     * Follow a creator. Idempotent: repeating the request keeps one row and
     * one follower increment.
     */
    public function store(Request $request, Author $author): JsonResponse
    {
        $follow = Follow::firstOrCreate([
            'user_id' => $request->user()->id,
            'author_handle' => $author->handle,
        ]);

        if ($follow->wasRecentlyCreated) {
            $author->increment('followers');
        }

        return response()->json(['following' => true, 'followers' => $author->refresh()->followers]);
    }

    /**
     * Unfollow a creator.
     */
    public function destroy(Request $request, Author $author): JsonResponse
    {
        $removed = Follow::where('user_id', $request->user()->id)
            ->where('author_handle', $author->handle)
            ->delete();

        if ($removed > 0 && $author->followers > 0) {
            $author->decrement('followers');
        }

        return response()->json(['following' => false, 'followers' => $author->refresh()->followers]);
    }
}
