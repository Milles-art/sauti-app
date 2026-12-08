<?php

namespace App\Jobs;

use App\Models\SavedItem;
use App\Services\AudioCapture;
use App\Services\LibraryTelemetry;
use App\Services\MediaFetchException;
use App\Services\MediaMetadata;
use App\Services\SubtitleTranscripts;
use App\Services\ThumbnailCapture;
use App\Services\VideoCapture;
use App\Services\WebCapture;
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

    /** Unexpected exceptions get a few automatic tries; honest link_only results do not. */
    public const MAX_AUTOMATIC_RETRIES = 3;

    /** A download and conversion can take a long time. */
    public int $timeout = 3600;

    public function __construct(public SavedItem $savedItem) {}

    public function handle(
        MediaMetadata $metadata,
        VideoCapture $video,
        AudioCapture $audio,
        SubtitleTranscripts $transcripts,
        WebCapture $web,
        LibraryTelemetry $telemetry,
        ThumbnailCapture $thumbnails,
    ): void {
        $item = $this->savedItem->fresh();
        if ($item === null || $item->status === 'ready') {
            return;
        }

        $item->update(['status' => 'fetching', 'failure_reason' => null]);
        $telemetry->record($item->user_id, LibraryTelemetry::SAVE, $item->id, $item->platform);

        // Pages, PDFs and images are read directly; video and audio go through yt-dlp.
        if (in_array($item->kind, ['article', 'pdf', 'document', 'image', 'link'], true)) {
            $this->captureWeb($item, $web, $telemetry);

            return;
        }

        try {
            $details = $metadata->fetch($item->url);
        } catch (MediaFetchException $exception) {
            $this->failAsLink($item, $exception->getMessage(), $telemetry);

            return;
        }

        // A local thumbnail survives the source disappearing. A failed copy
        // leaves the original link in place, which is still honest.
        $thumbnail = $item->thumbnail;
        if ($thumbnail === null && $details['thumbnail'] !== null) {
            $thumbnail = $thumbnails->capture($details['thumbnail'], $item->user_id) ?? $details['thumbnail'];
        }

        $audioOnly = $item->quality === 'audio_only' || $item->kind === 'audio';
        $captured = null;
        $mediaBytes = null;

        if ($audioOnly) {
            try {
                $captured = $audio->capture($item->url, $item->user_id);
                $mediaBytes = $captured?->bytes;
            } catch (MediaFetchException $exception) {
                $this->failAsLink($item, $exception->getMessage(), $telemetry);

                return;
            }

            if ($captured === null) {
                $item->update([
                    'status' => 'quota',
                    'failure_reason' => 'Your cloud storage is full. The credit and the source link are kept; the audio file was not stored. Remove an item or export your library to make room.',
                    'source_type' => 'link',
                    'fetched_at' => now(),
                ]);
                $telemetry->record($item->user_id, LibraryTelemetry::FAILED, $item->id, $details['platform'], 'quota');

                return;
            }
        } elseif ($item->kind === 'video' && $item->source_type !== 'link') {
            try {
                $captured = $video->capture($item->url);
                $mediaBytes = $captured?->bytes;
            } catch (MediaFetchException $exception) {
                // Nothing was kept, so the item falls back to its credited link.
                $this->failAsLink($item, $exception->getMessage(), $telemetry);

                return;
            }
        }

        // Captions are optional: a video without them is still saved. Pure
        // podcast audio has no caption track to ask for; an audio-only save of
        // a video may still have captions worth indexing.
        $canHaveCaptions = $captured !== null && (! $audioOnly || $item->kind !== 'audio');
        $transcript = $canHaveCaptions ? $transcripts->fetch($item->url) : ['status' => 'none'];
        if ($transcript['status'] === 'error') {
            FetchTranscript::dispatch($item->id, 1)->delay(now()->addMinutes(15));
        }

        // Provenance comes from the source, not from what the user typed.
        $item->update([
            'status' => $captured === null ? 'link_only' : 'ready',
            'failure_reason' => $captured === null ? 'The source link and details were kept. No media file was saved.' : null,
            'kind' => $audioOnly ? 'audio' : $item->kind,
            // The title the user saved is theirs; metadata enriches the rest.
            'creator' => $details['creator'] ?? $item->creator,
            'platform' => $details['platform'],
            'license' => $details['license'] ?? $item->license,
            'attribution' => $details['creator'] !== null
                ? $details['creator'].' · '.$details['platform'].' · '.$item->url
                : $item->attribution,
            'provenance_verified' => $details['creator'] !== null,
            'thumbnail' => $thumbnail,
            'duration_seconds' => $details['duration_seconds'],
            'media_object_id' => $captured?->id,
            'size_bytes' => $mediaBytes,
            'transcript' => $transcript['text'] ?? null,
            'transcript_language' => $transcript['language'] ?? null,
            'transcript_cues' => $transcript['cues'] ?? null,
            'captured_at' => now(),
            'fetched_at' => now(),
        ]);

        $telemetry->record(
            $item->user_id,
            $captured === null ? LibraryTelemetry::LINK_ONLY : LibraryTelemetry::READY,
            $item->id,
            $details['platform'],
        );
    }

    private function captureWeb(SavedItem $item, WebCapture $web, LibraryTelemetry $telemetry): void
    {
        try {
            $page = $web->capture($item->url, $item->user_id);
        } catch (MediaFetchException $exception) {
            $this->failAsLink($item, $exception->getMessage(), $telemetry);

            return;
        }

        $quotaHit = ! empty($page['quota_exceeded']);
        $hasCopy = $page['media'] !== null || trim((string) $page['body_text']) !== '';
        $status = $quotaHit ? 'quota' : ($hasCopy ? 'ready' : 'link_only');

        $item->update([
            'status' => $status,
            'failure_reason' => $quotaHit
                ? 'Your cloud storage is full. This item is saved with its credit and text; the file was not kept. Remove an item or export your library to make room.'
                : ($hasCopy ? null : 'The source link was kept. No readable copy was captured.'),
            'kind' => $page['kind'],
            'title' => $page['title'] ?? $item->title,
            'creator' => $page['creator'] ?? $item->creator,
            'platform' => $page['platform'],
            'thumbnail' => $item->thumbnail ?? $page['thumbnail'],
            'excerpt' => $page['excerpt'],
            'body_text' => $page['body_text'],
            'media_object_id' => $page['media']?->id,
            'size_bytes' => $page['media']?->bytes,
            'source_type' => 'captured',
            'attribution' => $page['creator'] !== null
                ? $page['creator'].' · '.$page['platform'].' · '.$item->url
                : $item->attribution,
            'provenance_verified' => $page['creator'] !== null,
            'captured_at' => now(),
            'fetched_at' => now(),
        ]);

        $telemetry->record(
            $item->user_id,
            match ($status) {
                'quota' => LibraryTelemetry::FAILED,
                'link_only' => LibraryTelemetry::LINK_ONLY,
                default => LibraryTelemetry::READY,
            },
            $item->id,
            $page['platform'],
            $quotaHit ? 'quota' : null,
        );
    }

    private function failAsLink(SavedItem $item, string $reason, LibraryTelemetry $telemetry): void
    {
        $item->update([
            'status' => 'failed',
            'failure_reason' => $reason,
            'source_type' => 'link',
        ]);
        $telemetry->record($item->user_id, LibraryTelemetry::FAILED, $item->id, $item->platform, 'capture_failed');
    }

    public function failed(\Throwable $exception): void
    {
        $item = $this->savedItem->fresh();
        $item?->update([
            'status' => 'failed',
            'failure_reason' => 'Something went wrong while reading this link. Try again later.',
        ]);
        if ($item !== null) {
            app(LibraryTelemetry::class)->record($item->user_id, LibraryTelemetry::FAILED, $item->id, $item->platform, 'job_failed');

            // A transient crash is worth retrying on its own. A MediaFetchException
            // is handled in handle() and never reaches here, so an honest
            // link_only / failed result stays put until the user re-saves.
            if ($this->attempts() < self::MAX_AUTOMATIC_RETRIES) {
                self::dispatch($item)->delay(now()->addMinutes(15 * $this->attempts()));
            }
        }
    }
}
