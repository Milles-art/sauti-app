<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SavedItem extends Model
{
    public const SOURCE_TYPES = ['captured', 'provided', 'link'];

    public const KINDS = ['video', 'audio', 'article', 'pdf', 'image', 'post', 'link'];

    protected $fillable = [
        'user_id',
        'url',
        'title',
        'creator',
        'platform',
        'kind',
        'source_type',
        'collection',
        'thumbnail',
        'excerpt',
        'note',
        'post_id',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
