<?php

namespace App\Services;

use App\Models\MediaObject;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;

/**
 * The content-addressed cloud layer for everything that is not device-first
 * video: audio, PDFs, images and their thumbnails. Identical bytes are stored
 * once, globally, and referenced by many users. The disk is chosen by config
 * so development uses local disk and production uses R2 (S3-compatible).
 */
class CloudStore
{
    private const CLOUD_DIR = 'cloud';

    public function __construct(private QuotaService $quota) {}

    public function disk(): Filesystem
    {
        return Storage::disk((string) config('services.media.cloud_disk', 'local'));
    }

    /**
     * Store a local file under its SHA-256, reusing an existing object when
     * the bytes are already present. Returns null when the user is out of
     * quota — callers must keep the credit and text and report an honest
     * `quota` state, never pretend the file was saved.
     */
    public function put(string $path, string $extension, string $mime, ?int $userId): ?MediaObject
    {
        $sha = hash_file('sha256', $path);
        $relative = self::CLOUD_DIR.'/'.$sha.'.'.$extension;
        $existing = MediaObject::where('sha256', $sha)->first();

        if ($existing !== null && $existing->state === 'cloud' && $this->disk()->exists($existing->path)) {
            if ($userId !== null && ! $this->quota->allows($userId, $existing)) {
                return null;
            }

            return $existing;
        }

        $bytes = (int) filesize($path);
        if ($userId !== null && ! $this->quota->allowsBytes($userId, $bytes)) {
            return null;
        }

        $stream = fopen($path, 'rb');
        if ($stream === false) {
            return null;
        }
        try {
            $this->disk()->put($relative, $stream);
        } finally {
            fclose($stream);
        }

        $attributes = [
            'path' => $relative,
            'bytes' => $bytes,
            'mime' => $mime,
            'state' => 'cloud',
            'expires_at' => null,
        ];

        if ($existing !== null) {
            $existing->update($attributes);

            return $existing;
        }

        return MediaObject::create([...$attributes, 'sha256' => $sha]);
    }

    /** Copy a cloud object to a local path for export. */
    public function readToLocal(MediaObject $object, string $destination): bool
    {
        // The local disk is configured with throw=false, so a missing object
        // yields null rather than false. Guard on a real resource, otherwise
        // feof(null) throws and takes the whole export down with it.
        $stream = $this->disk()->readStream($object->path);
        if (! is_resource($stream)) {
            return false;
        }
        try {
            $handle = fopen($destination, 'wb');
            if ($handle === false) {
                return false;
            }
            try {
                while (! feof($stream)) {
                    $chunk = fread($stream, 65536);
                    if ($chunk === false) {
                        return false;
                    }
                    fwrite($handle, $chunk);
                }
            } finally {
                fclose($handle);
            }

            return true;
        } finally {
            fclose($stream);
        }
    }

    /** Remove a cloud object only when no saved item references it any more. */
    public function prune(MediaObject $object): bool
    {
        if ($object->state !== 'cloud') {
            return false;
        }
        if (\App\Models\SavedItem::where('media_object_id', $object->id)->exists()) {
            return false;
        }
        if ($this->disk()->exists($object->path)) {
            $this->disk()->delete($object->path);
        }

        return (bool) $object->delete();
    }
}
