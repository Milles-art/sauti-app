<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SavedItem;
use App\Services\SummaryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SummaryController extends Controller
{
    public function toggle(Request $request): JsonResponse
    {
        $validated = $request->validate(['enabled' => ['required', 'boolean']]);
        $request->user()->update(['summaries_enabled' => $validated['enabled']]);

        return response()->json(['enabled' => (bool) $request->user()->summaries_enabled]);
    }

    public function show(Request $request, SavedItem $savedItem, SummaryService $summaries): JsonResponse
    {
        abort_unless($savedItem->user_id === $request->user()->id, 404);

        if (! $request->user()->summaries_enabled) {
            return response()->json([
                'enabled' => false,
                'summary' => null,
                'message' => 'Summaries are off. Turn them on in Settings to generate a local summary of this item.',
            ]);
        }

        if ($savedItem->summary === null) {
            $savedItem->update(['summary' => $summaries->summarise($savedItem)]);
        }

        return response()->json(['enabled' => true, 'summary' => $savedItem->summary]);
    }
}
