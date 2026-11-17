<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SavedItem;
use App\Services\MediaDelivery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Illuminate\Support\Facades\Storage;

class MediaDeliveryController extends Controller
{
    /**
     * Stream a staged video to its owner's device. Only the owner of the saved
     * item can download, and only while the server still holds the file.
     */
    public function download(Request $request, SavedItem $savedItem): BinaryFileResponse|JsonResponse
    {
        abort_unless($savedItem->user_id === $request->user()->id, 404);

        $media = $savedItem->mediaObject;
        $servable = $media !== null && ($media->state === 'cloud' || ($media->state === 'staged' && $savedItem->media_delivered_at === null));
        if (! $servable) {
            return response()->json(['message' => 'This file is no longer waiting on the server.'], 410);
        }

        $response = response()->file(Storage::disk('local')->path($media->path), [
            'Content-Type' => $media->mime,
            'Content-Length' => (string) $media->bytes,
        ]);
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }

    /**
     * The device reports how many bytes it stored. The server deletes its copy
     * only when the size matches what it holds; otherwise the file stays for a
     * retry.
     */
    public function received(Request $request, SavedItem $savedItem, MediaDelivery $delivery): JsonResponse
    {
        abort_unless($savedItem->user_id === $request->user()->id, 404);

        $validated = $request->validate([
            'bytes' => ['required', 'integer', 'min:1'],
        ]);

        if ($savedItem->media_delivered_at !== null) {
            return response()->json(['delivered' => true, 'alreadyConfirmed' => true]);
        }

        $media = $savedItem->mediaObject;
        if ($media === null || $media->state !== 'staged') {
            return response()->json(['message' => 'This file is no longer waiting on the server.'], 410);
        }

        if ((int) $validated['bytes'] !== $media->bytes) {
            return response()->json([
                'message' => 'The file on this device does not match the server copy. Download it again.',
            ], 422);
        }

        $delivery->confirm($savedItem);

        return response()->json(['delivered' => true, 'alreadyConfirmed' => false]);
    }
}
