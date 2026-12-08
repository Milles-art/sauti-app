<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CatalogItem extends Model
{
    public const READING_MODES = ['download', 'online', 'preview'];

    protected $fillable = ['saved_item_id', 'subject_id', 'reading_mode', 'reader_url', 'catalog_excerpt'];

    public function savedItem(): BelongsTo
    {
        return $this->belongsTo(SavedItem::class);
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }
}
