<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SavedItem;
use App\Models\Tag;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TagController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $tags = Tag::where('user_id', $request->user()->id)
            ->withCount('savedItems')
            ->orderBy('name')
            ->get()
            ->map(fn (Tag $tag) => [
                'id' => $tag->id,
                'name' => $tag->name,
                'itemCount' => $tag->saved_items_count,
            ]);

        return response()->json(['tags' => $tags]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:40'],
        ]);

        $tag = Tag::firstOrCreate([
            'user_id' => $request->user()->id,
            'name' => trim($validated['name']),
        ]);

        return response()->json([
            'tag' => ['id' => $tag->id, 'name' => $tag->name],
        ], $tag->wasRecentlyCreated ? 201 : 200);
    }

    public function destroy(Request $request, Tag $tag): JsonResponse
    {
        abort_unless($tag->user_id === $request->user()->id, 404);

        $tag->delete();

        return response()->json(['deleted' => true]);
    }

    /** Replace the tags on one of the caller's items; names are scoped to them. */
    public function sync(Request $request, SavedItem $savedItem): JsonResponse
    {
        abort_unless($savedItem->user_id === $request->user()->id, 404);

        $validated = $request->validate([
            'tags' => ['required', 'array', 'max:12'],
            'tags.*' => ['string', 'max:40'],
        ]);

        $ids = [];
        foreach (array_unique(array_map('trim', $validated['tags'])) as $name) {
            if ($name === '') {
                continue;
            }
            $ids[] = Tag::firstOrCreate(['user_id' => $request->user()->id, 'name' => $name])->id;
        }
        $savedItem->tags()->sync($ids);

        // Names nobody uses any more should not linger in the picker.
        Tag::where('user_id', $request->user()->id)
            ->whereDoesntHave('savedItems')
            ->delete();

        return response()->json([
            'item' => app(SavedItemController::class)->shape($savedItem->load('tags')),
        ]);
    }
}
