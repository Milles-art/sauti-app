<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SavedItem extends Model
{
    public const SOURCE_TYPES = ['captured', 'provided', 'link'];

    public const KINDS = ['video', 'audio', 'article', 'pdf', 'document', 'image', 'post', 'link'];

    public const STATUSES = ['queued', 'fetching', 'ready', 'link_only', 'failed', 'quota'];

    public const QUALITIES = ['auto', '1080p', '720p', 'audio_only'];

    protected $fillable = [
        'user_id',
        'url',
        'title',
        'creator',
        'platform',
        'kind',
        'quality',
        'license',
        'attribution',
        'source_type',
        'status',
        'failure_reason',
        'duration_seconds',
        'fetched_at',
        'captured_at',
        'provenance_verified',
        'last_checked_at',
        'source_missing_at',
        'collection_id',
        'thumbnail',
        'excerpt',
        'note',
        'post_id',
        'media_object_id',
        'size_bytes',
        'transcript',
        'transcript_language',
        'transcript_cues',
        'summary',
        'media_delivered_at',
        'body_text',
    ];

    protected function casts(): array
    {
        return [
            'fetched_at' => 'datetime',
            'captured_at' => 'datetime',
            'last_checked_at' => 'datetime',
            'source_missing_at' => 'datetime',
            'media_delivered_at' => 'datetime',
            'provenance_verified' => 'boolean',
            'transcript_cues' => 'array',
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

    /** @return BelongsToMany<Tag, $this> */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'saved_item_tag');
    }

    /** @return HasMany<Publication, $this> */
    public function publications(): HasMany
    {
        return $this->hasMany(Publication::class);
    }

    /** @return HasMany<LibraryEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(LibraryEvent::class);
    }

    public function catalog(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(CatalogItem::class);
    }
}
