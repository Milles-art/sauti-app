<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\IngestSavedItem;
use App\Models\SavedItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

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
     * Save a link or a post to the library. Idempotent per user and URL:
     * saving the same source again returns the existing item.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'url' => ['required', 'string', 'max:2048', 'url:http,https'],
            'title' => ['required', 'string', 'max:200'],
            'creator' => ['nullable', 'string', 'max:120'],
            'platform' => ['nullable', 'string', 'max:60'],
            'kind' => ['required', Rule::in(SavedItem::KINDS)],
            'source_type' => ['required', Rule::in(SavedItem::SOURCE_TYPES)],
            'collection' => ['nullable', 'string', 'max:60'],
            'thumbnail' => ['nullable', 'string', 'max:2048', 'url:http,https'],
            'excerpt' => ['nullable', 'string', 'max:2000'],
            'note' => ['nullable', 'string', 'max:2000'],
            'post_id' => ['nullable', 'string', 'max:40'],
        ]);

        $existing = SavedItem::where('user_id', $request->user()->id)
            ->where('url', $validated['url'])
            ->first();

        if ($existing) {
            return response()->json(['item' => $this->shape($existing), 'duplicate' => true]);
        }

        // Posts from the feed already carry their content; only links are read.
        $needsFetch = ($validated['post_id'] ?? null) === null && $validated['kind'] !== 'post';

        $item = SavedItem::create([
            ...$validated,
            'user_id' => $request->user()->id,
            'status' => $needsFetch ? 'queued' : 'ready',
        ]);

        if ($needsFetch) {
            IngestSavedItem::dispatch($item);
        }

        return response()->json(['item' => $this->shape($item), 'duplicate' => false], 201);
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
            'collection' => $item->collection,
            'thumbnail' => $item->thumbnail,
            'excerpt' => $item->excerpt,
            'note' => $item->note,
            'postId' => $item->post_id,
            'savedAt' => $item->created_at?->toIso8601String(),
        ];
    }
}
