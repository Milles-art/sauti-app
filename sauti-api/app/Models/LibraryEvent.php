<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LibraryEvent extends Model
{
    public const SAVE = 'save';
    public const READY = 'ready';
    public const LINK_ONLY = 'link_only';
    public const FAILED = 'failed';
    public const OPEN = 'open';

    protected $fillable = ['user_id', 'saved_item_id', 'event', 'platform', 'reason_code'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function savedItem(): BelongsTo
    {
        return $this->belongsTo(SavedItem::class);
    }
}
