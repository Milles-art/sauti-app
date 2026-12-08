<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LessonProgress extends Model
{
    public const STATUSES = ['not_started', 'in_progress', 'completed'];

    protected $fillable = ['enrollment_id', 'learning_path_item_id', 'status', 'started_at', 'completed_at'];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(LearningPathItem::class, 'learning_path_item_id');
    }
}
