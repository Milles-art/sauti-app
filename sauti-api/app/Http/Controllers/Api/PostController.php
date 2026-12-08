<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Author;
use App\Models\Like;
use App\Models\Post;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class PostController extends Controller
{
    /**
     * Publish a post as the signed-in user. The user's creator profile is
     * created lazily on the first post, so registering alone never leaves
     * an empty profile behind.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
            'kind' => ['required', Rule::in(['text', 'image', 'audio', 'video'])],
            'category' => ['nullable', 'string', 'exists:categories,name'],
            'title' => ['nullable', 'string', 'max:200'],
            'tags' => ['nullable', 'array', 'max:6'],
            'tags.*' => ['string', 'max:30'],
            'media' => [
                Rule::requiredIf(fn () => $request->input('kind') !== 'text'),
                'nullable',
                'string',
                'max:1000',
                $this->hostedUrl('media'),
            ],
            'poster' => ['nullable', 'string', 'max:1000', $this->hostedUrl('poster')],
        ]);

        $author = $this->authorFor($request->user());

        $post = Post::create([
            'id' => $this->newPostId(),
            'handle' => $author->handle,
            'date' => now(),
            'category' => $validated['category'] ?? null,
            'body' => $validated['body'],
            'kind' => $validated['kind'],
            'title' => $validated['title'] ?? null,
            'tags' => $this->normalizeTags($validated['tags'] ?? []),
            'media' => $validated['media'] ?? null,
            'poster' => $validated['poster'] ?? null,
        ]);

        // refresh() pulls the DB-side defaults (likes/comments/reposts are
        // columns the insert did not set) before shaping the response.
        $post->refresh()->load('author');

        return response()->json($this->shape(collect([$post]), $request)[0], 201);
    }

    /**
     * List posts, optionally filtered by category and free-text search.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Post::with('author')->orderByDesc('date');

        if ($category = $request->query('category')) {
            $query->where('category', $category);
        }

        // Hashtag chips. Tags are stored as a JSON array of bare words, so a
        // case-insensitive match on the stored text covers both "#x" and "x".
        if ($tag = mb_strtolower(ltrim(trim((string) $request->query('tag')), '#'))) {
            $query->whereRaw('LOWER(COALESCE(tags, \'\')) LIKE ?', ['%'.strtolower($tag).'%']);
        }

        if ($search = mb_strtolower(ltrim(trim((string) $request->query('q')), '#'))) {
            $query->where(function ($builder) use ($search) {
                $builder
                    ->whereRaw('LOWER(body) LIKE ?', ["%{$search}%"])
                    ->orWhereRaw('LOWER(COALESCE(title, \'\')) LIKE ?', ["%{$search}%"])
                    ->orWhereRaw('LOWER(handle) LIKE ?', ["%{$search}%"])
                    ->orWhereRaw('LOWER(COALESCE(category, \'\')) LIKE ?', ["%{$search}%"])
                    ->orWhereRaw('LOWER(COALESCE(tags, \'\')) LIKE ?', ["%{$search}%"])
                    ->orWhereHas('author', function ($builder) use ($search) {
                        $builder->whereRaw('LOWER(name) LIKE ?', ["%{$search}%"]);
                    });
            });
        }

        return response()->json($this->shape($query->get(), $request));
    }

    /**
     * Show a single post.
     */
    public function show(Request $request, Post $post): JsonResponse
    {
        $post->load('author');

        return response()->json($this->shape(collect([$post]), $request)[0]);
    }

    /**
     * Attach the author object to each post and to its quoted source block,
     * so clients never need a separate lookup for rendering. When a bearer
     * token is present, flag the posts the requester has liked.
     *
     * @param  Collection<int, Post>  $posts
     * @return array<int, array<string, mixed>>
     */
    private function shape($posts, Request $request): array
    {
        $sourceHandles = $posts->pluck('source.handle')->filter()->unique();
        $sourceAuthors = Author::whereIn('handle', $sourceHandles)->get()->keyBy('handle');
        $likedIds = $this->likedPostIds($request, $posts->pluck('id'));

        return $posts->map(function (Post $post) use ($sourceAuthors, $likedIds) {
            $data = $post->toArray();

            $handle = $data['source']['handle'] ?? null;

            if ($handle !== null && isset($sourceAuthors[$handle])) {
                $data['source']['author'] = $sourceAuthors[$handle];
            }

            $data['liked'] = $likedIds->contains($post->id);

            return $data;
        })->all();
    }

    /**
     * The ids the requester has liked. Empty when signed out.
     *
     * @param  Collection<int, string>  $postIds
     * @return Collection<int, string>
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

    /**
     * The creator profile this user publishes as, created on first use.
     */
    private function authorFor(User $user): Author
    {
        if ($user->author_handle !== null) {
            $author = Author::find($user->author_handle);

            if ($author !== null) {
                return $author;
            }
        }

        $author = Author::create([
            'handle' => $this->uniqueHandle($user->name),
            'name' => $user->name,
            'bio' => 'New to Sauti — sharing open stories, sounds, and pictures.',
            'followers' => 0,
            'verified' => false,
        ]);

        $user->forceFill(['author_handle' => $author->handle])->save();

        return $author;
    }

    /**
     * A handle derived from the display name (`Kofi Beats` → `kofi.beats`),
     * suffixed when taken by a seeded creator or another user.
     */
    private function uniqueHandle(string $name): string
    {
        $base = mb_strtolower(trim((string) preg_replace('/[^a-z0-9]+/i', '.', $name), '.'));

        if ($base === '') {
            $base = 'creator';
        }

        $base = mb_substr($base, 0, 40);
        $handle = $base;
        $suffix = 2;

        while (Author::whereKey($handle)->exists()) {
            $handle = $base.'.'.$suffix++;
        }

        return $handle;
    }

    /**
     * A 32-character lowercase id matching the reference dataset's format.
     */
    private function newPostId(): string
    {
        do {
            $id = Str::lower(Str::random(32));
        } while (Post::whereKey($id)->exists());

        return $id;
    }

    /**
     * @param  array<int, string>  $tags
     * @return array<int, string>
     */
    private function normalizeTags(array $tags): array
    {
        $normalized = [];

        foreach ($tags as $tag) {
            $tag = mb_strtolower(ltrim(trim($tag), '#'));

            if ($tag !== '' && ! in_array($tag, $normalized, true)) {
                $normalized[] = $tag;
            }
        }

        return $normalized;
    }

    /**
     * Media must be a locally uploaded file (`/storage/…`) or a hosted
     * http(s) URL — never a `javascript:` or other scheme.
     */
    private function hostedUrl(string $attribute): callable
    {
        return function (string $attribute, mixed $value, \Closure $fail): void {
            $local = is_string($value) && str_starts_with($value, '/storage/');
            $remote = is_string($value)
                && preg_match('#^https?://#i', $value) === 1
                && filter_var($value, FILTER_VALIDATE_URL) !== false;

            if (! $local && ! $remote) {
                $fail("The {$attribute} must be an uploaded file URL or an http(s) link.");
            }
        };
    }
}
