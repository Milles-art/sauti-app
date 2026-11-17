<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class CollectionController extends Controller
{
    /** The signed-in user's collections with item counts. */
    public function index(Request $request): JsonResponse
    {
        $collections = Collection::where('user_id', $request->user()->id)
            ->withCount('items')
            ->orderBy('name')
            ->get()
            ->map(fn (Collection $collection) => [
                'id' => $collection->id,
                'name' => $collection->name,
                'itemCount' => $collection->items_count,
            ]);

        return response()->json(['collections' => $collections->values()]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:60'],
        ]);

        $name = trim($validated['name']);
        $collection = Collection::firstOrCreate(['user_id' => $request->user()->id, 'name' => $name]);

        return response()->json([
            'collection' => [
                'id' => $collection->id,
                'name' => $collection->name,
                'itemCount' => 0,
            ],
        ], $collection->wasRecentlyCreated ? 201 : 200);
    }

    public function update(Request $request, Collection $collection): JsonResponse
    {
        abort_unless($collection->user_id === $request->user()->id, 404);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:60'],
        ]);

        $name = trim($validated['name']);
        $clash = Collection::where('user_id', $request->user()->id)
            ->where('name', $name)
            ->where('id', '!=', $collection->id)
            ->exists();

        if ($clash) {
            throw ValidationException::withMessages(['name' => 'You already have a collection with that name.']);
        }

        $collection->update(['name' => $name]);

        return response()->json([
            'collection' => [
                'id' => $collection->id,
                'name' => $collection->name,
                'itemCount' => $collection->items()->count(),
            ],
        ]);
    }

    /** Delete the collection; its items remain in the library, uncollected. */
    public function destroy(Request $request, Collection $collection): JsonResponse
    {
        abort_unless($collection->user_id === $request->user()->id, 404);

        $collection->delete();

        return response()->json(['deleted' => true]);
    }
}
