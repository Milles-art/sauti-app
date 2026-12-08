<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\IngestSavedItem;
use App\Models\SavedItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Import a Madini manifest (or a simple list of links) into a fresh account.
 * Only URL, title, kind and collection are trusted; credit is re-read from the
 * source so an imported file cannot forge provenance.
 */
class ImportController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'items' => ['required', 'array', 'max:500'],
            'items.*.url' => ['required', 'string', 'url:http,https', 'max:2048'],
            'items.*.title' => ['required', 'string', 'max:200'],
            'items.*.kind' => ['nullable', Rule::in(SavedItem::KINDS)],
            'items.*.collection' => ['nullable', 'string', 'max:60'],
        ]);

        $created = 0;
        $skipped = 0;
        foreach ($validated['items'] as $row) {
            $exists = SavedItem::where('user_id', $request->user()->id)
                ->where('url', $row['url'])->exists();
            if ($exists) {
                $skipped += 1;
                continue;
            }

            $item = SavedItem::create([
                'user_id' => $request->user()->id,
                'url' => $row['url'],
                'title' => $row['title'],
                'kind' => $row['kind'] ?? 'link',
                'source_type' => 'link',
                'status' => 'queued',
            ]);
            IngestSavedItem::dispatch($item);
            $created += 1;
        }

        return response()->json(['imported' => $created, 'skipped' => $skipped], 201);
    }
}
