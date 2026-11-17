<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SavedItem extends Model
{
    public const SOURCE_TYPES = ['captured', 'provided', 'link'];

    public const KINDS = ['video', 'audio', 'article', 'pdf', 'image', 'post', 'link'];

    public const STATUSES = ['queued', 'fetching', 'ready', 'failed', 'quota'];

    protected $fillable = [
        'user_id',
        'url',
        'title',
        'creator',
        'platform',
        'kind',
        'source_type',
        'status',
        'failure_reason',
        'duration_seconds',
        'fetched_at',
        'collection_id',
        'thumbnail',
        'excerpt',
        'note',
        'post_id',
        'media_object_id',
        'size_bytes',
        'transcript',
        'transcript_language',
        'media_delivered_at',
        'body_text',
    ];

    protected function casts(): array
    {
        return [
            'fetched_at' => 'datetime',
            'media_delivered_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Collection, $this> */
    public function collection(): BelongsTo
    {
        return $this->belongsTo(Collection::class);
    }

    /** @return BelongsTo<MediaObject, $this> */
    public function mediaObject(): BelongsTo
    {
        return $this->belongsTo(MediaObject::class);
    }
}
