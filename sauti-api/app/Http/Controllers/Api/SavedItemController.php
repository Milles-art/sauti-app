<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\IngestSavedItem;
use App\Models\Collection;
use App\Models\Post;
use App\Models\SavedItem;
use App\Services\LibrarySearch;
use App\Services\QuotaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SavedItemController extends Controller
{
    /**
     * The signed-in user's library, newest first.
     */
    public function index(Request $request): JsonResponse
    {
        $items = SavedItem::where('user_id', $request->user()->id)
            ->latest()
            ->get();

        return response()->json([
            'items' => $items->map(fn (SavedItem $item) => $this->shape($item))->values(),
        ]);
    }

    /**
     * Save a feed post or a link. Idempotent per user and URL.
     */
    public function store(Request $request): JsonResponse
    {
        if ($request->filled('post_id')) {
            return $this->storePost($request);
        }

        return $this->storeLink($request);
    }

    /**
     * A feed post. Its credit, text and canonical URL come from the post
     * record; anything the client sends for those fields is ignored.
     */
    private function storePost(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'post_id' => ['required', 'string', 'max:40'],
            'collection' => ['nullable', 'string', 'max:60'],
            'collection_id' => ['nullable', 'integer', 'exists:collections,id'],
        ]);

        $post = Post::with('author')->find($validated['post_id']);
        if ($post === null) {
            throw ValidationException::withMessages(['post_id' => 'That post no longer exists.']);
        }

        return $this->persist($request, [
            'url' => rtrim((string) config('app.public_url'), '/').'/post/'.$post->id,
            'title' => Str::limit($post->title ?: $post->body, 190, ''),
            'creator' => $post->author?->name ?? $post->handle,
            'platform' => 'Madini',
            'kind' => $this->postKind($post->kind),
            'source_type' => 'provided',
            'collection_id' => $this->resolveCollection($request, $validated, $post->category),
            'excerpt' => Str::limit($post->body, 2000, ''),
            'post_id' => $post->id,
        ], needsFetch: false);
    }

    /**
     * A link pasted by the user. The server reads it in the background; the
     * client's guess at creator and platform is not stored.
     */
    private function storeLink(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'url' => ['required', 'string', 'max:2048', 'url:http,https'],
            'title' => ['required', 'string', 'max:200'],
            'kind' => ['required', Rule::in(SavedItem::KINDS)],
            'source_type' => ['required', Rule::in(SavedItem::SOURCE_TYPES)],
            'collection' => ['nullable', 'string', 'max:60'],
            'collection_id' => ['nullable', 'integer', 'exists:collections,id'],
        ]);

        return $this->persist($request, [
            'url' => $validated['url'],
            'title' => $validated['title'],
            'kind' => $validated['kind'],
            'source_type' => $validated['source_type'],
            'collection_id' => $this->resolveCollection($request, $validated),
        ], needsFetch: $validated['kind'] !== 'post');
    }

    /**
     * Move an item into a collection (or out, with null). Server-side so a
     * client cannot put an item in another user's collection.
     */
    public function update(Request $request, SavedItem $savedItem): JsonResponse
    {
        abort_unless($savedItem->user_id === $request->user()->id, 404);

        $validated = $request->validate([
            'collection_id' => ['nullable', 'integer', 'exists:collections,id'],
        ]);

        if (array_key_exists('collection_id', $validated) && $validated['collection_id'] !== null) {
            abort_unless(
                Collection::where('id', $validated['collection_id'])->where('user_id', $request->user()->id)->exists(),
                404,
            );
        }

        $savedItem->update(['collection_id' => $validated['collection_id'] ?? null]);

        return response()->json(['item' => $this->shape($savedItem->refresh())]);
    }

    /**
     * Prefer an explicit collection id (checked to belong to the user), then a
     * name, which is created on first use.
     *
     * @param  array<string, mixed>  $validated
     */
    private function resolveCollection(Request $request, array $validated, ?string $fallbackName = null): ?int
    {
        $userId = $request->user()->id;

        if (! empty($validated['collection_id'])) {
            $collection = Collection::where('id', $validated['collection_id'])->where('user_id', $userId)->first();

            return $collection?->id;
        }

        $name = $validated['collection'] ?? $fallbackName;
        if ($name === null || trim($name) === '') {
            return null;
        }

        $collection = Collection::firstOrCreate([
            'user_id' => $userId,
            'name' => $name,
        ]);

        return $collection->id;
    }

    /**
     * Full-text search across titles, creators, article/PDF text and
     * transcripts. Returns ranked items with a matching snippet.
     */
    public function search(Request $request, LibrarySearch $search): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['required', 'string', 'max:'.LibrarySearch::MAX_QUERY],
        ]);

        $hits = $search->search($request->user()->id, $validated['q']);
        if ($hits === []) {
            return response()->json(['items' => [], 'query' => $validated['q']]);
        }

        $items = SavedItem::whereIn('id', array_keys($hits))
            ->where('user_id', $request->user()->id)
            ->get()
            ->sortByDesc(fn (SavedItem $item) => $hits[$item->id] ?? 0)
            ->values()
            ->map(fn (SavedItem $item) => [
                ...$this->shape($item),
                'snippet' => $this->snippet($item, $validated['q']),
            ]);

        return response()->json(['items' => $items->values(), 'query' => $validated['q']]);
    }

    /** A short excerpt around the first matching word, for result context. */
    private function snippet(SavedItem $item, string $query): ?string
    {
        $text = implode(' ', array_filter([$item->title, $item->excerpt, $item->body_text, $item->transcript]));
        if ($text === '') {
            return null;
        }

        $words = preg_split('/[\s]+/u', mb_strtolower($query)) ?: [];
        $needle = null;
        foreach ($words as $word) {
            if (mb_strlen($word) >= 3 && mb_stripos($text, $word) !== false) {
                $needle = $word;
                break;
            }
        }
        if ($needle === null) {
            return null;
        }

        $position = mb_stripos($text, $needle);
        $start = max(0, $position - 60);
        $excerpt = mb_substr($text, $start, 180);

        return ($start > 0 ? '…' : '').trim($excerpt).(mb_strlen($text) > $start + 180 ? '…' : '');
    }

    /**
     * Cloud quota usage for the signed-in user.
     */
    public function usage(Request $request, QuotaService $quota): JsonResponse
    {
        $used = $quota->used($request->user()->id);

        return response()->json([
            'used' => $used,
            'limit' => QuotaService::LIMIT_BYTES,
            'remaining' => max(0, QuotaService::LIMIT_BYTES - $used),
        ]);
    }

    /**
     * Remove an item from the signed-in user's library. Other users' items
     * are not visible here, so they return 404 rather than 403.
     */
    public function destroy(Request $request, SavedItem $savedItem): JsonResponse
    {
        abort_unless($savedItem->user_id === $request->user()->id, 404);

        $savedItem->delete();

        return response()->json(['removed' => true]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function persist(Request $request, array $attributes, bool $needsFetch): JsonResponse
    {
        $userId = $request->user()->id;

        $existing = SavedItem::where('user_id', $userId)
            ->where('url', $attributes['url'])
            ->first();

        if ($existing && $existing->status === 'failed' && $needsFetch) {
            // Saving again is a retry: a link that could not be read is read again.
            $existing->update(['status' => 'queued', 'failure_reason' => null]);
            IngestSavedItem::dispatch($existing);

            return response()->json(['item' => $this->shape($existing->refresh()), 'duplicate' => false]);
        }

        if ($existing) {
            return response()->json(['item' => $this->shape($existing), 'duplicate' => true]);
        }

        $item = SavedItem::create([
            ...$attributes,
            'user_id' => $userId,
            'status' => $needsFetch ? 'queued' : 'ready',
            'fetched_at' => $needsFetch ? null : now(),
        ]);

        if ($needsFetch) {
            IngestSavedItem::dispatch($item);
        }

        return response()->json(['item' => $this->shape($item), 'duplicate' => false], 201);
    }

    /** 'staged' while the server holds a file this item's device has not confirmed; 'delivered' once it has. */
    private function mediaState(SavedItem $item): ?string
    {
        $state = $item->mediaObject?->state;

        if ($state === 'cloud') {
            return 'cloud';
        }

        if ($item->media_delivered_at !== null) {
            return 'delivered';
        }

        return $state === 'staged' ? 'staged' : null;
    }

    private function postKind(string $kind): string
    {
        return $kind === 'text' ? 'article' : $kind;
    }

    /**
     * @return array<string, mixed>
     */
    private function shape(SavedItem $item): array
    {
        return [
            'id' => $item->id,
            'url' => $item->url,
            'title' => $item->title,
            'creator' => $item->creator,
            'platform' => $item->platform,
            'kind' => $item->kind,
            'sourceType' => $item->source_type,
            'status' => $item->status,
            'failureReason' => $item->failure_reason,
            'durationSeconds' => $item->duration_seconds,
            'sizeBytes' => $item->size_bytes,
            'mediaState' => $this->mediaState($item),
            'collection' => $item->collection?->name,
            'collectionId' => $item->collection_id,
            'thumbnail' => $item->thumbnail,
            'excerpt' => $item->excerpt,
            'transcript' => $item->transcript,
            'transcriptLanguage' => $item->transcript_language,
            'bodyText' => $item->body_text,
            'note' => $item->note,
            'postId' => $item->post_id,
            'savedAt' => $item->created_at?->toIso8601String(),
        ];
    }
}
