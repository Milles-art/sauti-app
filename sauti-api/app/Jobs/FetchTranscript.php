<?php

namespace App\Jobs;

use App\Models\SavedItem;
use App\Services\SubtitleTranscripts;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Retries a caption request that failed for a reason other than "no captions"
 * (typically rate limiting). Gives up after MAX_ATTEMPTS; the item stays saved.
 */
class FetchTranscript implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public const MAX_ATTEMPTS = 3;

    /** Retries are scheduled by this job, not by the queue. */
    public int $tries = 1;

    public int $timeout = 600;

    public function __construct(public int $savedItemId, public int $attempt = 1) {}

    public function handle(SubtitleTranscripts $transcripts): void
    {
        $item = SavedItem::find($this->savedItemId);
        if ($item === null || $item->transcript !== null) {
            return;
        }

        $result = $transcripts->fetch($item->url);

        if ($result['status'] === 'captions') {
            $item->update([
                'transcript' => $result['text'],
                'transcript_language' => $result['language'],
                'transcript_cues' => $result['cues'],
            ]);

            return;
        }

        if ($result['status'] === 'error' && $this->attempt < self::MAX_ATTEMPTS) {
            self::dispatch($this->savedItemId, $this->attempt + 1)
                ->delay(now()->addMinutes(15 * $this->attempt));
        }
    }
}
