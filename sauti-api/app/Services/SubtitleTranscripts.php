<?php

namespace App\Services;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Reads a video's existing caption track with yt-dlp (no media download) and
 * turns the WebVTT into plain text for search. Returns null when the source
 * has no captions; a transcript is never required for an item to be saved.
 */
class SubtitleTranscripts
{
    /** Keeps one long lecture from making a single record unbounded. */
    public const MAX_CHARS = 200_000;

    private const WORK_DIR = 'media-work';

    /** @var list<string> Caption languages in order of preference. */
    private const LANGUAGES = ['en.*', 'sw.*', 'en', 'sw'];

    /**
     * - captions: a transcript was read
     * - none: the source has no captions (a normal answer; not retried)
     * - error: the request failed, for example rate-limited (worth retrying)
     *
     * @return array{status: 'captions', text: string, language: string, cues: list<array{seconds: int, text: string}>}|array{status: 'none'|'error'}
     */
    public function fetch(string $url): array
    {
        $workDir = Storage::disk('local')->path(self::WORK_DIR.'/'.Str::uuid());
        File::makeDirectory($workDir, 0755, true);

        try {
            $result = EgressProxy::run(function (string $proxy) use ($url, $workDir) {
                $args = [
                    config('services.ytdlp.binary', 'yt-dlp'),
                    '--ignore-config',
                    '--no-warnings',
                    '--no-playlist',
                    '--skip-download',
                    '--write-subs',
                    '--write-auto-subs',
                    '--sub-langs', implode(',', self::LANGUAGES),
                    '--sub-format', 'vtt',
                    '-o', $workDir.'/sub.%(ext)s',
                ];
                if ($proxy) {
                    $args[] = '--proxy';
                    $args[] = $proxy;
                }
                $args[] = '--';
                $args[] = UrlGuard::resolveFinal($url, $proxy);

                return Process::timeout((int) config('services.ytdlp.timeout', 60) * 2)->run($args);
            });

            // yt-dlp can exit non-zero when one of several requested tracks is
            // rate-limited while another was written, so judge by the files first.
            $file = $this->preferred(glob($workDir.'/sub.*.vtt') ?: []);

            if ($file === null) {
                return ['status' => $result->successful() ? 'none' : 'error'];
            }

            preg_match('/sub\.([A-Za-z-]+)\.vtt$/', basename($file), $match);

            $text = self::plainText((string) file_get_contents($file));
            if ($text === '') {
                return ['status' => 'none'];
            }

            return [
                'status' => 'captions',
                'text' => mb_substr($text, 0, self::MAX_CHARS),
                'language' => strtolower($match[1] ?? 'und'),
                'cues' => self::cues((string) file_get_contents($file)),
            ];
        } catch (\Throwable $exception) {
            // A transcript is never required for a save; keep the reason in the log only.
            report($exception);

            return ['status' => 'error'];
        } finally {
            File::deleteDirectory($workDir);
        }
    }

    /**
     * Exact English first, then other English variants, then Swahili.
     *
     * @param  list<string>  $files
     */
    private function preferred(array $files): ?string
    {
        usort($files, function (string $a, string $b) {
            return $this->rank($a) <=> $this->rank($b);
        });

        return $files[0] ?? null;
    }

    private function rank(string $file): int
    {
        preg_match('/sub\.([A-Za-z-]+)\.vtt$/', basename($file), $match);
        $lang = strtolower($match[1] ?? '');

        return match (true) {
            $lang === 'en' => 0,
            str_starts_with($lang, 'en-') => 1,
            $lang === 'sw' => 2,
            str_starts_with($lang, 'sw-') => 3,
            default => 4,
        };
    }

    /**
     * WebVTT cues with the second each line starts, for timestamped search.
     * Consecutive lines of one cue are joined into a single searchable line.
     *
     * @return list<array{seconds: int, text: string}>
     */
    public static function cues(string $vtt): array
    {
        $cues = [];
        $seconds = 0;
        $lines = [];

        $flush = function () use (&$cues, &$lines, &$seconds): void {
            $text = trim(implode(' ', $lines));
            if ($text !== '') {
                $cues[] = ['seconds' => $seconds, 'text' => mb_substr($text, 0, 500)];
            }
            $lines = [];
        };

        foreach (preg_split('/\r\n|\r|\n/', $vtt) ?: [] as $raw) {
            $line = trim($raw);
            if (str_contains($line, '-->')) {
                $flush();
                preg_match('/(\d+):(\d{2}):(\d{2})/', $line, $time);
                $seconds = isset($time[3])
                    ? ((int) $time[1] * 3600) + ((int) $time[2] * 60) + (int) $time[3]
                    : 0;
                continue;
            }
            if ($line === '' || str_starts_with($line, 'WEBVTT') || str_starts_with($line, 'NOTE')
                || str_starts_with($line, 'STYLE') || str_starts_with($line, 'Kind:')
                || str_starts_with($line, 'Language:') || ctype_digit($line)) {
                continue;
            }
            $clean = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($line), ENT_QUOTES | ENT_HTML5)) ?? '');
            if ($clean !== '') {
                $lines[] = $clean;
            }
        }
        $flush();

        return $cues;
    }

    /**
     * WebVTT to running text. Drops headers, cue timings, cue numbers and
     * markup, and collapses the rolling repeats that auto-captions produce.
     */
    public static function plainText(string $vtt): string
    {
        $out = [];
        $last = null;

        foreach (preg_split('/\r\n|\r|\n/', $vtt) ?: [] as $raw) {
            $line = trim($raw);

            if ($line === ''
                || str_starts_with($line, 'WEBVTT')
                || str_starts_with($line, 'NOTE')
                || str_starts_with($line, 'STYLE')
                || str_starts_with($line, 'Kind:')
                || str_starts_with($line, 'Language:')
                || str_contains($line, '-->')
                || ctype_digit($line)) {
                continue;
            }

            $clean = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($line), ENT_QUOTES | ENT_HTML5)) ?? '');
            if ($clean === '') {
                continue;
            }

            if ($last !== null && str_contains($last, $clean)) {
                // The caption is still showing the previous line.
                continue;
            }

            if ($last !== null && str_contains($clean, $last)) {
                // The caption grew to include the previous line: keep the longer one.
                array_pop($out);
            }

            $out[] = $clean;
            $last = $clean;
        }

        return implode(' ', $out);
    }
}
