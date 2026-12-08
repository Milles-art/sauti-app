<?php

namespace App\Services;

use Illuminate\Support\Facades\Process;

/**
 * Reads public metadata for a media link with yt-dlp. Nothing is downloaded:
 * the caller gets title, creator, platform, duration and a thumbnail URL.
 */
class MediaMetadata
{
    /** @var array<string, string> */
    private const PLATFORMS = [
        'youtube' => 'YouTube',
        'youtube:tab' => 'YouTube',
        'tiktok' => 'TikTok',
        'instagram' => 'Instagram',
        'twitter' => 'X',
        'facebook' => 'Facebook',
        'vimeo' => 'Vimeo',
        'soundcloud' => 'SoundCloud',
    ];

    /**
     * @return array{creator: ?string, platform: string, duration_seconds: ?int, thumbnail: ?string, title: ?string, license: ?string}
     *
     * @throws MediaFetchException when the link cannot be read or is not public.
     */
    public function fetch(string $url): array
    {
        return EgressProxy::run(function (string $proxy) use ($url): array {
            $target = UrlGuard::resolveFinal($url, $proxy);

            $args = [
                config('services.ytdlp.binary', 'yt-dlp'),
                '--ignore-config',
                '--no-warnings',
                '--no-playlist',
                '--no-download',
                '--dump-single-json',
            ];
            if ($proxy) {
                $args[] = '--proxy';
                $args[] = $proxy;
            }
            $args[] = '--';
            $args[] = $target;

            $result = Process::timeout((int) config('services.ytdlp.timeout', 60))->run($args);

            if (! $result->successful()) {
                throw new MediaFetchException('Could not read this link. It may be private, removed, or not supported yet.');
            }

            $data = json_decode($result->output(), true);
            if (! is_array($data)) {
                throw new MediaFetchException('The source did not return usable details for this link.');
            }

            return [
                'title' => $this->string($data['title'] ?? null),
                'creator' => $this->string($data['uploader'] ?? $data['channel'] ?? null),
                'platform' => $this->platform($data['extractor_key'] ?? $data['extractor'] ?? ''),
                'duration_seconds' => isset($data['duration']) && is_numeric($data['duration'])
                    ? (int) round((float) $data['duration'])
                    : null,
                'thumbnail' => $this->httpUrl($data['thumbnail'] ?? null),
                'license' => $this->string($data['license'] ?? null),
            ];
        });
    }

    private function platform(string $extractor): string
    {
        $key = strtolower($extractor);

        return self::PLATFORMS[$key] ?? ($key === '' ? 'Web' : ucfirst($key));
    }

    private function string(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? mb_substr(trim($value), 0, 120) : null;
    }

    private function httpUrl(mixed $value): ?string
    {
        if (! is_string($value) || ! filter_var($value, FILTER_VALIDATE_URL)) {
            return null;
        }

        return str_starts_with($value, 'https://') || str_starts_with($value, 'http://')
            ? mb_substr($value, 0, 2048)
            : null;
    }
}
