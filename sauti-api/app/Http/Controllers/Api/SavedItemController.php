<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\IngestSavedItem;
use App\Models\Collection;
use App\Models\Post;
use App\Models\SavedItem;
use App\Services\LibrarySearch;
use App\Services\LibraryTelemetry;
use App\Services\QuotaService;
use App\Services\WebCapture;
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
        $filters = $request->validate([
            'kind' => ['nullable', 'string', Rule::in(SavedItem::KINDS)],
            'status' => ['nullable', 'string', Rule::in(SavedItem::STATUSES)],
            'collection_id' => ['nullable', 'integer'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = SavedItem::where('user_id', $request->user()->id)
            ->with(['tags', 'catalog.subject'])
            ->latest();

        if (! empty($filters['kind'])) {
            $query->where('kind', $filters['kind']);
        }
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (! empty($filters['collection_id'])) {
            $query->where('collection_id', $filters['collection_id']);
        }

        $total = $query->count();
        $page = (int) ($filters['page'] ?? 1);
        $perPage = (int) ($filters['per_page'] ?? 0);
        if ($perPage > 0) {
            $query->forPage($page, $perPage);
        }

        $items = $query->get();

        return response()->json([
            'items' => $items->map(fn (SavedItem $item) => $this->shape($item))->values(),
            'total' => $total,
            'page' => $page,
            'perPage' => $perPage ?: $total,
        ]);
    }

    /** A single saved item, for the /library/{id} detail page. */
    public function show(Request $request, SavedItem $savedItem): JsonResponse
    {
        abort_unless($savedItem->user_id === $request->user()->id, 404);

        return response()->json([
            'item' => $this->shape($savedItem->load(['tags', 'catalog.subject'])),
        ]);
    }

    /**
     * Best-effort metadata for a pasted URL. Purely local: no outbound request
     * is made here, so this cannot be used as an SSRF probe. Ingestion still
     * resolves the real title/creator/platform in the background.
     *
     * @return array<string, mixed>
     */
    public function preview(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'url' => ['required', 'string', 'max:2048', 'url:http,https'],
        ]);

        $parts = parse_url($validated['url']);
        $host = strtolower((string) ($parts['host'] ?? 'example.org'));
        $path = (string) ($parts['path'] ?? '');

        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $kind = 'article';
        if (preg_match('/(^|\.)(youtube\.com|youtu\.be|vimeo\.com|tiktok\.com|fb\.watch)$/', $host)) {
            $kind = 'video';
        } elseif ((preg_match('/(^|\.)instagram\.com$/', $host) && preg_match('~^/(reel|reels|tv)/~', $path))
            || (preg_match('/(^|\.)facebook\.com$/', $host) && preg_match('~/(watch|videos|reel)(/|$)~', $path))) {
            $kind = 'video';
        } elseif (preg_match('/\.(mp4|webm|mov)$/i', $path)) {
            $kind = 'video';
        } elseif (preg_match('/(^|\.)(spotify\.com|soundcloud\.com|podcasts\.apple\.com|overcast\.fm)$/', $host)) {
            $kind = 'audio';
        } elseif (in_array($extension, ['mp3', 'm4a', 'aac', 'ogg', 'opus', 'wav', 'flac'], true)) {
            $kind = 'audio';
        } elseif (in_array($extension, WebCapture::DOCUMENT_TYPES, true)) {
            $kind = 'document';
        } elseif (preg_match('/\.pdf$/i', $path)) {
            $kind = 'pdf';
        } elseif (preg_match('/\.(png|jpe?g|gif|webp|avif|svg)$/i', $path)) {
            $kind = 'image';
        }

        $platform = Str::title(preg_replace('/^www\./', '', $host) ?? $host);
        parse_str((string) ($parts['query'] ?? ''), $query);
        $mediaId = $query['v'] ?? $query['id'] ?? null;

        $segment = trim((string) basename($path), '/');
        $generic = ['watch', 'embed', 'v', 'play', 'episode', 'index', ''];
        if (in_array(strtolower($segment), $generic, true) && is_string($mediaId) && $mediaId !== '') {
            $title = Str::title(str_replace(['-', '_', '+', '%20'], ' ', $mediaId));
        } elseif ($segment !== '') {
            $title = Str::title(str_replace(['-', '_', '+', '%20'], ' ', preg_replace('/\.[a-z0-9]+$/i', '', $segment) ?? $segment));
        } else {
            $title = "Link from {$platform}";
        }
        if (strlen($title) > 190) {
            $title = Str::limit($title, 190, '');
        }

        return response()->json([
            'title' => $title,
            'kind' => $kind,
            'creator' => null,
            'platform' => $platform,
            'thumbnail' => null,
        ]);
    }

    /** Explicit retry for a failed (or link-only) save. */
    public function retry(Request $request, SavedItem $savedItem): JsonResponse
    {
        abort_unless($savedItem->user_id === $request->user()->id, 404);

        $videoNeedsCopy = $savedItem->kind === 'video' && $savedItem->status === 'ready'
            && ($savedItem->media_delivered_at !== null || ! in_array($savedItem->mediaObject?->state, ['cloud', 'staged'], true));

        if ($videoNeedsCopy || in_array($savedItem->status, ['failed', 'quota', 'link_only'], true)) {
            $savedItem->update([
                'status' => 'queued',
                'failure_reason' => null,
                ...($savedItem->kind === 'video' ? ['source_type' => 'captured', 'media_delivered_at' => null] : []),
            ]);
            IngestSavedItem::dispatch($savedItem);
        }

        return response()->json([
            'item' => $this->shape($savedItem->refresh()->load('tags')),
            'duplicate' => false,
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
            'tags' => ['nullable', 'array', 'max:12'],
            'tags.*' => ['string', 'max:40'],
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
            'tags' => $validated['tags'] ?? [],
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
            'quality' => ['nullable', Rule::in(SavedItem::QUALITIES)],
            'license' => ['nullable', 'string', 'max:40'],
            'tags' => ['nullable', 'array', 'max:12'],
            'tags.*' => ['string', 'max:40'],
            'collection' => ['nullable', 'string', 'max:60'],
            'collection_id' => ['nullable', 'integer', 'exists:collections,id'],
        ]);

        return $this->persist($request, [
            'url' => $validated['url'],
            'title' => $validated['title'],
            'kind' => $validated['kind'],
            'quality' => $validated['quality'] ?? 'auto',
            'license' => $validated['license'] ?? null,
            'source_type' => $validated['source_type'],
            'tags' => $validated['tags'] ?? [],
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
            'kind' => ['nullable', Rule::in(SavedItem::KINDS)],
            'status' => ['nullable', Rule::in(SavedItem::STATUSES)],
            'collection_id' => ['nullable', 'integer'],
        ]);

        $hits = $search->search($request->user()->id, $validated['q'], array_intersect_key($validated, array_flip(['kind', 'status', 'collection_id'])));
        if ($hits === []) {
            return response()->json(['items' => [], 'query' => $validated['q']]);
        }

        $items = SavedItem::whereIn('id', array_keys($hits))
            ->where('user_id', $request->user()->id)
            ->with(['tags', 'catalog.subject'])
            ->get()
            ->sortByDesc(fn (SavedItem $item) => $hits[$item->id] ?? 0)
            ->values()
            ->map(fn (SavedItem $item) => [
                ...$this->shape($item),
                'snippet' => $this->snippet($item, $validated['q']),
                'matches' => $this->transcriptMatches($item, $validated['q']),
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
     * Caption cues containing the query, so a result can point at the moment
     * in the recording rather than only at the item (Phase E2).
     *
     * @return list<array{seconds: int, text: string}>
     */
    private function transcriptMatches(SavedItem $item, string $query): array
    {
        $words = preg_split('/[\s]+/u', mb_strtolower($query)) ?: [];
        $matches = [];

        foreach ($item->transcript_cues ?? [] as $cue) {
            $text = is_array($cue) ? (string) ($cue['text'] ?? '') : '';
            $seconds = is_array($cue) ? (int) ($cue['seconds'] ?? 0) : 0;
            foreach ($words as $word) {
                if (mb_strlen($word) >= 3 && mb_stripos($text, $word) !== false) {
                    $matches[] = ['seconds' => $seconds, 'text' => mb_substr($text, 0, 300)];
                    break;
                }
            }
            if (count($matches) >= 5) {
                break;
            }
        }

        return $matches;
    }

    /**
     * Cloud quota usage for the signed-in user.
     */
    public function usage(Request $request, QuotaService $quota): JsonResponse
    {
        $userId = $request->user()->id;
        $used = $quota->used($userId);
        $delivered = SavedItem::where('user_id', $userId)->whereNotNull('media_delivered_at')->sum('size_bytes');

        return response()->json([
            'used' => $used,
            'deliveredBytes' => (int) $delivered,
            'limit' => QuotaService::LIMIT_BYTES,
            'remaining' => max(0, QuotaService::LIMIT_BYTES - $used),
        ]);
    }

    /**
     * An item was opened again. This is the retrieval signal from PRODUCT.md:
     * a library nobody reopens is a graveyard.
     */
    public function open(Request $request, SavedItem $savedItem, LibraryTelemetry $telemetry): JsonResponse
    {
        abort_unless($savedItem->user_id === $request->user()->id, 404);

        $telemetry->record($request->user()->id, LibraryTelemetry::OPEN, $savedItem->id, $savedItem->platform);

        return response()->json(['opened' => true]);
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
        $tags = $attributes['tags'] ?? [];

        $existing = SavedItem::where('user_id', $userId)
            ->where('url', $attributes['url'])
            ->first();

        if ($existing && $existing->status === 'failed' && $needsFetch) {
            // Saving again is a retry: a link that could not be read is read again.
            $existing->update([
                'status' => 'queued',
                'failure_reason' => null,
                'source_type' => $attributes['source_type'],
                'quality' => $attributes['quality'] ?? $existing->quality,
            ]);
            if ($tags !== []) {
                $this->applyTags($existing, $userId, $tags);
            }
            IngestSavedItem::dispatch($existing);

            return response()->json(['item' => $this->shape($existing->refresh()->load('tags')), 'duplicate' => false]);
        }

        if ($existing) {
            return response()->json(['item' => $this->shape($existing->load('tags')), 'duplicate' => true]);
        }

        $item = SavedItem::create([
            ...$attributes,
            'user_id' => $userId,
            'status' => $needsFetch ? 'queued' : 'ready',
            'fetched_at' => $needsFetch ? null : now(),
        ]);

        if ($tags !== []) {
            $this->applyTags($item, $userId, $tags);
        }

        if ($needsFetch) {
            IngestSavedItem::dispatch($item);
        }

        return response()->json(['item' => $this->shape($item->load('tags')), 'duplicate' => false], 201);
    }

    /**
     * @param  array<int, string>  $names
     */
    private function applyTags(SavedItem $item, int $userId, array $names): void
    {
        $ids = [];
        foreach (array_unique(array_map('trim', $names)) as $name) {
            if ($name === '') {
                continue;
            }
            $ids[] = \App\Models\Tag::firstOrCreate(['user_id' => $userId, 'name' => $name])->id;
        }
        $item->tags()->sync($ids);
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
    public function shape(SavedItem $item): array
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
            'quality' => $item->quality ?? 'auto',
            'license' => $item->license,
            'attribution' => $item->attribution,
            'provenanceVerified' => (bool) $item->provenance_verified,
            'capturedAt' => $item->captured_at?->toIso8601String(),
            'sourceMissingAt' => $item->source_missing_at?->toIso8601String(),
            'tags' => $item->tags->pluck('name')->sort()->values()->all(),
            'subject' => $item->catalog?->subject?->name,
            'readingMode' => $item->catalog?->reading_mode ?? 'download',
            'readerUrl' => $item->catalog?->reader_url,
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
