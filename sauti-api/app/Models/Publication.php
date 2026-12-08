<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Publication extends Model
{
    public const SHARE_POLICIES = ['credit', 'full'];

    protected $fillable = [
        'user_id',
        'saved_item_id',
        'collection_id',
        'title',
        'note',
        'source_url',
        'platform',
        'creator',
        'license',
        'share_policy',
        'original_publication_id',
        'hidden',
        'hidden_reason',
        'thumbnail',
    ];

    protected function casts(): array
    {
        return ['hidden' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function savedItem(): BelongsTo
    {
        return $this->belongsTo(SavedItem::class);
    }

    public function collection(): BelongsTo
    {
        return $this->belongsTo(Collection::class);
    }

    public function original(): BelongsTo
    {
        return $this->belongsTo(self::class, 'original_publication_id');
    }

    /** @return HasMany<Publication, $this> */
    public function reshares(): HasMany
    {
        return $this->hasMany(self::class, 'original_publication_id');
    }
}
