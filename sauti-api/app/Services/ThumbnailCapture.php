<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Keeps a local copy of a captured item's thumbnail so the library does not
 * depend on a third-party image host. If the host blocks us, the source URL is
 * kept instead — never a broken image and never a silent failure.
 */
class ThumbnailCapture
{
    private const MAX_BYTES = 2 * 1024 * 1024;

    private const WORK_DIR = 'thumbnail-work';

    public function __construct(private CloudStore $cloud) {}

    public function capture(string $url, ?int $userId): ?string
    {
        $workDir = Storage::disk('local')->path(self::WORK_DIR.'/'.Str::uuid());
        File::makeDirectory($workDir, 0755, true);
        $file = $workDir.'/thumb';

        try {
            $body = EgressProxy::run(function (string $proxy) use ($url): ?string {
                $target = UrlGuard::resolveFinal($url, $proxy);
                $request = Http::timeout(20)->withHeaders(['Accept' => 'image/*']);
                if ($proxy) {
                    $request = $request->withOptions(['proxy' => $proxy]);
                }
                try {
                    $response = $request->get($target);
                } catch (ConnectionException) {
                    return null;
                }

                return $response->successful() && strlen($response->body()) <= self::MAX_BYTES
                    ? $response->body()
                    : null;
            });

            if ($body === null || @getimagesizefromstring($body) === false) {
                return null;
            }
            file_put_contents($file, $body);

            $object = $this->cloud->put($file, 'jpg', 'image/jpeg', $userId);

            return $object === null ? null : '/api/thumbnails/'.$object->sha256;
        } catch (\Throwable) {
            return null;
        } finally {
            File::deleteDirectory($workDir);
        }
    }
}
