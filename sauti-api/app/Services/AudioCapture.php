<?php

namespace App\Services;

use App\Models\MediaObject;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Keeps speech audio (podcasts, talks, audio-only saves) as a small Opus file
 * in the cloud: roughly 15 MB for an hour instead of 600 MB of video. The
 * source is never retained — only the normalised copy under its SHA-256.
 */
class AudioCapture
{
    private const WORK_DIR = 'audio-work';

    public function __construct(private CloudStore $cloud) {}

    /**
     * @throws MediaFetchException with a sentence safe to show the user.
     */
    public function capture(string $url, ?int $userId): ?MediaObject
    {
        $workDir = Storage::disk('local')->path(self::WORK_DIR.'/'.Str::uuid());
        File::makeDirectory($workDir, 0755, true);

        try {
            $source = EgressProxy::run(function (string $proxy) use ($url, $workDir): string {
                $target = UrlGuard::resolveFinal($url, $proxy);

                return $this->download($target, $workDir, $proxy);
            });
            $opus = $this->normalise($source, $workDir.'/speech.opus');

            $bytes = filesize($opus);
            if ($bytes === false || $bytes > (int) config('services.media.max_bytes')) {
                throw new MediaFetchException('This audio is too large to keep.');
            }

            return $this->cloud->put($opus, 'opus', 'audio/ogg', $userId);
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
            '-f', 'bestaudio/best',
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
            throw new MediaFetchException('Could not download this audio. It may be private, unavailable, or too large.');
        }

        $candidates = array_filter(glob($workDir.'/source.*') ?: [], fn (string $path) => is_file($path) && filesize($path) > 0);
        if ($candidates === []) {
            throw new MediaFetchException('Could not download this audio. It may be private, unavailable, or too large.');
        }
        usort($candidates, fn (string $a, string $b) => filesize($b) <=> filesize($a));

        return $candidates[0];
    }

    /**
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
            '-vn',
            '-ac', '1',
            '-c:a', 'libopus',
            '-b:a', '48k',
            $output,
        ]);

        if (! $result->successful() || ! is_file($output) || filesize($output) === 0) {
            throw new MediaFetchException('Could not prepare this audio for your library.');
        }

        return $output;
    }
}
