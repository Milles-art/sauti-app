<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LearningPath extends Model
{
    public const VISIBILITIES = ['private', 'community', 'public'];

    public const LEVELS = ['beginner', 'intermediate', 'advanced'];

    protected $fillable = [
        'user_id',
        'title',
        'description',
        'subject',
        'level',
        'cover',
        'visibility',
        'community_id',
        'license',
        'estimated_minutes',
        'subject_id',
    ];

    protected function casts(): array
    {
        return ['estimated_minutes' => 'integer'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function community(): BelongsTo
    {
        return $this->belongsTo(Community::class);
    }

    /** @return HasMany<LearningPathItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(LearningPathItem::class)->orderBy('position');
    }

    /** @return HasMany<Enrollment, $this> */
    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }
}
