<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Author;
use App\Models\Follow;
use App\Models\Like;
use App\Models\Post;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthorController extends Controller
{
    /**
     * List every creator, flagged with `following` for the requester.
     */
    public function index(Request $request): JsonResponse
    {
        return response()->json(
            $this->withFollowing($request, Author::orderBy('name')->get())
        );
    }

    /**
     * Show a single creator profile, flagged with `following` when the
     * requester is authenticated.
     */
    public function show(Request $request, Author $author): JsonResponse
    {
        return response()->json($this->withFollowing($request, collect([$author]))[0]);
    }

    /**
     * List the posts authored by one creator, newest first.
     */
    public function posts(Request $request, Author $author): JsonResponse
    {
        $posts = $author->posts()->with('author')->orderByDesc('date')->get();
        $likedIds = $this->likedPostIds($request, $posts->pluck('id'));

        return response()->json(
            $posts->map(function (Post $post) use ($likedIds) {
                $data = $post->toArray();
                $data['liked'] = $likedIds->contains($post->id);

                return $data;
            })->all()
        );
    }

    /**
     * Add a `following` flag per author for the authenticated requester.
     *
     * @param  \Illuminate\Support\Collection<int, Author>  $authors
     * @return \Illuminate\Support\Collection<int, Author>
     */
    private function withFollowing(Request $request, $authors)
    {
        $user = $request->user('sanctum');

        $following = $user === null || $authors->isEmpty()
            ? collect()
            : Follow::where('user_id', $user->id)
                ->whereIn('author_handle', $authors->pluck('handle'))
                ->pluck('author_handle');

        return $authors->map(function (Author $author) use ($following) {
            $author->setAttribute('following', $following->contains($author->handle));

            return $author;
        });
    }

    /**
     * The post ids the requester has liked. Empty when signed out.
     *
     * @param  \Illuminate\Support\Collection<int, string>  $postIds
     * @return \Illuminate\Support\Collection<int, string>
     */
    private function likedPostIds(Request $request, $postIds)
    {
        $user = $request->user('sanctum');

        if ($user === null || $postIds->isEmpty()) {
            return collect();
        }

        return Like::where('user_id', $user->id)
            ->whereIn('post_id', $postIds)
            ->pluck('post_id');
    }
}
