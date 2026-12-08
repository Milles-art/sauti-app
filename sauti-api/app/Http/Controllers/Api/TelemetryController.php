<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\LibraryTelemetry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TelemetryController extends Controller
{
    public function capture(Request $request, LibraryTelemetry $telemetry): JsonResponse
    {
        // Capture health is aggregate product data; any signed-in member may
        // see it. It contains no URLs, titles or personal library contents.
        return response()->json($telemetry->captureHealth(
            min(365, max(1, (int) $request->query('days', 30))),
        ));
    }

    public function retrieval(Request $request, LibraryTelemetry $telemetry): JsonResponse
    {
        return response()->json($telemetry->retrieval(
            min(365, max(1, (int) $request->query('days', 30))),
        ));
    }
}
