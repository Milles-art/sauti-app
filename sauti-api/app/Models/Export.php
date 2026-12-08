<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Export extends Model
{
    protected $fillable = ['user_id', 'status', 'path', 'failure_reason'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
