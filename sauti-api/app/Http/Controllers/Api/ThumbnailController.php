<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MediaObject;
use App\Services\CloudStore;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ThumbnailController extends Controller
{
    public function show(string $sha256, CloudStore $cloud): Response|StreamedResponse
    {
        abort_unless(preg_match('/^[a-f0-9]{64}$/', $sha256) === 1, 404);
        $object = MediaObject::where('sha256', $sha256)->where('state', 'cloud')->firstOrFail();

        return $cloud->disk()->response($object->path, 'Thumbnail', [
            'Content-Type' => $object->mime,
            'Cache-Control' => 'public, max-age=31536000, immutable',
        ]);
    }
}
