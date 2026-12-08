<?php

namespace App\Services;

use App\Models\MediaObject;
use App\Models\SavedItem;
use Illuminate\Support\Facades\DB;

/**
 * Enforces the locked 5 GB free cloud quota. Usage is measured from live
 * references, not from raw objects: an object is charged once to each user
 * whose saved item points at it. Content-addressed sharing saves storage but
 * every user still gets the benefit of the whole file.
 */
class QuotaService
{
    /** 5 GB free, as locked in PRODUCT.md. */
    public const LIMIT_BYTES = 5 * 1024 ** 3;

    public function used(int $userId): int
    {
        // One object is charged once, even if several saved items reference it.
        return (int) (DB::table('media_objects')
            ->whereIn('id', function ($query) use ($userId) {
                $query->select('media_object_id')
                    ->from('saved_items')
                    ->where('user_id', $userId)
                    ->whereNotNull('media_object_id')
                    ->distinct();
            })
            ->where('state', 'cloud')
            ->sum('bytes') ?? 0);
    }

    public function remaining(int $userId): int
    {
        return max(0, self::LIMIT_BYTES - $this->used($userId));
    }

    /** An object this user already references costs nothing extra. */
    public function allows(int $userId, ?MediaObject $object): bool
    {
        if ($object === null) {
            return true;
        }

        $already = SavedItem::where('user_id', $userId)
            ->where('media_object_id', $object->id)
            ->exists();

        return $already || $this->allowsBytes($userId, $object->bytes);
    }

    public function allowsBytes(int $userId, int $bytes): bool
    {
        return $bytes <= $this->remaining($userId);
    }
}
