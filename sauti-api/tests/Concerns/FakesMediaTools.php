<?php

namespace Tests\Concerns;

use Illuminate\Process\PendingProcess;
use Illuminate\Process\ProcessResult;
use Illuminate\Support\Facades\Process;

/**
 * Stands in for yt-dlp and ffmpeg. Metadata calls answer with JSON; a download
 * writes a small file where yt-dlp was asked to put it; a conversion writes
 * its output path. Nothing touches the network or a real encoder.
 */
trait FakesMediaTools
{
    public const FAKE_VIDEO = 'fake-mp4-bytes';

    /**
     * @param  array{download?: ProcessResult, ffmpeg?: ProcessResult}  $overrides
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
