<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\GenerateExport;
use App\Models\Export;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;

class ExportController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $export = Export::create(['user_id' => $request->user()->id, 'status' => 'queued']);
        GenerateExport::dispatch($export->id);

        return response()->json([
            'export' => ['id' => $export->id, 'status' => $export->status],
        ], 202);
    }

    public function show(Request $request, Export $export): JsonResponse
    {
        abort_unless($export->user_id === $request->user()->id, 404);

        return response()->json([
            'export' => [
                'id' => $export->id,
                'status' => $export->status,
                'downloadUrl' => $export->status === 'ready' ? "/api/exports/{$export->id}/download" : null,
                'failureReason' => $export->failure_reason,
            ],
        ]);
    }

    public function download(Request $request, Export $export): Response|\Symfony\Component\HttpFoundation\StreamedResponse
    {
        abort_unless($export->user_id === $request->user()->id, 404);
        abort_unless($export->status === 'ready' && $export->path !== null, 404);

        $path = $export->path;
        abort_unless(Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->download($path, 'madini-library-'.$export->id.'.zip');
    }
}
