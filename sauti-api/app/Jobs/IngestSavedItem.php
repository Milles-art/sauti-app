<?php

namespace App\Jobs;

use App\Models\SavedItem;
use App\Services\MediaFetchException;
use App\Services\MediaMetadata;
use App\Services\SubtitleTranscripts;
use App\Services\VideoCapture;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class IngestSavedItem implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $backoff = 30;

    /** A download and conversion can take a long time. */
    public int $timeout = 3600;

    public function __construct(public SavedItem $savedItem)
    {
    }

    public function handle(MediaMetadata $metadata, VideoCapture $video, SubtitleTranscripts $transcripts): void
    {
        $item = $this->savedItem->fresh();
        if ($item === null || $item->status === 'ready') {
            return;
        }

        $item->update(['status' => 'fetching', 'failure_reason' => null]);

        try {
            $details = $metadata->fetch($item->url);
        } catch (MediaFetchException $exception) {
            $item->update([
                'status' => 'failed',
                'failure_reason' => $exception->getMessage(),
                'source_type' => 'link',
            ]);

            return;
        }

        $captured = null;
        if ($item->kind === 'video' && $item->source_type !== 'link') {
            try {
                $captured = $video->capture($item->url);
            } catch (MediaFetchException $exception) {
                // Nothing was kept, so the item falls back to its credited link.
                $item->update([
                    'status' => 'failed',
                    'failure_reason' => $exception->getMessage(),
                    'source_type' => 'link',
                ]);

                return;
            }
        }

        // Captions are optional: a video without them is still saved. A failed
        // caption request is retried later rather than lost.
        $transcript = $captured !== null ? $transcripts->fetch($item->url) : ['status' => 'none'];
        if ($transcript['status'] === 'error') {
            FetchTranscript::dispatch($item->id, 1)->delay(now()->addMinutes(15));
        }

        // Provenance comes from the source, not from what the user typed.
        $item->update([
            'status' => 'ready',
            'creator' => $details['creator'] ?? $item->creator,
            'platform' => $details['platform'],
            'thumbnail' => $item->thumbnail ?? $details['thumbnail'],
            'duration_seconds' => $details['duration_seconds'],
            'media_object_id' => $captured?->id,
            'size_bytes' => $captured?->bytes,
            'transcript' => $transcript['text'] ?? null,
            'transcript_language' => $transcript['language'] ?? null,
            'fetched_at' => now(),
        ]);
    }

    public function failed(\Throwable $exception): void
    {
        $this->savedItem->fresh()?->update([
            'status' => 'failed',
            'failure_reason' => 'Something went wrong while reading this link. Try again later.',
        ]);
    }
}
