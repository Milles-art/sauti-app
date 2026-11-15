<?php

namespace App\Jobs;

use App\Models\SavedItem;
use App\Services\MediaFetchException;
use App\Services\MediaMetadata;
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

    public function __construct(public SavedItem $savedItem)
    {
    }

    public function handle(MediaMetadata $metadata): void
    {
        $item = $this->savedItem->fresh();
        if ($item === null || $item->status === 'ready') {
            return;
        }

        $item->update(['status' => 'fetching', 'failure_reason' => null]);

        try {
            $details = $metadata->fetch($item->url);
        } catch (MediaFetchException $exception) {
            // Nothing was captured, so the item keeps only its credited link.
            $item->update([
                'status' => 'failed',
                'failure_reason' => $exception->getMessage(),
                'source_type' => 'link',
            ]);

            return;
        }

        // Provenance comes from the source, not from what the user typed.
        $item->update([
            'status' => 'ready',
            'creator' => $details['creator'] ?? $item->creator,
            'platform' => $details['platform'],
            'thumbnail' => $item->thumbnail ?? $details['thumbnail'],
            'duration_seconds' => $details['duration_seconds'],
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
