<?php

namespace App\Services;

use App\Models\MediaObject;
use App\Models\SavedItem;
use Illuminate\Support\Facades\Storage;

/**
 * Server side of store-and-forward video. A staged file is kept only until
 * every saved item that points at it has been delivered to its device, or
 * until it expires. Identical files are shared, so one device's confirmation
 * never removes a file another user still needs.
 */
class MediaDelivery
{
    /**
     * Record that an item's device holds the file, then drop the server copy
     * if nothing else still waits for it.
     */
    public function confirm(SavedItem $item): void
    {
        $item->update(['media_delivered_at' => now()]);

        $media = $item->mediaObject;
        if ($media !== null) {
            $this->removeIfUnclaimed($media);
        }
    }

    /**
     * Delete staged files past their expiry. Items that never reached a device
     * lose the file reference and go back to an honest "No file kept".
     *
     * @return int number of files removed
     */
    public function expire(): int
    {
        $removed = 0;

        MediaObject::where('state', 'staged')
            ->where('expires_at', '<=', now())
            ->get()
            ->each(function (MediaObject $media) use (&$removed) {
                SavedItem::where('media_object_id', $media->id)
                    ->whereNull('media_delivered_at')
                    ->update(['media_object_id' => null, 'size_bytes' => null]);

                $this->delete($media);
                $removed++;
            });

        return $removed;
    }

    private function removeIfUnclaimed(MediaObject $media): void
    {
        if ($media->state !== 'staged') {
            return;
        }

        $waiting = SavedItem::where('media_object_id', $media->id)
            ->whereNull('media_delivered_at')
            ->exists();

        if (! $waiting) {
            $this->delete($media);
        }
    }

    private function delete(MediaObject $media): void
    {
        Storage::disk('local')->delete($media->path);
        $media->update(['state' => 'deleted']);
    }
}
