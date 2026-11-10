<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class UploadController extends Controller
{
    /**
     * Rules per kind of attachment: the uploaded file must actually be of
     * the media type the client claims.
     */
    private const MIME_PREFIXES = [
        'image' => 'image/',
        'audio' => 'audio/',
        'video' => 'video/',
    ];

    private const MAX_KILOBYTES = [
        'image' => 8192,
        'audio' => 30720,
        'video' => 51200,
    ];

    /**
     * Store an image, audio, or video on the local public disk and return
     * the absolute URL to save on a post.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'kind' => ['required', Rule::in(array_keys(self::MIME_PREFIXES))],
            'file' => ['required', 'file'],
        ]);

        $kind = $validated['kind'];
        $file = $request->file('file');
        $mime = (string) $file->getMimeType();

        abort_if(
            ! str_starts_with($mime, self::MIME_PREFIXES[$kind]),
            422,
            "The file is not a {$kind}: it looks like {$mime}.",
        );

        $max = self::MAX_KILOBYTES[$kind];

        if ($file->getSize() > $max * 1024) {
            abort(422, "The file is larger than {$max} KB.");
        }

        $path = $file->store("uploads/{$kind}", 'public');

        return response()->json([
            'url' => rtrim($request->getSchemeAndHttpHost(), '/').'/storage/'.ltrim($path, '/'),
            'kind' => $kind,
            'mime' => $mime,
            'bytes' => $file->getSize(),
        ], 201);
    }
}
