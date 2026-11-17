<?php

namespace Tests\Concerns;

use Illuminate\Process\PendingProcess;
use Illuminate\Process\ProcessResult;
use Illuminate\Support\Facades\Process;

/**
 * Stands in for yt-dlp and ffmpeg. Metadata calls answer with JSON; a download
 * writes a small file where yt-dlp was asked to put it; a conversion writes
 * its output path; a caption request writes a WebVTT file (or none). Nothing
 * touches the network or a real encoder.
 */
trait FakesMediaTools
{
    public const FAKE_VIDEO = 'fake-mp4-bytes';

    public const FAKE_VTT = "WEBVTT\nKind: captions\nLanguage: en\n\n"
        ."00:00:00.000 --> 00:00:02.000 align:start position:0%\n"
        ."So today we talk about <c.colorE5E5E5>algorithms</c>\n\n"
        ."00:00:02.000 --> 00:00:04.000\n"
        ."So today we talk about algorithms\n"
        ."and computation.\n\n"
        ."00:00:04.000 --> 00:00:06.000\n"
        ."and computation.\n";

    /**
     * @param  array{download?: ProcessResult, ffmpeg?: ProcessResult, subtitleFailure?: ProcessResult, subtitles?: string|null}  $overrides
     *                                                                                                                                        'subtitles' => null means the source has no captions; a string is the VTT content.
     */
    protected function fakeMediaTools(string $metadataJson, array $overrides = []): void
    {
        Process::fake(function (PendingProcess $process) use ($metadataJson, $overrides) {
            $command = $process->command;
            $tool = basename((string) $command[0]);

            if ($tool === 'ffmpeg') {
                if (isset($overrides['ffmpeg'])) {
                    return $overrides['ffmpeg'];
                }

                file_put_contents(end($command), self::FAKE_VIDEO);

                return Process::result();
            }

            if (in_array('--dump-single-json', $command, true)) {
                return Process::result(output: $metadataJson);
            }

            if (in_array('--write-subs', $command, true)) {
                $content = array_key_exists('subtitles', $overrides) ? $overrides['subtitles'] : self::FAKE_VTT;
                if ($content !== null) {
                    $template = $command[array_search('-o', $command, true) + 1];
                    file_put_contents(str_replace('sub.%(ext)s', 'sub.en.vtt', $template), $content);
                }

                // A failure can follow a written track: one rate-limited language does not cancel the others.
                return $overrides['subtitleFailure'] ?? Process::result();
            }

            if (in_array('-o', $command, true)) {
                if (isset($overrides['download'])) {
                    return $overrides['download'];
                }

                $template = $command[array_search('-o', $command, true) + 1];
                file_put_contents(str_replace('%(ext)s', 'mp4', $template), self::FAKE_VIDEO);

                return Process::result();
            }

            return Process::result(exitCode: 1, errorOutput: 'unexpected command');
        });
    }
}
