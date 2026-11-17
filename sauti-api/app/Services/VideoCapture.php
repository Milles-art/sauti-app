<?php

namespace App\Services;

use App\Models\MediaObject;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Downloads one video with yt-dlp, normalises it with ffmpeg (H.264/AAC MP4,
 * at most 1080p), and stages it under its SHA-256. Staged files are waiting
 * for delivery to the device; the server does not keep them beyond that.
 */
class VideoCapture
{
    private const STAGING_DIR = 'media-staging';

    private const WORK_DIR = 'media-work';

    /**
     * @throws MediaFetchException with a sentence safe to show the user.
     */
    public function capture(string $url): MediaObject
    {
        $workDir = Storage::disk('local')->path(self::WORK_DIR.'/'.Str::uuid());
        File::makeDirectory($workDir, 0755, true);

        try {
            $source = EgressProxy::run(function (string $proxy) use ($url, $workDir): string {
                $target = UrlGuard::resolveFinal($url, $proxy);

                return $this->download($target, $workDir, $proxy);
            });
            $normalized = $this->normalise($source, $workDir.'/normalised.mp4');

            $bytes = filesize($normalized);
            if ($bytes === false || $bytes > (int) config('services.media.max_bytes')) {
                throw new MediaFetchException('This video is too large to keep. Save its audio instead.');
            }

            $sha = hash_file('sha256', $normalized);

            $relative = self::STAGING_DIR.'/'.$sha.'.mp4';
            $attributes = [
                'path' => $relative,
                'bytes' => $bytes,
                'mime' => 'video/mp4',
                'state' => 'staged',
                'expires_at' => now()->addHours((int) config('services.media.staged_hours')),
            ];

            // Reuse a copy only while the server really holds it. A record for a
            // file that was already delivered or removed is restaged in place.
            $existing = MediaObject::where('sha256', $sha)->first();
            if ($existing !== null && $existing->state === 'staged' && Storage::disk('local')->exists($existing->path)) {
                return $existing;
            }

            File::ensureDirectoryExists(dirname(Storage::disk('local')->path($relative)));
            File::move($normalized, Storage::disk('local')->path($relative));

            if ($existing !== null) {
                $existing->update($attributes);

                return $existing;
            }

            return MediaObject::create([...$attributes, 'sha256' => $sha]);
        } finally {
            File::deleteDirectory($workDir);
        }
    }

    /**
     * @throws MediaFetchException
     */
    private function download(string $target, string $workDir, string $proxy): string
    {
        $args = [
            config('services.ytdlp.binary', 'yt-dlp'),
            '--ignore-config',
            '--no-warnings',
            '--no-playlist',
            '--no-progress',
            '-f',
            config('services.ytdlp.format'),
            '--max-filesize',
            (string) config('services.media.max_bytes'),
            '-o',
            $workDir.'/source.%(ext)s',
        ];
        if ($proxy) {
            $args[] = '--proxy';
            $args[] = $proxy;
        }
        $args[] = '--';
        $args[] = $target;

        $result = Process::timeout((int) config('services.ytdlp.download_timeout'))->run($args);

        if (! $result->successful()) {
            throw new MediaFetchException('Could not download this video. It may be private, age-restricted, or too large.');
        }

        $candidates = array_filter(glob($workDir.'/source.*') ?: [], fn (string $path) => is_file($path) && filesize($path) > 0);
        if ($candidates === []) {
            throw new MediaFetchException('Could not download this video. It may be private, age-restricted, or too large.');
        }

        // Pick the largest file: a merged download can leave its parts beside the result.
        usort($candidates, fn (string $a, string $b) => filesize($b) <=> filesize($a));

        return $candidates[0];
    }

    /**
     * Downscale above 1080p, re-encode to H.264/AAC, and move the atom to the
     * front so playback can start before the file is fully read.
     *
     * @throws MediaFetchException
     */
    private function normalise(string $source, string $output): string
    {
        $result = Process::timeout((int) config('services.ffmpeg.timeout'))->run([
            config('services.ffmpeg.binary', 'ffmpeg'),
            '-hide_banner',
            '-loglevel', 'error',
            '-y',
            '-i', $source,
            '-map', '0:v:0',
            '-map', '0:a:0?',
            '-vf', "scale=-2:'min(1080,ih)'",
            '-c:v', 'libx264',
            '-preset', 'veryfast',
            '-crf', '26',
            '-pix_fmt', 'yuv420p',
            '-c:a', 'aac',
            '-b:a', '128k',
            '-movflags', '+faststart',
            $output,
        ]);

        if (! $result->successful() || ! is_file($output) || filesize($output) === 0) {
            throw new MediaFetchException('Could not prepare this video for your device.');
        }

        return $output;
    }
}
