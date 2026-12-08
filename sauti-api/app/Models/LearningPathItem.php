<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LearningPathItem extends Model
{
    protected $fillable = ['learning_path_id', 'saved_item_id', 'position', 'instruction'];

    protected function casts(): array
    {
        return ['position' => 'integer'];
    }

    public function path(): BelongsTo
    {
        return $this->belongsTo(LearningPath::class, 'learning_path_id');
    }

    public function savedItem(): BelongsTo
    {
        return $this->belongsTo(SavedItem::class);
    }

    /** @return HasMany<LessonProgress, $this> */
    public function progress(): HasMany
    {
        return $this->hasMany(LessonProgress::class, 'learning_path_item_id');
    }

    /** @return HasMany<LessonNote, $this> */
    public function notes(): HasMany
    {
        return $this->hasMany(LessonNote::class, 'learning_path_item_id');
    }
}
